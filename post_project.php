<?php
// Feature reviewed and tested by thejanakavesha2003-cell
<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

// Load available AI skills for checkboxes
$skills = $pdo->query("
    SELECT skill_id, skill_name, category
    FROM dbo.AI_Skills
    ORDER BY category ASC, skill_name ASC
")->fetchAll();

$errors = [];
$successMessage = '';
$createdProjectId = null;

// Preserve form values on validation error
$formData = [
    'title'       => '',
    'description' => '',
    'budget'      => '',
    'deadline'    => date('Y-m-d', strtotime('+21 days')),
    'skills'      => [],
    'levels'      => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_project'])) {
    if ($currentUser['role'] !== 'Client' || empty($currentUser['client_id'])) {
        $errors[] = 'Only a Client account can post a project. Please switch to a Client in the top-right bar.';
    } else {
        $formData['title']       = trim($_POST['title'] ?? '');
        $formData['description'] = trim($_POST['description'] ?? '');
        $formData['budget']      = trim($_POST['budget'] ?? '');
        $formData['deadline']    = trim($_POST['deadline'] ?? '');
        $formData['skills']      = $_POST['skills'] ?? [];
        $formData['levels']      = $_POST['levels'] ?? [];

        if ($formData['title'] === '' || mb_strlen($formData['title']) < 5) {
            $errors[] = 'Project title must be at least 5 characters.';
        }
        if ($formData['description'] === '' || mb_strlen($formData['description']) < 15) {
            $errors[] = 'Project description must be at least 15 characters.';
        }
        if (!is_numeric($formData['budget']) || (float) $formData['budget'] <= 0) {
            $errors[] = 'Budget must be a positive number (e.g., 50000).';
        }
        if ($formData['deadline'] === '' || strtotime($formData['deadline']) === false) {
            $errors[] = 'Please choose a valid project deadline.';
        } elseif ($formData['deadline'] < date('Y-m-d')) {
            $errors[] = 'Deadline cannot be in the past.';
        }
        if (empty($formData['skills']) || !is_array($formData['skills'])) {
            $errors[] = 'Please select at least one required AI skill.';
        }

        if (empty($errors)) {
            $allowedLevels = ['Beginner', 'Intermediate', 'Expert'];

            try {
                $pdo->beginTransaction();

                // Insert project and capture generated identity ID cleanly in SQL Server
                $stmtProject = $pdo->prepare("
                    INSERT INTO dbo.Projects (client_id, title, description, budget, deadline, status)
                    OUTPUT INSERTED.project_id
                    VALUES (?, ?, ?, ?, ?, 'Open')
                ");
                $stmtProject->execute([
                    (int) $currentUser['client_id'],
                    $formData['title'],
                    $formData['description'],
                    (float) $formData['budget'],
                    $formData['deadline'],
                ]);
                $createdProjectId = (int) $stmtProject->fetchColumn();

                // Insert required AI skills into Project_Requirements
                $stmtReq = $pdo->prepare("
                    INSERT INTO dbo.Project_Requirements (project_id, skill_id, required_level)
                    VALUES (?, ?, ?)
                ");
                foreach ($formData['skills'] as $skillIdRaw) {
                    $skillId = (int) $skillIdRaw;
                    $level = $formData['levels'][$skillId] ?? 'Intermediate';
                    if (!in_array($level, $allowedLevels, true)) {
                        $level = 'Intermediate';
                    }
                    $stmtReq->execute([$createdProjectId, $skillId, $level]);
                }

                $pdo->commit();

                $successMessage = sprintf(
                    'Project #%d ("%s") was published with budget %s!',
                    $createdProjectId,
                    $formData['title'],
                    formatCurrency((float) $formData['budget'])
                );

                // Reset form after successful insert
                $formData = [
                    'title'       => '',
                    'description' => '',
                    'budget'      => '',
                    'deadline'    => date('Y-m-d', strtotime('+21 days')),
                    'skills'      => [],
                    'levels'      => [],
                ];
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Database error while saving project: ' . $ex->getMessage();
            }
        }
    }
}

$pageTitle = 'Post Project';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h2 class="mb-1">Post an AI Project</h2>
                <p class="text-muted mb-0">
                    Posting as: <strong><?= e($currentUser['company_name'] ?? $currentUser['full_name']) ?></strong>
                </p>
            </div>
            <a href="browse_projects.php" class="btn btn-outline-secondary btn-sm">View Open Projects</a>
        </div>

        <?php if ($currentUser['role'] !== 'Client'): ?>
            <div class="alert alert-warning">
                You are currently viewing as <strong><?= e($currentUser['role']) ?></strong>.
                Switch to a <strong>Client</strong> (e.g., <em>Sweet Crumb Cake Shop</em>) in the top-right bar to post a project.
            </div>
        <?php endif; ?>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success">
                <strong>Success!</strong> <?= e($successMessage) ?>
                <div class="mt-2">
                    <a href="browse_projects.php" class="btn btn-sm btn-success">See It in Browse Open Projects &rarr;</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <strong>Please fix the following:</strong>
                <ul class="mb-0 mt-1">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card p-4">
            <form method="POST" action="post_project.php">
                <div class="mb-3">
                    <label for="title" class="form-label fw-semibold">Project Title</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        class="form-control"
                        placeholder="e.g., Customer-Support Chatbot for Cake Shop"
                        value="<?= e($formData['title']) ?>"
                        required
                    >
                </div>

                <div class="mb-3">
                    <label for="description" class="form-label fw-semibold">Project Description &amp; Requirements</label>
                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        class="form-control"
                        placeholder="Describe what the AI solution needs to do (e.g., answer customer cake orders, prices, and delivery FAQs)."
                        required
                    ><?= e($formData['description']) ?></textarea>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="budget" class="form-label fw-semibold">Budget (Rs.)</label>
                        <input
                            type="number"
                            id="budget"
                            name="budget"
                            class="form-control"
                            min="1"
                            step="0.01"
                            placeholder="50000"
                            value="<?= e($formData['budget']) ?>"
                            required
                        >
                    </div>
                    <div class="col-md-6">
                        <label for="deadline" class="form-label fw-semibold">Target Deadline</label>
                        <input
                            type="date"
                            id="deadline"
                            name="deadline"
                            class="form-control"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= e($formData['deadline']) ?>"
                            required
                        >
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold d-block mb-2">Required AI Skills</label>
                    <div class="row g-2">
                        <?php foreach ($skills as $skill): ?>
                            <?php
                                $sid = (int) $skill['skill_id'];
                                $checked = in_array((string) $sid, array_map('strval', $formData['skills']), true);
                                $selectedLevel = $formData['levels'][$sid] ?? 'Intermediate';
                            ?>
                            <div class="col-md-6">
                                <div class="border rounded p-2 d-flex justify-content-between align-items-center bg-light">
                                    <div class="form-check mb-0">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            name="skills[]"
                                            value="<?= $sid ?>"
                                            id="skill_<?= $sid ?>"
                                            <?= $checked ? 'checked' : '' ?>
                                        >
                                        <label class="form-check-label" for="skill_<?= $sid ?>">
                                            <span class="fw-medium"><?= e($skill['skill_name']) ?></span>
                                            <small class="d-block text-muted"><?= e($skill['category']) ?></small>
                                        </label>
                                    </div>
                                    <select name="levels[<?= $sid ?>]" class="form-select form-select-sm w-auto" aria-label="Level for <?= e($skill['skill_name']) ?>">
                                        <?php foreach (['Beginner', 'Intermediate', 'Expert'] as $lvl): ?>
                                            <option value="<?= $lvl ?>" <?= $selectedLevel === $lvl ? 'selected' : '' ?>>
                                                <?= $lvl ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" name="submit_project" value="1" class="btn btn-primary px-4" <?= $currentUser['role'] !== 'Client' ? 'disabled' : '' ?>>
                        Submit Project
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

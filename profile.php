<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_client']) && $currentUser['role'] === 'Client') {
        $stmt = $pdo->prepare("UPDATE dbo.Clients SET company_name = ?, industry = ?, location = ? WHERE client_id = ?");
        $stmt->execute([
            trim($_POST['company_name'] ?? ''),
            trim($_POST['industry'] ?? ''),
            trim($_POST['location'] ?? ''),
            (int) $currentUser['client_id'],
        ]);
        $message = 'Client profile updated.';
    }

    if (isset($_POST['update_freelancer']) && $currentUser['role'] === 'Freelancer') {
        $stmt = $pdo->prepare("UPDATE dbo.Freelancers SET headline = ?, bio = ?, hourly_rate = ?, experience_years = ? WHERE freelancer_id = ?");
        $stmt->execute([
            trim($_POST['headline'] ?? ''),
            trim($_POST['bio'] ?? ''),
            max(0, (float) ($_POST['hourly_rate'] ?? 0)),
            max(0, (int) ($_POST['experience_years'] ?? 0)),
            (int) $currentUser['freelancer_id'],
        ]);
        $message = 'Freelancer profile updated.';
    }

    if (isset($_POST['add_skill']) && $currentUser['role'] === 'Freelancer') {
        $skillId = (int) ($_POST['skill_id'] ?? 0);
        $level = $_POST['proficiency_level'] ?? 'Intermediate';
        try {
            $stmt = $pdo->prepare("INSERT INTO dbo.Freelancer_Skills (freelancer_id, skill_id, proficiency_level) VALUES (?, ?, ?)");
            $stmt->execute([(int) $currentUser['freelancer_id'], $skillId, $level]);
            $message = 'AI skill added to your profile.';
        } catch (PDOException $ex) {
            $error = 'Skill already added or invalid.';
        }
    }

    if (isset($_POST['remove_skill']) && $currentUser['role'] === 'Freelancer') {
        $stmt = $pdo->prepare("DELETE FROM dbo.Freelancer_Skills WHERE freelancer_id = ? AND skill_id = ?");
        $stmt->execute([(int) $currentUser['freelancer_id'], (int) $_POST['remove_skill']]);
        $message = 'Skill removed.';
    }

    if (isset($_POST['add_service']) && $currentUser['role'] === 'Freelancer') {
        $title = trim($_POST['service_title'] ?? '');
        $desc  = trim($_POST['service_description'] ?? '');
        $skillId = (int) ($_POST['service_skill_id'] ?? 0);
        $price = (float) ($_POST['base_price'] ?? 0);
        $days  = (int) ($_POST['delivery_days'] ?? 0);

        if ($title === '' || $price <= 0 || $days <= 0) {
            $error = 'Service title, positive price, and positive delivery days are required.';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO dbo.AI_Services (freelancer_id, skill_id, service_title, service_description, base_price, delivery_days)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([(int) $currentUser['freelancer_id'], $skillId, $title, $desc, $price, $days]);
            $message = 'AI service added.';
        }
    }

    if (isset($_POST['delete_service']) && $currentUser['role'] === 'Freelancer') {
        $stmt = $pdo->prepare("DELETE FROM dbo.AI_Services WHERE service_id = ? AND freelancer_id = ?");
        $stmt->execute([(int) $_POST['delete_service'], (int) $currentUser['freelancer_id']]);
        $message = 'AI service removed.';
    }

    // Refresh user record after update
    $currentUser = getCurrentUser($pdo);
}

$allSkills = $pdo->query("SELECT skill_id, skill_name, category FROM dbo.AI_Skills ORDER BY skill_name ASC")->fetchAll();
$mySkills = [];
$myServices = [];
$avgRating = 0;

if ($currentUser['role'] === 'Freelancer' && !empty($currentUser['freelancer_id'])) {
    $fid = (int) $currentUser['freelancer_id'];

    $stmtS = $pdo->prepare("
        SELECT fs.skill_id, fs.proficiency_level, s.skill_name, s.category
        FROM dbo.Freelancer_Skills fs
        INNER JOIN dbo.AI_Skills s ON fs.skill_id = s.skill_id
        WHERE fs.freelancer_id = ?
        ORDER BY s.skill_name ASC
    ");
    $stmtS->execute([$fid]);
    $mySkills = $stmtS->fetchAll();

    $stmtSrv = $pdo->prepare("
        SELECT sv.*, s.skill_name
        FROM dbo.AI_Services sv
        INNER JOIN dbo.AI_Skills s ON sv.skill_id = s.skill_id
        WHERE sv.freelancer_id = ?
        ORDER BY sv.service_id DESC
    ");
    $stmtSrv->execute([$fid]);
    $myServices = $stmtSrv->fetchAll();

    $stmtRate = $pdo->prepare("SELECT dbo.fn_GetFreelancerAvgRating(?)");
    $stmtRate->execute([$fid]);
    $avgRating = (float) $stmtRate->fetchColumn();
}

$pageTitle = 'My Profile';
require_once __DIR__ . '/includes/header.php';
?>

<h2 class="mb-3">Profile &amp; Capabilities</h2>

<?php if ($message !== ''): ?>
    <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($currentUser['role'] === 'Client'): ?>
    <div class="card p-4 col-lg-7">
        <h5 class="mb-3">Client / Organization Details</h5>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label fw-semibold">Contact Name</label>
                <input type="text" class="form-control" value="<?= e($currentUser['full_name']) ?>" disabled>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Company / Shop Name</label>
                <input type="text" name="company_name" class="form-control" value="<?= e($currentUser['company_name']) ?>" required>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Industry</label>
                    <input type="text" name="industry" class="form-control" value="<?= e($currentUser['industry']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Location</label>
                    <input type="text" name="location" class="form-control" value="<?= e($currentUser['location']) ?>">
                </div>
            </div>
            <button type="submit" name="update_client" value="1" class="btn btn-primary">Save Client Profile</button>
        </form>
    </div>

<?php elseif ($currentUser['role'] === 'Freelancer'): ?>
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Freelancer Profile</h5>
                    <span class="badge bg-warning text-dark">Avg Rating: <?= number_format($avgRating, 2) ?> / 5.00</span>
                </div>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Headline</label>
                        <input type="text" name="headline" class="form-control" value="<?= e($currentUser['headline']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Bio</label>
                        <textarea name="bio" rows="3" class="form-control"><?= e($currentUser['bio']) ?></textarea>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Hourly Rate (Rs.)</label>
                            <input type="number" name="hourly_rate" class="form-control" min="0" step="0.01" value="<?= e($currentUser['hourly_rate']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Experience (Years)</label>
                            <input type="number" name="experience_years" class="form-control" min="0" value="<?= (int) $currentUser['experience_years'] ?>">
                        </div>
                    </div>
                    <button type="submit" name="update_freelancer" value="1" class="btn btn-primary">Save Profile</button>
                </form>
            </div>

            <div class="card p-4">
                <h5 class="mb-3">My AI Skills (<?= count($mySkills) ?>)</h5>
                <div class="mb-3">
                    <?php if (empty($mySkills)): ?>
                        <p class="text-muted small">No skills added yet.</p>
                    <?php else: ?>
                        <?php foreach ($mySkills as $sk): ?>
                            <form method="POST" class="d-inline">
                                <span class="skill-badge">
                                    <?= e($sk['skill_name']) ?> (<?= e($sk['proficiency_level']) ?>)
                                    <button type="submit" name="remove_skill" value="<?= (int) $sk['skill_id'] ?>" class="btn-close ms-1" style="font-size:0.6rem;" aria-label="Remove"></button>
                                </span>
                            </form>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <form method="POST" class="row g-2 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Add Skill</label>
                        <select name="skill_id" class="form-select form-select-sm">
                            <?php foreach ($allSkills as $s): ?>
                                <option value="<?= (int) $s['skill_id'] ?>"><?= e($s['skill_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Level</label>
                        <select name="proficiency_level" class="form-select form-select-sm">
                            <option value="Beginner">Beginner</option>
                            <option value="Intermediate" selected>Intermediate</option>
                            <option value="Expert">Expert</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="add_skill" value="1" class="btn btn-sm btn-dark w-100">Add</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card p-4 mb-4">
                <h5 class="mb-3">Add Offered AI Service</h5>
                <form method="POST">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Service Title</label>
                        <input type="text" name="service_title" class="form-control" placeholder="e.g., Custom Cake Shop WhatsApp Chatbot" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Related AI Skill</label>
                        <select name="service_skill_id" class="form-select">
                            <?php foreach ($allSkills as $s): ?>
                                <option value="<?= (int) $s['skill_id'] ?>"><?= e($s['skill_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Description</label>
                        <textarea name="service_description" rows="2" class="form-control" placeholder="What is included in this service?"></textarea>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Base Price (Rs.)</label>
                            <input type="number" name="base_price" class="form-control" min="1" step="0.01" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Delivery Days</label>
                            <input type="number" name="delivery_days" class="form-control" min="1" required>
                        </div>
                    </div>
                    <button type="submit" name="add_service" value="1" class="btn btn-success">Publish AI Service</button>
                </form>
            </div>

            <div class="card p-4">
                <h5 class="mb-3">My AI Services (<?= count($myServices) ?>)</h5>
                <?php if (empty($myServices)): ?>
                    <p class="text-muted small mb-0">No AI services listed yet.</p>
                <?php else: ?>
                    <?php foreach ($myServices as $srv): ?>
                        <div class="border rounded p-3 mb-2 bg-light d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold"><?= e($srv['service_title']) ?></div>
                                <div class="small text-muted"><?= e($srv['skill_name']) ?> &middot; <?= e(formatCurrency($srv['base_price'])) ?> &middot; <?= (int) $srv['delivery_days'] ?> days</div>
                                <?php if (!empty($srv['service_description'])): ?>
                                    <div class="small mt-1"><?= e($srv['service_description']) ?></div>
                                <?php endif; ?>
                            </div>
                            <form method="POST">
                                <button type="submit" name="delete_service" value="<?= (int) $srv['service_id'] ?>" class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-info">Switch to a Client or Freelancer account to edit profile, skills, and services.</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

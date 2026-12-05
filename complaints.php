<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['file_complaint'])) {
    $projectId = isset($_POST['project_id']) && $_POST['project_id'] !== '' ? (int) $_POST['project_id'] : null;
    $subject   = trim($_POST['subject'] ?? '');
    $desc      = trim($_POST['description'] ?? '');

    if ($subject === '' || $desc === '') {
        $error = 'Subject and description are required.';
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO dbo.Complaints (filed_by_user_id, project_id, subject, description, status)
            VALUES (?, ?, ?, ?, 'Open')
        ");
        $stmt->execute([(int) $currentUser['user_id'], $projectId, $subject, $desc]);
        $success = 'Your complaint has been submitted to the Admin team.';
    }
}

$projects = $pdo->query("SELECT project_id, title FROM dbo.Projects ORDER BY project_id ASC")->fetchAll();

$stmtMine = $pdo->prepare("
    SELECT c.*, p.title AS project_title
    FROM dbo.Complaints c
    LEFT JOIN dbo.Projects p ON c.project_id = p.project_id
    WHERE c.filed_by_user_id = ?
    ORDER BY c.created_at DESC
");
$stmtMine->execute([(int) $currentUser['user_id']]);
$myComplaints = $stmtMine->fetchAll();

$pageTitle = 'Complaints';
require_once __DIR__ . '/includes/header.php';
?>

<h2 class="mb-3">Complaints &amp; Support</h2>

<?php if ($success !== ''): ?>
    <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card p-4">
            <h5 class="mb-3">Submit a Complaint</h5>
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Related Project (Optional)</label>
                    <select name="project_id" class="form-select">
                        <option value="">General Platform Issue</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= (int) $p['project_id'] ?>">#<?= (int) $p['project_id'] ?> — <?= e($p['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Subject</label>
                    <input type="text" name="subject" class="form-control" placeholder="e.g., Delayed milestone delivery" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Details</label>
                    <textarea name="description" rows="4" class="form-control" required></textarea>
                </div>
                <button type="submit" name="file_complaint" value="1" class="btn btn-primary w-100">Submit Complaint</button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card p-4">
            <h5 class="mb-3">My Submitted Complaints (<?= count($myComplaints) ?>)</h5>
            <?php if (empty($myComplaints)): ?>
                <p class="text-muted mb-0">You have not filed any complaints.</p>
            <?php else: ?>
                <?php foreach ($myComplaints as $c): ?>
                    <div class="border rounded p-3 mb-2 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <strong><?= e($c['subject']) ?></strong>
                            <span class="badge <?= statusBadgeClass($c['status']) ?>"><?= e($c['status']) ?></span>
                        </div>
                        <?php if (!empty($c['project_title'])): ?>
                            <div class="small text-muted mb-1">Project: <?= e($c['project_title']) ?></div>
                        <?php endif; ?>
                        <p class="small mb-1"><?= e($c['description']) ?></p>
                        <?php if (!empty($c['resolution_note'])): ?>
                            <div class="small text-success fw-semibold">Admin Resolution: <?= e($c['resolution_note']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

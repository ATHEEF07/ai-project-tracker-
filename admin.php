<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$success = '';
$error   = '';

if ($currentUser['role'] === 'Admin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['toggle_user_id'])) {
        $targetId = (int) $_POST['toggle_user_id'];
        if ($targetId === (int) $currentUser['user_id']) {
            $error = 'You cannot suspend your own Admin account.';
        } else {
            $stmt = $pdo->prepare("
                UPDATE dbo.Users
                SET account_status = CASE WHEN account_status = 'Active' THEN 'Suspended' ELSE 'Active' END
                WHERE user_id = ?
            ");
            $stmt->execute([$targetId]);
            $success = 'User account status updated.';
        }
    }

    if (isset($_POST['add_skill'])) {
        $name = trim($_POST['skill_name'] ?? '');
        $cat  = trim($_POST['category'] ?? '');
        if ($name === '' || $cat === '') {
            $error = 'Skill name and category are required.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO dbo.AI_Skills (skill_name, category) VALUES (?, ?)");
                $stmt->execute([$name, $cat]);
                $success = 'Added new AI skill: ' . $name;
            } catch (PDOException $ex) {
                $error = 'Could not add skill (it may already exist).';
            }
        }
    }

    if (isset($_POST['update_complaint'])) {
        $cid = (int) ($_POST['complaint_id'] ?? 0);
        $st  = $_POST['status'] ?? 'Open';
        $note = trim($_POST['resolution_note'] ?? '');
        $stmt = $pdo->prepare("UPDATE dbo.Complaints SET status = ?, resolution_note = ? WHERE complaint_id = ?");
        $stmt->execute([$st, $note !== '' ? $note : null, $cid]);
        $success = 'Complaint #' . $cid . ' updated.';
    }
}

$users = $pdo->query("SELECT user_id, full_name, email, role, account_status FROM dbo.Users ORDER BY user_id ASC")->fetchAll();
$skills = $pdo->query("SELECT skill_id, skill_name, category FROM dbo.AI_Skills ORDER BY category ASC, skill_name ASC")->fetchAll();
$complaints = $pdo->query("
    SELECT c.*, u.full_name AS filed_by_name, u.role AS filed_by_role, p.title AS project_title
    FROM dbo.Complaints c
    INNER JOIN dbo.Users u ON c.filed_by_user_id = u.user_id
    LEFT JOIN dbo.Projects p ON c.project_id = p.project_id
    ORDER BY
        CASE c.status WHEN 'Open' THEN 1 WHEN 'In Review' THEN 2 ELSE 3 END,
        c.complaint_id DESC
")->fetchAll();

$pageTitle = 'Admin Panel';
require_once __DIR__ . '/includes/header.php';
?>

<h2 class="mb-3">Admin Management Console</h2>

<?php if ($currentUser['role'] !== 'Admin'): ?>
    <div class="alert alert-warning">
        Admin access required. Switch to <strong>System Admin (Admin)</strong> in the top-right bar.
    </div>
<?php else: ?>
    <?php if ($success !== ''): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <!-- 1. Manage Complaints -->
    <div class="card p-4 mb-4">
        <h4 class="mb-3">1. Complaints &amp; Disputes (<?= count($complaints) ?>)</h4>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Filed By</th>
                        <th>Subject &amp; Details</th>
                        <th>Status &amp; Resolution</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($complaints as $c): ?>
                        <tr>
                            <td><?= (int) $c['complaint_id'] ?></td>
                            <td class="small">
                                <strong><?= e($c['filed_by_name']) ?></strong>
                                <div class="text-muted"><?= e($c['filed_by_role']) ?></div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e($c['subject']) ?></div>
                                <div class="text-muted"><?= e($c['description']) ?></div>
                                <?php if (!empty($c['project_title'])): ?>
                                    <span class="badge bg-light text-dark border mt-1"><?= e($c['project_title']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="min-width: 300px;">
                                <form method="POST" class="row g-2">
                                    <input type="hidden" name="complaint_id" value="<?= (int) $c['complaint_id'] ?>">
                                    <div class="col-5">
                                        <select name="status" class="form-select form-select-sm">
                                            <?php foreach (['Open', 'In Review', 'Resolved'] as $st): ?>
                                                <option value="<?= $st ?>" <?= $c['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-7">
                                        <button type="submit" name="update_complaint" value="1" class="btn btn-sm btn-primary w-100">Save</button>
                                    </div>
                                    <div class="col-12">
                                        <input type="text" name="resolution_note" class="form-control form-control-sm" placeholder="Resolution note..." value="<?= e($c['resolution_note']) ?>">
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-4">
        <!-- 2. Manage Skill Categories -->
        <div class="col-lg-5">
            <div class="card p-4 h-100">
                <h4 class="mb-3">2. AI Skill Categories (<?= count($skills) ?>)</h4>
                <form method="POST" class="row g-2 mb-3">
                    <div class="col-6">
                        <input type="text" name="skill_name" class="form-control form-control-sm" placeholder="New Skill Name" required>
                    </div>
                    <div class="col-4">
                        <input type="text" name="category" class="form-control form-control-sm" placeholder="Category" required>
                    </div>
                    <div class="col-2">
                        <button type="submit" name="add_skill" value="1" class="btn btn-sm btn-success w-100">Add</button>
                    </div>
                </form>

                <div class="table-responsive" style="max-height: 360px;">
                    <table class="table table-sm table-striped mb-0">
                        <thead>
                            <tr><th>Skill</th><th>Category</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($skills as $sk): ?>
                                <tr>
                                    <td><?= e($sk['skill_name']) ?></td>
                                    <td class="text-muted small"><?= e($sk['category']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- 3. Manage User Accounts -->
        <div class="col-lg-7">
            <div class="card p-4 h-100">
                <h4 class="mb-3">3. User Accounts (<?= count($users) ?>)</h4>
                <div class="table-responsive" style="max-height: 410px;">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td class="small">
                                        <strong><?= e($u['full_name']) ?></strong>
                                        <div class="text-muted"><?= e($u['email']) ?></div>
                                    </td>
                                    <td><span class="badge bg-secondary"><?= e($u['role']) ?></span></td>
                                    <td><span class="badge <?= statusBadgeClass($u['account_status']) ?>"><?= e($u['account_status']) ?></span></td>
                                    <td>
                                        <?php if ((int) $u['user_id'] !== (int) $currentUser['user_id']): ?>
                                            <form method="POST">
                                                <button type="submit" name="toggle_user_id" value="<?= (int) $u['user_id'] ?>" class="btn btn-sm btn-outline-dark">
                                                    <?= $u['account_status'] === 'Active' ? 'Suspend' : 'Activate' ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted small">Current</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$allSkills = $pdo->query("SELECT skill_id, skill_name FROM dbo.AI_Skills ORDER BY skill_name ASC")->fetchAll();

$searchQuery  = trim($_GET['q'] ?? '');
$skillFilter  = isset($_GET['skill_id']) && $_GET['skill_id'] !== '' ? (int) $_GET['skill_id'] : null;
$statusFilter = trim($_GET['status'] ?? '');

$sql = "
    SELECT DISTINCT
        v.project_id,
        v.title,
        v.description,
        v.budget,
        v.accepted_price,
        v.deadline,
        v.project_status,
        v.company_name,
        v.client_location,
        v.freelancer_name,
        v.proposal_count,
        v.progress_percent,
        v.is_overdue
    FROM dbo.vw_ProjectTrackerSummary v
    LEFT JOIN dbo.Project_Requirements pr ON v.project_id = pr.project_id
    WHERE 1 = 1
";

$params = [];
if ($searchQuery !== '') {
    $sql .= " AND (v.title LIKE ? OR v.description LIKE ? OR v.company_name LIKE ?)";
    $like = '%' . $searchQuery . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($skillFilter !== null && $skillFilter > 0) {
    $sql .= " AND pr.skill_id = ?";
    $params[] = $skillFilter;
}
if ($statusFilter !== '') {
    $sql .= " AND v.project_status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY v.project_id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$projects = $stmt->fetchAll();

$skillsByProject = [];
if (!empty($projects)) {
    $projectIds = array_map(fn($p) => (int) $p['project_id'], $projects);
    $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
    $reqStmt = $pdo->prepare("
        SELECT pr.project_id, s.skill_name, pr.required_level
        FROM dbo.Project_Requirements pr
        INNER JOIN dbo.AI_Skills s ON pr.skill_id = s.skill_id
        WHERE pr.project_id IN ($placeholders)
        ORDER BY s.skill_name ASC
    ");
    $reqStmt->execute($projectIds);
    foreach ($reqStmt->fetchAll() as $row) {
        $skillsByProject[(int) $row['project_id']][] = $row;
    }
}

$pageTitle = 'Browse Projects';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-1">AI Projects Directory</h2>
        <p class="text-muted mb-0">
            Showing <strong><?= count($projects) ?></strong> project(s). Open any project to view proposals, tasks, payments, and reviews.
        </p>
    </div>
    <?php if ($currentUser['role'] === 'Client'): ?>
        <a href="post_project.php" class="btn btn-primary">+ Post New Project</a>
    <?php endif; ?>
</div>

<div class="card p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Keyword</label>
            <input type="text" name="q" class="form-control" placeholder="e.g., Chatbot, Cake Shop, Vision" value="<?= e($searchQuery) ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Required AI Skill</label>
            <select name="skill_id" class="form-select">
                <option value="">All AI Skills</option>
                <?php foreach ($allSkills as $sk): ?>
                    <option value="<?= (int) $sk['skill_id'] ?>" <?= $skillFilter === (int) $sk['skill_id'] ? 'selected' : '' ?>>
                        <?= e($sk['skill_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Status</label>
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <?php foreach (['Open', 'In Progress', 'Completed', 'Cancelled'] as $st): ?>
                    <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-dark flex-grow-1">Filter</button>
            <a href="browse_projects.php" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>
</div>

<?php if (empty($projects)): ?>
    <div class="card p-5 text-center text-muted">No matching projects found.</div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($projects as $proj): ?>
            <?php $pid = (int) $proj['project_id']; ?>
            <div class="col-12">
                <div class="card p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <span class="badge <?= statusBadgeClass($proj['project_status']) ?> me-1"><?= e($proj['project_status']) ?></span>
                            <?php if ((int) $proj['is_overdue'] === 1): ?>
                                <span class="badge bg-danger me-1">Overdue</span>
                            <?php endif; ?>
                            <span class="text-muted small">
                                Project #<?= $pid ?> &middot; <strong><?= e($proj['company_name']) ?></strong>
                                <?= !empty($proj['client_location']) ? ' (' . e($proj['client_location']) . ')' : '' ?>
                            </span>
                            <h4 class="mt-1 mb-0">
                                <a href="project_details.php?id=<?= $pid ?>" class="text-decoration-none text-dark">
                                    <?= e($proj['title']) ?>
                                </a>
                            </h4>
                        </div>
                        <div class="text-md-end">
                            <div class="fs-5 fw-bold text-primary">
                                <?= $proj['accepted_price'] !== null ? e(formatCurrency($proj['accepted_price'])) . ' (Accepted)' : e(formatCurrency($proj['budget'])) . ' (Budget)' ?>
                            </div>
                            <div class="small text-muted">
                                Deadline: <strong><?= e($proj['deadline']) ?></strong>
                                &middot; Proposals: <strong><?= (int) $proj['proposal_count'] ?></strong>
                            </div>
                        </div>
                    </div>

                    <p class="mb-3"><?= nl2br(e($proj['description'])) ?></p>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                        <div>
                            <?php foreach ($skillsByProject[$pid] ?? [] as $req): ?>
                                <span class="skill-badge"><?= e($req['skill_name']) ?> (<?= e($req['required_level']) ?>)</span>
                            <?php endforeach; ?>
                        </div>

                        <div class="d-flex align-items-center gap-3">
                            <?php if ($proj['project_status'] !== 'Open'): ?>
                                <span class="small text-muted">
                                    Progress: <strong><?= (int) $proj['progress_percent'] ?>%</strong>
                                    <?= !empty($proj['freelancer_name']) ? ' &middot; ' . e($proj['freelancer_name']) : '' ?>
                                </span>
                            <?php endif; ?>
                            <a href="project_details.php?id=<?= $pid ?>" class="btn btn-sm btn-primary">
                                Open Project Hub &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

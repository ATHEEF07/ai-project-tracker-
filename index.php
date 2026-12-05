<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

// Live KPIs from SQL Server
$kpis = $pdo->query("
    SELECT
        COUNT(*) AS total_projects,
        SUM(CASE WHEN project_status = 'Open' THEN 1 ELSE 0 END) AS open_projects,
        SUM(CASE WHEN project_status = 'In Progress' THEN 1 ELSE 0 END) AS active_projects,
        SUM(CASE WHEN project_status = 'Completed' THEN 1 ELSE 0 END) AS completed_projects,
        SUM(is_overdue) AS overdue_projects,
        ISNULL(SUM(total_paid), 0) AS total_paid,
        ISNULL(SUM(outstanding_balance), 0) AS total_outstanding
    FROM dbo.vw_ProjectTrackerSummary
")->fetch();
$totalSpecialists = (int) $pdo->query("SELECT COUNT(*) FROM dbo.Freelancers")->fetchColumn();

// Role-filtered project highlights
if ($currentUser['role'] === 'Client' && !empty($currentUser['client_id'])) {
    $stmt = $pdo->prepare("
        SELECT * FROM dbo.vw_ProjectTrackerSummary
        WHERE client_id = ?
        ORDER BY project_id ASC
    ");
    $stmt->execute([(int) $currentUser['client_id']]);
    $myProjects = $stmt->fetchAll();
} elseif ($currentUser['role'] === 'Freelancer' && !empty($currentUser['freelancer_id'])) {
    $stmt = $pdo->prepare("
        SELECT * FROM dbo.vw_ProjectTrackerSummary
        WHERE freelancer_id = ? OR project_status = 'Open'
        ORDER BY CASE WHEN freelancer_id = ? THEN 0 ELSE 1 END, project_id ASC
    ");
    $stmt->execute([(int) $currentUser['freelancer_id'], (int) $currentUser['freelancer_id']]);
    $myProjects = $stmt->fetchAll();
} else {
    $myProjects = $pdo->query("SELECT TOP 8 * FROM dbo.vw_ProjectTrackerSummary ORDER BY project_id ASC")->fetchAll();
}

$openComplaints = (int) $pdo->query("SELECT COUNT(*) FROM dbo.Complaints WHERE status <> 'Resolved'")->fetchColumn();

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Modern Hero Banner -->
<section class="hero-banner">
    <div class="hero-grid">
        <div class="hero-copy">
            <h1 class="hero-title">
                Build Production<br>
                <span>Artificial Intelligence</span><br>
                with Verified Specialists
            </h1>
            <p class="hero-subtitle">
                AI Project Tracker connects organizations with skilled Machine Learning, Deep Learning,
                NLP, Computer Vision, and Generative AI freelancers—backed by structured proposals,
                milestone tracking, payment monitoring, and verified reviews.
            </p>
            <div class="hero-actions">
                <?php if ($currentUser['role'] === 'Client'): ?>
                    <a href="post_project.php" class="btn btn-hero-primary">Hire AI Talent</a>
                <?php else: ?>
                    <a href="browse_freelancers.php" class="btn btn-hero-primary">Find AI Talent</a>
                <?php endif; ?>
                <a href="register.php" class="btn btn-hero-ghost">Join as AI Specialist</a>
                <a href="browse_projects.php" class="btn btn-hero-ghost">Explore Projects</a>
            </div>
            <div class="hero-metrics">
                <div>
                    <div class="hero-metric-val"><?= $totalSpecialists ?>+</div>
                    <div class="hero-metric-lbl">Verified AI Specialists</div>
                </div>
                <div>
                    <div class="hero-metric-val"><?= (int) $kpis['total_projects'] ?>+</div>
                    <div class="hero-metric-lbl">AI Projects Published</div>
                </div>
                <div>
                    <div class="hero-metric-val"><?= e(formatCurrency($kpis['total_paid'])) ?></div>
                    <div class="hero-metric-lbl">Settled Milestones</div>
                </div>
            </div>
        </div>

        <div class="hero-visual">
            <svg viewBox="0 0 420 220" width="100%" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="AI Collaboration Network">
                <defs>
                    <radialGradient id="globeGlow" cx="50%" cy="50%" r="50%">
                        <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.55"/>
                        <stop offset="65%" stop-color="#10b981" stop-opacity="0.22"/>
                        <stop offset="100%" stop-color="#0f172a" stop-opacity="0"/>
                    </radialGradient>
                </defs>
                <rect width="420" height="220" rx="10" fill="#0b1324"/>
                <circle cx="210" cy="110" r="95" fill="url(#globeGlow)"/>
                <g stroke="#38bdf8" stroke-opacity="0.4" stroke-width="1.3">
                    <line x1="65" y1="60" x2="210" y2="110"/>
                    <line x1="120" y1="165" x2="210" y2="110"/>
                    <line x1="345" y1="55" x2="210" y2="110"/>
                    <line x1="355" y1="160" x2="210" y2="110"/>
                    <line x1="65" y1="60" x2="170" y2="42"/>
                    <line x1="170" y1="42" x2="345" y2="55"/>
                    <line x1="120" y1="165" x2="275" y2="180"/>
                    <line x1="275" y1="180" x2="355" y2="160"/>
                </g>
                <circle cx="210" cy="110" r="36" fill="none" stroke="#34d399" stroke-width="1.5" stroke-dasharray="4 3"/>
                <circle cx="210" cy="110" r="56" fill="none" stroke="#38bdf8" stroke-opacity="0.45" stroke-width="1"/>
                <text x="210" y="106" text-anchor="middle" fill="#ffffff" font-size="13" font-weight="700" font-family="Segoe UI, sans-serif">AI HUB</text>
                <text x="210" y="123" text-anchor="middle" fill="#a7f3d0" font-size="9.5" font-family="Segoe UI, sans-serif">NLP &bull; ML &bull; CV</text>
                <g fill="#fde68a">
                    <circle cx="65" cy="60" r="5"/><circle cx="170" cy="42" r="4"/>
                    <circle cx="345" cy="55" r="5"/><circle cx="120" cy="165" r="4.5"/>
                    <circle cx="275" cy="180" r="4"/><circle cx="355" cy="160" r="5"/>
                </g>
            </svg>
            <div class="hero-visual-caption">
                <span>AI Collaboration &amp; Milestone Network</span>
                <span>Verified Talent &middot; Live Tracking</span>
            </div>
        </div>
    </div>
</section>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="mb-1">Welcome, <?= e($currentUser['full_name']) ?></h2>
        <p class="text-muted mb-0">
            Role: <strong><?= e($currentUser['role']) ?></strong>
            <?php if (!empty($currentUser['company_name'])): ?>
                &middot; <?= e($currentUser['company_name']) ?>
            <?php elseif (!empty($currentUser['headline'])): ?>
                &middot; <?= e($currentUser['headline']) ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <?php if ($currentUser['role'] === 'Client'): ?>
            <a href="post_project.php" class="btn btn-primary">+ Post Project</a>
        <?php endif; ?>
        <a href="browse_projects.php" class="btn btn-outline-dark">All Projects</a>
        <?php if ($currentUser['role'] === 'Admin'): ?>
            <a href="admin.php" class="btn btn-warning">Admin Panel (<?= $openComplaints ?> open)</a>
        <?php elseif ($currentUser['role'] === 'Manager'): ?>
            <a href="reports.php" class="btn btn-success">Open Manager Reports</a>
        <?php endif; ?>
    </div>
</div>

<!-- Platform KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Open / Active Projects</div>
            <div class="stat-value"><?= (int) $kpis['open_projects'] ?> / <?= (int) $kpis['active_projects'] ?></div>
            <div class="small text-muted"><?= (int) $kpis['completed_projects'] ?> completed</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Overdue Projects</div>
            <div class="stat-value text-danger"><?= (int) $kpis['overdue_projects'] ?></div>
            <div class="small text-muted">Past deadline &amp; unfinished</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Total Paid</div>
            <div class="stat-value text-success" style="font-size:1.35rem;"><?= e(formatCurrency($kpis['total_paid'])) ?></div>
            <div class="small text-muted">Recorded payments</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card p-3">
            <div class="text-muted small">Total Outstanding</div>
            <div class="stat-value text-primary" style="font-size:1.35rem;"><?= e(formatCurrency($kpis['total_outstanding'])) ?></div>
            <div class="small text-muted">Across active contracts</div>
        </div>
    </div>
</div>

<!-- Project Tracker Table -->
<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">
            <?= $currentUser['role'] === 'Client' ? 'My Posted Projects' : ($currentUser['role'] === 'Freelancer' ? 'My Assigned & Open Projects' : 'Platform Project Overview') ?>
        </h5>
    </div>

    <?php if (empty($myProjects)): ?>
        <p class="text-muted mb-0">No projects to display yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Project Title</th>
                        <th>Client / Freelancer</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Contract / Budget</th>
                        <th>Outstanding</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myProjects as $p): ?>
                        <tr>
                            <td><?= (int) $p['project_id'] ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($p['title']) ?></div>
                                <div class="small text-muted">
                                    Deadline: <?= e($p['deadline']) ?>
                                    <?php if ((int) $p['is_overdue'] === 1): ?>
                                        <span class="badge bg-danger ms-1">Overdue</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="small">
                                <div><strong>Client:</strong> <?= e($p['company_name']) ?></div>
                                <div><strong>Freelancer:</strong> <?= e($p['freelancer_name'] ?? 'Not assigned') ?></div>
                            </td>
                            <td>
                                <span class="badge <?= statusBadgeClass($p['project_status']) ?>">
                                    <?= e($p['project_status']) ?>
                                </span>
                            </td>
                            <td style="min-width:130px;">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span><?= (int) $p['completed_tasks'] ?>/<?= (int) $p['total_tasks'] ?> tasks</span>
                                    <strong><?= (int) $p['progress_percent'] ?>%</strong>
                                </div>
                                <div class="progress">
                                    <div class="progress-bar bg-success" style="width: <?= (int) $p['progress_percent'] ?>%"></div>
                                </div>
                            </td>
                            <td class="small">
                                <?php if ($p['accepted_price'] !== null): ?>
                                    <strong><?= e(formatCurrency($p['accepted_price'])) ?></strong>
                                    <div class="text-muted">Budget: <?= e(formatCurrency($p['budget'])) ?></div>
                                <?php else: ?>
                                    <?= e(formatCurrency($p['budget'])) ?>
                                    <div class="text-muted"><?= (int) $p['proposal_count'] ?> proposal(s)</div>
                                <?php endif; ?>
                            </td>
                            <td class="small fw-semibold">
                                <?= $p['assignment_id'] !== null ? e(formatCurrency($p['outstanding_balance'])) : '—' ?>
                            </td>
                            <td>
                                <a href="project_details.php?id=<?= (int) $p['project_id'] ?>" class="btn btn-sm btn-outline-primary">
                                    Open Hub
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

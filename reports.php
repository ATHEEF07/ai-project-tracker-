<?php
//Feature reviewed and tested by hasini-meth
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$monthsBack   = isset($_GET['months']) ? (int) $_GET['months'] : 6;
$statusFilter = trim($_GET['overdue_status'] ?? '');

// View 2: Platform Summary by Status
$platformSummary = $pdo->query("SELECT * FROM dbo.vw_ManagerPlatformReport ORDER BY project_status ASC")->fetchAll();

// Stored Procedure 3: Overdue Projects Report
$stmtOverdue = $pdo->prepare("EXEC dbo.sp_GetOverdueProjectsReport @status_filter = ?");
$stmtOverdue->execute([$statusFilter !== '' ? $statusFilter : null]);
$overdueProjects = $stmtOverdue->fetchAll();
$stmtOverdue->closeCursor();

// Stored Procedure 4: Monthly Payment Trends
$stmtTrends = $pdo->prepare("EXEC dbo.sp_GetPaymentTrendsReport @months_back = ?");
$stmtTrends->execute([$monthsBack]);
$paymentTrends = $stmtTrends->fetchAll();
$stmtTrends->closeCursor();

// Top Freelancers from View 3
$topFreelancers = $pdo->query("
    SELECT TOP 6 *
    FROM dbo.vw_FreelancerServicesSummary
    ORDER BY avg_rating DESC, total_assignments DESC
")->fetchAll();

// Client Spending Summary
$clientSummary = $pdo->query("
    SELECT
        company_name,
        COUNT(*) AS total_projects,
        SUM(ISNULL(accepted_price, 0)) AS total_contracted,
        SUM(total_paid) AS total_paid,
        SUM(outstanding_balance) AS total_outstanding
    FROM dbo.vw_ProjectTrackerSummary
    GROUP BY company_name
    ORDER BY total_contracted DESC
")->fetchAll();

$pageTitle = 'Manager Reports';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-1">Manager Analytics &amp; Reports</h2>
        <p class="text-muted mb-0">Platform performance, overdue projects, and monthly payment trends.</p>
    </div>
</div>

<?php if ($currentUser['role'] !== 'Manager'): ?>
    <div class="alert alert-warning">
        Manager role recommended. Switch to <strong>Operations Manager (Manager)</strong> in the top-right bar (reports shown below for preview).
    </div>
<?php endif; ?>

<!-- 1. Platform Status & Revenue Breakdown -->
<div class="card p-4 mb-4">
    <h4 class="mb-3">1. Projects &amp; Revenue Breakdown</h4>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Status</th>
                    <th>Projects</th>
                    <th>Overdue</th>
                    <th>Posted Budget</th>
                    <th>Accepted Contracts</th>
                    <th>Collected</th>
                    <th>Outstanding</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($platformSummary as $row): ?>
                    <tr>
                        <td><span class="badge <?= statusBadgeClass($row['project_status']) ?>"><?= e($row['project_status']) ?></span></td>
                        <td class="fw-bold"><?= (int) $row['project_count'] ?></td>
                        <td class="<?= (int) $row['overdue_count'] > 0 ? 'text-danger fw-bold' : '' ?>"><?= (int) $row['overdue_count'] ?></td>
                        <td><?= e(formatCurrency($row['total_posted_budget'])) ?></td>
                        <td><?= e(formatCurrency($row['total_contract_value'])) ?></td>
                        <td class="text-success fw-semibold"><?= e(formatCurrency($row['total_collected'])) ?></td>
                        <td class="text-danger fw-semibold"><?= e(formatCurrency($row['total_outstanding'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- 2. Overdue Projects -->
    <div class="col-lg-7">
        <div class="card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="mb-0">2. Overdue Projects</h4>
                <form method="GET" class="d-flex gap-2">
                    <input type="hidden" name="months" value="<?= $monthsBack ?>">
                    <select name="overdue_status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Unfinished</option>
                        <option value="In Progress" <?= $statusFilter === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="Open" <?= $statusFilter === 'Open' ? 'selected' : '' ?>>Open</option>
                    </select>
                </form>
            </div>
            <?php if (empty($overdueProjects)): ?>
                <p class="text-muted mb-0">No overdue projects found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Project</th>
                                <th>Client / Freelancer</th>
                                <th>Days Overdue</th>
                                <th>Progress</th>
                                <th>Outstanding</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overdueProjects as $op): ?>
                                <tr>
                                    <td>
                                        <a href="project_details.php?id=<?= (int) $op['project_id'] ?>" class="fw-semibold text-decoration-none">
                                            <?= e($op['title']) ?>
                                        </a>
                                    </td>
                                    <td class="small">
                                        <div><?= e($op['company_name']) ?></div>
                                        <div class="text-muted"><?= e($op['freelancer_name'] ?? 'Unassigned') ?></div>
                                    </td>
                                    <td><span class="badge bg-danger"><?= (int) $op['days_overdue'] ?> days</span></td>
                                    <td><?= (int) $op['progress_percent'] ?>%</td>
                                    <td class="small fw-semibold"><?= e(formatCurrency($op['outstanding_balance'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 3. Monthly Payment Trends -->
    <div class="col-lg-5">
        <div class="card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="mb-0">3. Payment Trends</h4>
                <form method="GET">
                    <input type="hidden" name="overdue_status" value="<?= e($statusFilter) ?>">
                    <select name="months" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="3" <?= $monthsBack === 3 ? 'selected' : '' ?>>Last 3 Months</option>
                        <option value="6" <?= $monthsBack === 6 ? 'selected' : '' ?>>Last 6 Months</option>
                        <option value="12" <?= $monthsBack === 12 ? 'selected' : '' ?>>Last 12 Months</option>
                    </select>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Payments</th>
                            <th>Total Received</th>
                            <th>Avg</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paymentTrends as $pt): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($pt['payment_month']) ?></td>
                                <td><?= (int) $pt['payment_count'] ?></td>
                                <td class="text-success fw-semibold"><?= e(formatCurrency($pt['total_received'])) ?></td>
                                <td class="small"><?= e(formatCurrency($pt['avg_payment'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- 4. Freelancer & Client Summaries -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card p-4 h-100">
            <h5 class="mb-3">Top AI Freelancers</h5>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Freelancer</th><th>Skills</th><th>Services</th><th>Jobs</th><th>Rating</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topFreelancers as $tf): ?>
                            <tr>
                                <td class="small">
                                    <strong><?= e($tf['full_name']) ?></strong>
                                    <div class="text-muted"><?= e($tf['headline']) ?></div>
                                </td>
                                <td><?= (int) $tf['skill_count'] ?></td>
                                <td><?= (int) $tf['service_count'] ?></td>
                                <td><?= (int) $tf['total_assignments'] ?></td>
                                <td><span class="badge bg-warning text-dark"><?= number_format((float) $tf['avg_rating'], 2) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card p-4 h-100">
            <h5 class="mb-3">Client Project &amp; Payment Summary</h5>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Client</th><th>Projects</th><th>Contracted</th><th>Paid</th><th>Outstanding</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clientSummary as $cs): ?>
                            <tr>
                                <td class="small fw-semibold"><?= e($cs['company_name']) ?></td>
                                <td><?= (int) $cs['total_projects'] ?></td>
                                <td class="small"><?= e(formatCurrency($cs['total_contracted'])) ?></td>
                                <td class="small text-success"><?= e(formatCurrency($cs['total_paid'])) ?></td>
                                <td class="small text-danger"><?= e(formatCurrency($cs['total_outstanding'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

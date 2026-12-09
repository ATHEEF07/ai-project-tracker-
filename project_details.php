<?php
// Feature reviewed and tested by Yenuka591
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$projectId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($projectId <= 0) {
    header('Location: browse_projects.php');
    exit;
}

$successMsg = '';
$errorMsg   = '';

// Helper to load the project summary from vw_ProjectTrackerSummary
function loadProjectSummary(PDO $pdo, int $projectId): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM dbo.vw_ProjectTrackerSummary WHERE project_id = ?");
    $stmt->execute([$projectId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$project = loadProjectSummary($pdo, $projectId);
if (!$project) {
    http_response_code(404);
    die('Project not found.');
}

$isOwningClient      = ($currentUser['role'] === 'Client' && (int) $currentUser['client_id'] === (int) $project['client_id']);
$isAssignedFreelancer = ($currentUser['role'] === 'Freelancer' && $project['freelancer_id'] !== null && (int) $currentUser['freelancer_id'] === (int) $project['freelancer_id']);

// Handle POST Actions inside the Unified Hub
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Freelancer submits a Proposal
    if (isset($_POST['submit_proposal'])) {
        if ($currentUser['role'] !== 'Freelancer' || empty($currentUser['freelancer_id'])) {
            $errorMsg = 'Only Freelancers can submit proposals.';
        } elseif ($project['project_status'] !== 'Open') {
            $errorMsg = 'Proposals are closed because this project is no longer Open.';
        } else {
            $bid  = (float) ($_POST['bid_amount'] ?? 0);
            $days = (int) ($_POST['delivery_days'] ?? 0);
            $note = trim($_POST['cover_note'] ?? '');

            if ($bid <= 0 || $days <= 0 || $note === '') {
                $errorMsg = 'Please enter a valid bid amount, delivery days, and cover note.';
            } else {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO dbo.Proposals (project_id, freelancer_id, bid_amount, delivery_days, cover_note, status)
                        VALUES (?, ?, ?, ?, ?, 'Pending')
                    ");
                    $stmt->execute([$projectId, (int) $currentUser['freelancer_id'], $bid, $days, $note]);
                    $successMsg = 'Proposal submitted successfully!';
                } catch (PDOException $ex) {
                    $errorMsg = 'Could not submit proposal (you may have already applied): ' . $ex->getMessage();
                }
            }
        }
    }

    // 2. Client accepts a Proposal -> Calls sp_AcceptProposal (and Trigger sets project In Progress)
    if (isset($_POST['accept_proposal_id'])) {
        if (!$isOwningClient) {
            $errorMsg = 'Only the client who posted this project can accept a proposal.';
        } else {
            $proposalId = (int) $_POST['accept_proposal_id'];
            try {
                $stmt = $pdo->prepare("EXEC dbo.sp_AcceptProposal @proposal_id = ?, @acting_client_id = ?");
                $stmt->execute([$proposalId, (int) $currentUser['client_id']]);
                $stmt->closeCursor();
                $successMsg = 'Proposal accepted! Assignment created and project is now In Progress.';
            } catch (PDOException $ex) {
                $errorMsg = 'Could not accept proposal: ' . $ex->getMessage();
            }
        }
    }

    // 3. Assigned Freelancer adds a Task
    if (isset($_POST['add_task'])) {
        if (!$isAssignedFreelancer || $project['assignment_id'] === null) {
            $errorMsg = 'Only the assigned freelancer can add tasks.';
        } else {
            $tTitle = trim($_POST['task_title'] ?? '');
            $tDesc  = trim($_POST['task_description'] ?? '');
            $tDue   = trim($_POST['due_date'] ?? '');

            if ($tTitle === '' || $tDue === '') {
                $errorMsg = 'Task title and due date are required.';
            } else {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO dbo.Tasks (assignment_id, title, description, due_date, status)
                        VALUES (?, ?, ?, ?, 'Pending')
                    ");
                    $stmt->execute([(int) $project['assignment_id'], $tTitle, $tDesc, $tDue]);
                    $successMsg = 'Task added and progress recalculated!';
                } catch (PDOException $ex) {
                    $errorMsg = 'Failed to add task: ' . $ex->getMessage();
                }
            }
        }
    }

    // 4. Assigned Freelancer updates Task status (Trigger auto-completes project when all tasks done)
    if (isset($_POST['update_task_status'])) {
        if (!$isAssignedFreelancer || $project['assignment_id'] === null) {
            $errorMsg = 'Only the assigned freelancer can update task status.';
        } else {
            $taskId = (int) ($_POST['task_id'] ?? 0);
            $newStatus = $_POST['new_status'] ?? 'Pending';
            if (!in_array($newStatus, ['Pending', 'In Progress', 'Completed'], true)) {
                $errorMsg = 'Invalid task status.';
            } else {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE dbo.Tasks
                        SET
                            status = ?,
                            completed_at = CASE WHEN ? = 'Completed' THEN SYSDATETIME() ELSE NULL END
                        WHERE task_id = ? AND assignment_id = ?
                    ");
                    $stmt->execute([$newStatus, $newStatus, $taskId, (int) $project['assignment_id']]);
                    $successMsg = 'Task status updated! Completion % and project status synced via trigger.';
                } catch (PDOException $ex) {
                    $errorMsg = 'Failed to update task: ' . $ex->getMessage();
                }
            }
        }
    }

    // 5. Owning Client records a Payment (Trigger blocks overpayment)
    if (isset($_POST['record_payment'])) {
        if (!$isOwningClient || $project['assignment_id'] === null) {
            $errorMsg = 'Only the owning client can record payments for an active assignment.';
        } else {
            $amount = (float) ($_POST['payment_amount'] ?? 0);
            $method = $_POST['payment_method'] ?? 'Bank Transfer';
            $ref    = trim($_POST['reference_no'] ?? '');
            $pDate  = trim($_POST['payment_date'] ?? date('Y-m-d'));

            if ($amount <= 0) {
                $errorMsg = 'Payment amount must be greater than Rs. 0.';
            } else {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO dbo.Payments (assignment_id, client_id, amount, payment_date, payment_method, reference_no, status)
                        VALUES (?, ?, ?, ?, ?, ?, 'Completed')
                    ");
                    $stmt->execute([
                        (int) $project['assignment_id'],
                        (int) $currentUser['client_id'],
                        $amount,
                        $pDate,
                        $method,
                        $ref !== '' ? $ref : null,
                    ]);
                    $successMsg = 'Payment of ' . formatCurrency($amount) . ' recorded!';
                } catch (PDOException $ex) {
                    $errorMsg = 'Payment rejected by database rule: ' . $ex->getMessage();
                }
            }
        }
    }

    // 6. Client or Assigned Freelancer leaves a Review after completion
    if (isset($_POST['submit_review'])) {
        if ((!$isOwningClient && !$isAssignedFreelancer) || $project['assignment_id'] === null) {
            $errorMsg = 'Only the project client or assigned freelancer can leave a review.';
        } elseif ($project['project_status'] !== 'Completed') {
            $errorMsg = 'Reviews can only be submitted once the project is Completed.';
        } else {
            $rating  = (int) ($_POST['rating'] ?? 5);
            $comment = trim($_POST['comment'] ?? '');
            $revieweeUserId = $isOwningClient
                ? (int) $project['freelancer_user_id']
                : (int) $project['client_user_id'];

            if ($rating < 1 || $rating > 5 || $comment === '') {
                $errorMsg = 'Please provide a rating (1–5) and a comment.';
            } else {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO dbo.Reviews (assignment_id, reviewer_user_id, reviewee_user_id, rating, comment)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        (int) $project['assignment_id'],
                        (int) $currentUser['user_id'],
                        $revieweeUserId,
                        $rating,
                        $comment,
                    ]);
                    $successMsg = 'Review submitted successfully!';
                } catch (PDOException $ex) {
                    $errorMsg = 'You have already submitted a review for this project: ' . $ex->getMessage();
                }
            }
        }
    }

    // Refresh summary after any POST
    $project = loadProjectSummary($pdo, $projectId);
    $isOwningClient       = ($currentUser['role'] === 'Client' && (int) $currentUser['client_id'] === (int) $project['client_id']);
    $isAssignedFreelancer = ($currentUser['role'] === 'Freelancer' && $project['freelancer_id'] !== null && (int) $currentUser['freelancer_id'] === (int) $project['freelancer_id']);
}

// Load Required Skills
$stmtReq = $pdo->prepare("
    SELECT s.skill_name, pr.required_level
    FROM dbo.Project_Requirements pr
    INNER JOIN dbo.AI_Skills s ON pr.skill_id = s.skill_id
    WHERE pr.project_id = ?
    ORDER BY s.skill_name ASC
");
$stmtReq->execute([$projectId]);
$requiredSkills = $stmtReq->fetchAll();

// Load Proposals
$stmtProp = $pdo->prepare("
    SELECT
        pr.*,
        u.full_name AS freelancer_name,
        f.headline,
        dbo.fn_GetFreelancerAvgRating(f.freelancer_id) AS avg_rating
    FROM dbo.Proposals pr
    INNER JOIN dbo.Freelancers f ON pr.freelancer_id = f.freelancer_id
    INNER JOIN dbo.Users u       ON f.user_id = u.user_id
    WHERE pr.project_id = ?
    ORDER BY
        CASE pr.status WHEN 'Accepted' THEN 1 WHEN 'Pending' THEN 2 ELSE 3 END,
        pr.bid_amount ASC
");
$stmtProp->execute([$projectId]);
$proposals = $stmtProp->fetchAll();

$alreadyApplied = false;
if ($currentUser['role'] === 'Freelancer' && !empty($currentUser['freelancer_id'])) {
    foreach ($proposals as $pr) {
        if ((int) $pr['freelancer_id'] === (int) $currentUser['freelancer_id']) {
            $alreadyApplied = true;
            break;
        }
    }
}

// Load Tasks, Payments, Reviews if Assignment exists
$tasks = [];
$payments = [];
$reviews = [];
$alreadyReviewed = false;

if ($project['assignment_id'] !== null) {
    $aid = (int) $project['assignment_id'];

    $stmtT = $pdo->prepare("SELECT * FROM dbo.Tasks WHERE assignment_id = ? ORDER BY due_date ASC, task_id ASC");
    $stmtT->execute([$aid]);
    $tasks = $stmtT->fetchAll();

    $stmtPay = $pdo->prepare("SELECT * FROM dbo.Payments WHERE assignment_id = ? ORDER BY payment_date DESC, payment_id DESC");
    $stmtPay->execute([$aid]);
    $payments = $stmtPay->fetchAll();

    $stmtRev = $pdo->prepare("
        SELECT
            r.*,
            ru.full_name AS reviewer_name,
            ru.role      AS reviewer_role,
            eu.full_name AS reviewee_name
        FROM dbo.Reviews r
        INNER JOIN dbo.Users ru ON r.reviewer_user_id = ru.user_id
        INNER JOIN dbo.Users eu ON r.reviewee_user_id = eu.user_id
        WHERE r.assignment_id = ?
        ORDER BY r.created_at ASC
    ");
    $stmtRev->execute([$aid]);
    $reviews = $stmtRev->fetchAll();

    foreach ($reviews as $rv) {
        if ((int) $rv['reviewer_user_id'] === (int) $currentUser['user_id']) {
            $alreadyReviewed = true;
            break;
        }
    }
}

$pageTitle = $project['title'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="mb-3">
    <a href="browse_projects.php" class="text-decoration-none small">&larr; Back to Projects</a>
</div>

<?php if ($successMsg !== ''): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>
<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger"><?= e($errorMsg) ?></div>
<?php endif; ?>

<!-- Unified Project Header Card -->
<div class="card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
            <span class="badge <?= statusBadgeClass($project['project_status']) ?> me-1"><?= e($project['project_status']) ?></span>
            <?php if ((int) $project['is_overdue'] === 1): ?>
                <span class="badge bg-danger me-1">Overdue</span>
            <?php endif; ?>
            <span class="text-muted small">Project #<?= (int) $project['project_id'] ?></span>
            <h2 class="mt-1 mb-1"><?= e($project['title']) ?></h2>
            <p class="text-muted mb-2">
                Client: <strong><?= e($project['company_name']) ?></strong> (<?= e($project['client_contact_name']) ?>)
                &middot; Deadline: <strong><?= e($project['deadline']) ?></strong>
                <?php if (!empty($project['freelancer_name'])): ?>
                    &middot; Assigned Freelancer: <strong><?= e($project['freelancer_name']) ?></strong>
                <?php endif; ?>
            </p>
            <div>
                <?php foreach ($requiredSkills as $rs): ?>
                    <span class="skill-badge"><?= e($rs['skill_name']) ?> (<?= e($rs['required_level']) ?>)</span>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="text-md-end">
            <div class="small text-muted">Posted Budget</div>
            <div class="fw-semibold mb-1"><?= e(formatCurrency($project['budget'])) ?></div>
            <?php if ($project['accepted_price'] !== null): ?>
                <div class="small text-muted">Accepted Contract Price</div>
                <div class="fs-4 fw-bold text-primary"><?= e(formatCurrency($project['accepted_price'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <p class="mt-3 mb-3"><?= nl2br(e($project['description'])) ?></p>

    <?php if ($project['assignment_id'] !== null): ?>
        <div class="row g-3 pt-3 border-top align-items-center">
            <div class="col-md-6">
                <div class="d-flex justify-content-between small mb-1">
                    <span>Task Progress (<?= (int) $project['completed_tasks'] ?> of <?= (int) $project['total_tasks'] ?> completed)</span>
                    <strong><?= (int) $project['progress_percent'] ?>%</strong>
                </div>
                <div class="progress">
                    <div class="progress-bar bg-success" style="width: <?= (int) $project['progress_percent'] ?>%"></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Total Paid</div>
                <div class="fw-bold text-success"><?= e(formatCurrency($project['total_paid'])) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Outstanding Balance</div>
                <div class="fw-bold text-danger"><?= e(formatCurrency($project['outstanding_balance'])) ?></div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- 1. PROPOSALS SECTION -->
<div class="card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">1. Proposals (<?= count($proposals) ?>)</h4>
        <span class="small text-muted">At most one accepted proposal per project</span>
    </div>

    <?php if (empty($proposals)): ?>
        <p class="text-muted">No proposals submitted yet.</p>
    <?php else: ?>
        <div class="table-responsive mb-3">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Freelancer</th>
                        <th>Bid Amount</th>
                        <th>Delivery</th>
                        <th>Cover Note</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($proposals as $pr): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($pr['freelancer_name']) ?></div>
                                <div class="small text-muted"><?= e($pr['headline']) ?> &middot; Rating <?= number_format((float) $pr['avg_rating'], 2) ?>/5</div>
                            </td>
                            <td class="fw-bold"><?= e(formatCurrency($pr['bid_amount'])) ?></td>
                            <td><?= (int) $pr['delivery_days'] ?> days</td>
                            <td class="small"><?= e($pr['cover_note']) ?></td>
                            <td>
                                <span class="badge <?= statusBadgeClass($pr['status']) ?>"><?= e($pr['status']) ?></span>
                            </td>
                            <td>
                                <?php if ($isOwningClient && $project['project_status'] === 'Open' && $pr['status'] === 'Pending'): ?>
                                    <form method="POST">
                                        <button type="submit" name="accept_proposal_id" value="<?= (int) $pr['proposal_id'] ?>" class="btn btn-sm btn-success">
                                            Accept Proposal
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($currentUser['role'] === 'Freelancer' && $project['project_status'] === 'Open'): ?>
        <?php if ($alreadyApplied): ?>
            <div class="alert alert-info mb-0 small">You have already submitted a proposal for this project.</div>
        <?php else: ?>
            <div class="border rounded p-3 bg-light">
                <h6 class="mb-3">Submit Your Proposal</h6>
                <form method="POST" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Proposed Price (Rs.)</label>
                        <input type="number" name="bid_amount" class="form-control" min="1" step="0.01" placeholder="45000" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Delivery Time (Days)</label>
                        <input type="number" name="delivery_days" class="form-control" min="1" placeholder="12" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Cover Note / Approach</label>
                        <textarea name="cover_note" rows="2" class="form-control" placeholder="Explain how you will deliver this AI project..." required></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" name="submit_proposal" value="1" class="btn btn-primary">Submit Proposal</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($project['assignment_id'] !== null): ?>
    <!-- 2. TASKS & PROGRESS SECTION -->
    <div class="card p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">2. Tasks &amp; Progress (<?= (int) $project['progress_percent'] ?>%)</h4>
        </div>

        <?php if (empty($tasks)): ?>
            <p class="text-muted">No tasks added yet (Progress: 0%).</p>
        <?php else: ?>
            <div class="table-responsive mb-3">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Task</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tasks as $t): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= e($t['title']) ?></div>
                                    <?php if (!empty($t['description'])): ?>
                                        <div class="small text-muted"><?= e($t['description']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e($t['due_date']) ?></td>
                                <td>
                                    <span class="badge <?= statusBadgeClass($t['status']) ?>"><?= e($t['status']) ?></span>
                                </td>
                                <td>
                                    <?php if ($isAssignedFreelancer): ?>
                                        <form method="POST" class="d-flex gap-2">
                                            <input type="hidden" name="task_id" value="<?= (int) $t['task_id'] ?>">
                                            <select name="new_status" class="form-select form-select-sm w-auto">
                                                <?php foreach (['Pending', 'In Progress', 'Completed'] as $st): ?>
                                                    <option value="<?= $st ?>" <?= $t['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" name="update_task_status" value="1" class="btn btn-sm btn-outline-primary">Save</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">Assigned freelancer only</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($isAssignedFreelancer): ?>
            <div class="border rounded p-3 bg-light">
                <h6 class="mb-3">Add New Task</h6>
                <form method="POST" class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Task Title</label>
                        <input type="text" name="task_title" class="form-control" placeholder="e.g., Train Chatbot Model" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Description</label>
                        <input type="text" name="task_description" class="form-control" placeholder="Short note">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Due Date</label>
                        <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="add_task" value="1" class="btn btn-dark w-100">Add Task</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- 3. PAYMENTS SECTION -->
    <div class="card p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">3. Payments &amp; Balance</h4>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="p-3 rounded bg-light border">
                    <div class="small text-muted">Accepted Contract Price</div>
                    <div class="fs-5 fw-bold"><?= e(formatCurrency($project['accepted_price'])) ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded bg-light border">
                    <div class="small text-muted">Total Paid</div>
                    <div class="fs-5 fw-bold text-success"><?= e(formatCurrency($project['total_paid'])) ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded bg-light border">
                    <div class="small text-muted">Outstanding Balance</div>
                    <div class="fs-5 fw-bold text-danger"><?= e(formatCurrency($project['outstanding_balance'])) ?></div>
                </div>
            </div>
        </div>

        <?php if (empty($payments)): ?>
            <p class="text-muted">No payments recorded yet.</p>
        <?php else: ?>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Reference</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $pay): ?>
                            <tr>
                                <td><?= e($pay['payment_date']) ?></td>
                                <td class="fw-semibold"><?= e(formatCurrency($pay['amount'])) ?></td>
                                <td><?= e($pay['payment_method']) ?></td>
                                <td class="small text-muted"><?= e($pay['reference_no'] ?? '—') ?></td>
                                <td><span class="badge bg-success"><?= e($pay['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($isOwningClient): ?>
            <div class="border rounded p-3 bg-light">
                <h6 class="mb-3">Record Payment</h6>
                <form method="POST" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Amount (Rs.)</label>
                        <input type="number" name="payment_amount" class="form-control" min="1" step="0.01" placeholder="20000" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Method</label>
                        <select name="payment_method" class="form-select">
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="Card">Card</option>
                            <option value="Online Wallet">Online Wallet</option>
                            <option value="Cash">Cash</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Reference #</label>
                        <input type="text" name="reference_no" class="form-control" placeholder="TXN-002">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="record_payment" value="1" class="btn btn-success w-100">Record</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- 4. REVIEWS SECTION -->
    <div class="card p-4">
        <h4 class="mb-3">4. Post-Completion Reviews (<?= count($reviews) ?>)</h4>

        <?php if ($project['project_status'] !== 'Completed'): ?>
            <div class="alert alert-secondary mb-0 small">
                Reviews unlock automatically once all tasks are marked <strong>Completed</strong>.
            </div>
        <?php else: ?>
            <?php if (!empty($reviews)): ?>
                <div class="row g-3 mb-3">
                    <?php foreach ($reviews as $rv): ?>
                        <div class="col-md-6">
                            <div class="border rounded p-3 bg-light h-100">
                                <div class="d-flex justify-content-between mb-1">
                                    <strong><?= e($rv['reviewer_name']) ?> (<?= e($rv['reviewer_role']) ?>)</strong>
                                    <span class="badge bg-warning text-dark"><?= (int) $rv['rating'] ?> / 5</span>
                                </div>
                                <div class="small text-muted mb-1">Reviewed: <?= e($rv['reviewee_name']) ?></div>
                                <p class="mb-0 small"><?= e($rv['comment']) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($isOwningClient || $isAssignedFreelancer): ?>
                <?php if ($alreadyReviewed): ?>
                    <div class="alert alert-info mb-0 small">You have already left your review for this project.</div>
                <?php else: ?>
                    <div class="border rounded p-3 bg-light">
                        <h6 class="mb-3">Leave Your Review</h6>
                        <form method="POST" class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Rating (1–5)</label>
                                <select name="rating" class="form-select">
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Good</option>
                                    <option value="3">3 - Average</option>
                                    <option value="2">2 - Below Average</option>
                                    <option value="1">1 - Poor</option>
                                </select>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small fw-semibold">Comment</label>
                                <input type="text" name="comment" class="form-control" placeholder="Share feedback on communication and delivery..." required>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" name="submit_review" value="1" class="btn btn-primary w-100">Submit</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

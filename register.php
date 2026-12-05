<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_register'])) {
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? 'Client';
    $company  = trim($_POST['company_name'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $headline = trim($_POST['headline'] ?? '');
    $rate     = (float) ($_POST['hourly_rate'] ?? 0);

    if ($fullName === '' || $email === '' || strlen($password) < 4) {
        $errors[] = 'Full name, valid email, and password (min 4 characters) are required.';
    }
    if (!in_array($role, ['Client', 'Freelancer'], true)) {
        $errors[] = 'Public registration supports Client or Freelancer accounts.';
    }
    if ($role === 'Client' && $company === '') {
        $errors[] = 'Company / Shop name is required for Clients.';
    }
    if ($role === 'Freelancer' && $headline === '') {
        $errors[] = 'Professional headline is required for Freelancers.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmtUser = $pdo->prepare("
                INSERT INTO dbo.Users (full_name, email, password_hash, role, account_status)
                OUTPUT INSERTED.user_id
                VALUES (?, ?, ?, ?, 'Active')
            ");
            $stmtUser->execute([
                $fullName,
                $email,
                password_hash($password, PASSWORD_BCRYPT),
                $role,
            ]);
            $newUserId = (int) $stmtUser->fetchColumn();

            if ($role === 'Client') {
                $stmtC = $pdo->prepare("INSERT INTO dbo.Clients (user_id, company_name, industry, location) VALUES (?, ?, 'General', ?)");
                $stmtC->execute([$newUserId, $company, $location]);
            } else {
                $stmtF = $pdo->prepare("INSERT INTO dbo.Freelancers (user_id, headline, bio, hourly_rate, experience_years) VALUES (?, ?, '', ?, 1)");
                $stmtF->execute([$newUserId, $headline, max(0, $rate)]);
            }

            $pdo->commit();
            $_SESSION['active_user_id'] = $newUserId;
            header('Location: profile.php');
            exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Could not register account (email may already exist): ' . $ex->getMessage();
        }
    }
}

$pageTitle = 'Register';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-7 col-lg-6">
        <div class="card p-4">
            <h3 class="mb-1">Create Account</h3>
            <p class="text-muted small mb-3">Register as a Client (post AI projects) or Freelancer (offer AI skills &amp; services).</p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Full Name</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Account Role</label>
                        <select name="role" id="regRole" class="form-select" onchange="toggleRoleFields()">
                            <option value="Client">Client / Organization</option>
                            <option value="Freelancer">AI Freelancer</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" minlength="4" required>
                    </div>

                    <div id="clientFields" class="col-12">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Company / Shop Name</label>
                                <input type="text" name="company_name" class="form-control" placeholder="e.g., Sweet Crumb Cake Shop">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Location</label>
                                <input type="text" name="location" class="form-control" placeholder="Colombo">
                            </div>
                        </div>
                    </div>

                    <div id="freelancerFields" class="col-12 d-none">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label fw-semibold">Professional Headline</label>
                                <input type="text" name="headline" class="form-control" placeholder="e.g., NLP & Chatbot Specialist">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Hourly Rate (Rs.)</label>
                                <input type="number" name="hourly_rate" class="form-control" min="0" value="3500">
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" name="do_register" value="1" class="btn btn-primary w-100 mt-4">Register &amp; Continue</button>
            </form>
        </div>
    </div>
</div>

<script>
function toggleRoleFields() {
    const role = document.getElementById('regRole').value;
    document.getElementById('clientFields').classList.toggle('d-none', role !== 'Client');
    document.getElementById('freelancerFields').classList.toggle('d-none', role !== 'Freelancer');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

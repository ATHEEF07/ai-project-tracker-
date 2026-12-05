<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $pdo->prepare("SELECT user_id, full_name, password_hash, account_status FROM dbo.Users WHERE email = ?");
        $stmt->execute([$email]);
        $userRow = $stmt->fetch();

        if (!$userRow) {
            $error = 'No account found with that email.';
        } elseif ($userRow['account_status'] !== 'Active') {
            $error = 'This account is suspended. Contact an Administrator.';
        } elseif (!password_verify($password, $userRow['password_hash'])) {
            $error = 'Incorrect password. (Demo accounts use password: demo123)';
        } else {
            $_SESSION['active_user_id'] = (int) $userRow['user_id'];
            header('Location: index.php');
            exit;
        }
    }
}

$pageTitle = 'Login';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card p-4">
            <h3 class="mb-1">Sign In</h3>
            <p class="text-muted small mb-3">
                Sign in with any registered account, or use the top-right switcher for quick role testing.
                Seeded demo accounts use password <code>demo123</code>.
            </p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold">Email</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="cakeshop@example.com" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label fw-semibold">Password</label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="demo123" required>
                </div>
                <button type="submit" name="do_login" value="1" class="btn btn-primary w-100">Login</button>
            </form>

            <hr>
            <div class="text-center small">
                New client or freelancer? <a href="register.php">Create an account</a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

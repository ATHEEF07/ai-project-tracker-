<?php
/**
 * Shared Navigation Header
 */
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'AI Project Tracker') ?> | AI Project Tracker</title>
    <link href="assets/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand" href="index.php">AI Project Tracker</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">Dashboard</a>
                </li>
                <?php if ($currentUser['role'] === 'Client'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'post_project.php' ? 'active' : '' ?>" href="post_project.php">Post Project</a>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link <?= ($currentPage === 'browse_projects.php' || $currentPage === 'project_details.php') ? 'active' : '' ?>" href="browse_projects.php">Projects</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'browse_freelancers.php' ? 'active' : '' ?>" href="browse_freelancers.php">Freelancers</a>
                </li>
                <?php if (in_array($currentUser['role'], ['Client', 'Freelancer'], true)): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>" href="profile.php">My Profile</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'complaints.php' ? 'active' : '' ?>" href="complaints.php">Complaints</a>
                    </li>
                <?php endif; ?>
                <?php if ($currentUser['role'] === 'Admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'admin.php' ? 'active' : '' ?>" href="admin.php">Admin Panel</a>
                    </li>
                <?php endif; ?>
                <?php if ($currentUser['role'] === 'Manager'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>" href="reports.php">Manager Reports</a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <form method="POST" class="d-flex align-items-center gap-2">
                    <span class="badge bg-info text-dark role-pill"><?= e($currentUser['role']) ?></span>
                    <select name="switch_user_id" class="form-select form-select-sm bg-light" style="max-width: 240px;" onchange="this.form.submit()" aria-label="Switch Active User">
                        <?php foreach ($demoUsers as $u): ?>
                            <?php
                                $label = $u['full_name'] . ' (' . $u['role'];
                                if (!empty($u['company_name'])) {
                                    $label .= ' - ' . $u['company_name'];
                                }
                                $label .= ')';
                            ?>
                            <option value="<?= (int) $u['user_id'] ?>" <?= (int) $u['user_id'] === (int) $currentUser['user_id'] ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <a href="login.php" class="btn btn-outline-light btn-sm">Login / Register</a>
            </div>
        </div>
    </div>
</nav>

<main class="container py-4">

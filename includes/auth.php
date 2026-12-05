<?php
/**
 * Session, Authentication & UI Helpers
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

function getAllDemoUsers(PDO $pdo): array
{
    $sql = "
        SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.role,
            u.account_status,
            c.client_id,
            c.company_name,
            f.freelancer_id,
            f.headline
        FROM dbo.Users u
        LEFT JOIN dbo.Clients c ON u.user_id = c.user_id
        LEFT JOIN dbo.Freelancers f ON u.user_id = f.user_id
        WHERE u.account_status = 'Active'
        ORDER BY
            CASE u.role
                WHEN 'Client' THEN 1
                WHEN 'Freelancer' THEN 2
                WHEN 'Admin' THEN 3
                WHEN 'Manager' THEN 4
                ELSE 5
            END,
            u.user_id ASC
    ";
    return $pdo->query($sql)->fetchAll();
}

function getCurrentUser(PDO $pdo): array
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_user_id'])) {
        $_SESSION['active_user_id'] = (int) $_POST['switch_user_id'];
        $redirect = $_SERVER['REQUEST_URI'] ?? 'index.php';
        header('Location: ' . $redirect);
        exit;
    }

    $activeUserId = isset($_SESSION['active_user_id']) ? (int) $_SESSION['active_user_id'] : 1;

    $stmt = $pdo->prepare("
        SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.role,
            u.account_status,
            c.client_id,
            c.company_name,
            c.industry,
            c.location,
            f.freelancer_id,
            f.headline,
            f.bio,
            f.hourly_rate,
            f.experience_years
        FROM dbo.Users u
        LEFT JOIN dbo.Clients c ON u.user_id = c.user_id
        LEFT JOIN dbo.Freelancers f ON u.user_id = f.user_id
        WHERE u.user_id = ? AND u.account_status = 'Active'
    ");
    $stmt->execute([$activeUserId]);
    $user = $stmt->fetch();

    if (!$user) {
        $users = getAllDemoUsers($pdo);
        if (empty($users)) {
            die('No active users found in dbo.Users. Run database/ai_project_tracker_full.sql first.');
        }
        $user = $users[0];
        $_SESSION['active_user_id'] = (int) $user['user_id'];
    }

    return $user;
}

function formatCurrency(float|string|null $amount): string
{
    return 'Rs. ' . number_format((float) ($amount ?? 0), 2);
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function statusBadgeClass(string $status): string
{
    return match ($status) {
        'Open', 'Pending'               => 'bg-primary',
        'In Progress', 'Active', 'In Review' => 'bg-warning text-dark',
        'Completed', 'Accepted', 'Resolved'  => 'bg-success',
        'Rejected', 'Cancelled', 'Suspended' => 'bg-danger',
        default                         => 'bg-secondary',
    };
}

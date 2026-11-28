
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

/**
 * Redirect users who are not logged in.
 */
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login.php");
        exit;
    }
}

/**
 * Restrict access to specific roles.
 */
function requireRole(array $allowedRoles) {
    requireLogin();

    if (!in_array($_SESSION['role'], $allowedRoles, true)) {
        http_response_code(403);
        exit("Access denied. You are not authorized to access this page.");
    }
}

/**
 * Record system activities.
 */
function logActivity(
    $userId,
    $action,
    $module,
    $recordId = null,
    $description = null
) {
    global $conn;

    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = $conn->prepare("
        INSERT INTO audit_logs
        (user_id, action, module, record_id, description, ip_address)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    if (!$stmt) {
        return;
    }

    $stmt->bind_param(
        "ississ",
        $userId,
        $action,
        $module,
        $recordId,
        $description,
        $ipAddress
    );

    $stmt->execute();
    $stmt->close();
}

/**
 * Check whether an account is active.
 */
function isAccountActive() {
    return isset($_SESSION['account_status'])
        && $_SESSION['account_status'] === 'Active';
}

?>

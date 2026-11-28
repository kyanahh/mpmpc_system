<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --------------------------------------------------
// REDIRECT MESSAGE
// --------------------------------------------------
function toggleUserRedirect($message, $type = 'danger') {
    $_SESSION['user_management_message'] = $message;
    $_SESSION['user_management_message_type'] = $type;

    header('Location: users.php');
    exit;
}

// --------------------------------------------------
// POST ONLY
// --------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: users.php');
    exit;
}

// --------------------------------------------------
// CSRF VALIDATION
// --------------------------------------------------
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['user_management_csrf']) ||
    !hash_equals($_SESSION['user_management_csrf'], $csrfToken)
) {
    toggleUserRedirect('Invalid request. Please try again.');
}

// --------------------------------------------------
// INPUT
// --------------------------------------------------
$userId = (int)($_POST['user_id'] ?? 0);
$newStatus = $_POST['new_status'] ?? '';

if ($userId <= 0) {
    toggleUserRedirect('Invalid user account.');
}

if (!in_array($newStatus, ['Active', 'Inactive'], true)) {
    toggleUserRedirect('Invalid account status.');
}

// --------------------------------------------------
// CURRENT USER ID
// --------------------------------------------------
$currentUserId = (int)(
    $_SESSION['user_id']
    ?? $_SESSION['userid']
    ?? $_SESSION['id']
    ?? 0
);

// Prevent self-deactivation
if ($currentUserId === $userId && $newStatus === 'Inactive') {
    toggleUserRedirect('You cannot deactivate your own account.');
}

// --------------------------------------------------
// VERIFY USER
// --------------------------------------------------
$userCheck = $conn->prepare("
    SELECT user_id, account_status
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

if (!$userCheck) {
    toggleUserRedirect('Unable to verify user account.');
}

$userCheck->bind_param('i', $userId);
$userCheck->execute();

$userResult = $userCheck->get_result();

if ($userResult->num_rows === 0) {
    $userCheck->close();
    toggleUserRedirect('User account not found.');
}

$user = $userResult->fetch_assoc();
$userCheck->close();

// --------------------------------------------------
// PREVENT REDUNDANT STATUS CHANGE
// --------------------------------------------------
if ($user['account_status'] === $newStatus) {
    toggleUserRedirect('Account already has the selected status.', 'success');
}

// --------------------------------------------------
// UPDATE STATUS
// --------------------------------------------------
$update = $conn->prepare("
    UPDATE users
    SET account_status = ?
    WHERE user_id = ?
");

if (!$update) {
    toggleUserRedirect('Unable to prepare account status update.');
}

$update->bind_param('si', $newStatus, $userId);

if ($update->execute()) {

    $update->close();

    $_SESSION['user_management_csrf'] = bin2hex(random_bytes(32));

    $message = $newStatus === 'Active'
        ? 'User account successfully activated.'
        : 'User account successfully deactivated.';

    toggleUserRedirect($message, 'success');

} else {

    $update->close();

    toggleUserRedirect('Failed to update account status.');
}
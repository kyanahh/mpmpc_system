<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function resetPasswordRedirectMessage($message, $type = 'success')
{
    $_SESSION['user_management_message'] = $message;
    $_SESSION['user_management_message_type'] = $type;

    header('Location: users.php');
    exit;
}

// POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: users.php');
    exit;
}

// CSRF VALIDATION
if (
    empty($_POST['csrf_token']) ||
    empty($_SESSION['user_management_csrf']) ||
    !hash_equals(
        $_SESSION['user_management_csrf'],
        $_POST['csrf_token']
    )
) {
    resetPasswordRedirectMessage(
        'Invalid security token. Please try again.',
        'danger'
    );
}

// INPUT VALIDATION
$userId = (int)($_POST['user_id'] ?? 0);
$newPassword = $_POST['new_password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';

if ($userId <= 0) {
    resetPasswordRedirectMessage('Invalid user account.', 'danger');
}

if ($newPassword === '' || $confirmPassword === '') {
    resetPasswordRedirectMessage(
        'Both password fields are required.',
        'danger'
    );
}

if ($newPassword !== $confirmPassword) {
    resetPasswordRedirectMessage(
        'The passwords do not match.',
        'danger'
    );
}

if (strlen($newPassword) < 8) {
    resetPasswordRedirectMessage(
        'Password must be at least 8 characters long.',
        'danger'
    );
}

// VERIFY USER
$stmt = $conn->prepare("
    SELECT user_id, full_name
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

if (!$stmt) {
    resetPasswordRedirectMessage(
        'Database error while verifying user.',
        'danger'
    );
}

$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    resetPasswordRedirectMessage(
        'User account not found.',
        'danger'
    );
}

// HASH PASSWORD
$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

// UPDATE PASSWORD
$stmt = $conn->prepare("
    UPDATE users
    SET password = ?,
        updated_at = NOW()
    WHERE user_id = ?
");

if (!$stmt) {
    resetPasswordRedirectMessage(
        'Database error while preparing password update.',
        'danger'
    );
}

$stmt->bind_param("si", $hashedPassword, $userId);

if ($stmt->execute()) {

    resetPasswordRedirectMessage(
        'Password successfully reset for ' . $user['full_name'] . '.',
        'success'
    );

} else {

    resetPasswordRedirectMessage(
        'Failed to reset the password.',
        'danger'
    );
}

$stmt->close();
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function editUserRedirect($message, $type = 'danger') {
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

// CSRF validation
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['user_management_csrf']) ||
    !hash_equals($_SESSION['user_management_csrf'], $csrfToken)
) {
    editUserRedirect('Invalid request. Please try again.');
}

// Input
$userId = (int)($_POST['user_id'] ?? 0);
$fullName = trim($_POST['full_name'] ?? '');
$employeeId = $_POST['employee_id'] ?? '';
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';
$role = $_POST['role'] ?? '';
$accountStatus = $_POST['account_status'] ?? '';

// Validation
if ($userId <= 0) {
    editUserRedirect('Invalid user account.');
}

if ($fullName === '' || $username === '' || $email === '') {
    editUserRedirect('Full name, username, and email are required.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    editUserRedirect('Please enter a valid email address.');
}

if (strlen($username) < 3) {
    editUserRedirect('Username must be at least 3 characters long.');
}

$allowedRoles = [
    'Administrator',
    'Payroll Staff',
    'Management'
];

if (!in_array($role, $allowedRoles, true)) {
    editUserRedirect('Invalid user role selected.');
}

$allowedStatuses = ['Active', 'Inactive'];

if (!in_array($accountStatus, $allowedStatuses, true)) {
    editUserRedirect('Invalid account status.');
}

if ($password !== '') {
    if (strlen($password) < 8) {
        editUserRedirect('New password must be at least 8 characters long.');
    }

    if ($password !== $confirmPassword) {
        editUserRedirect('Passwords do not match.');
    }
} elseif ($confirmPassword !== '') {
    editUserRedirect('Please enter a new password or leave both password fields blank.');
}

// Prevent deactivating the currently logged-in account.
// Determine the session user ID from common session keys.
$currentUserId = (int)(
    $_SESSION['user_id']
    ?? $_SESSION['userid']
    ?? $_SESSION['id']
    ?? 0
);

if ($currentUserId === $userId && $accountStatus === 'Inactive') {
    editUserRedirect('You cannot deactivate your own account while logged in.');
}

// Check target user exists
$userCheck = $conn->prepare("
    SELECT user_id
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

if (!$userCheck) {
    editUserRedirect('Unable to validate user account.');
}

$userCheck->bind_param('i', $userId);
$userCheck->execute();
$userCheckResult = $userCheck->get_result();

if ($userCheckResult->num_rows === 0) {
    $userCheck->close();
    editUserRedirect('User account not found.');
}

$userCheck->close();

// Employee ID handling
$employeeId = ($employeeId === '') ? null : (int)$employeeId;

if ($employeeId !== null) {

    // Validate employee exists
    $employeeCheck = $conn->prepare("
        SELECT employee_id
        FROM employees
        WHERE employee_id = ?
        LIMIT 1
    ");

    if (!$employeeCheck) {
        editUserRedirect('Unable to validate employee information.');
    }

    $employeeCheck->bind_param('i', $employeeId);
    $employeeCheck->execute();

    $employeeResult = $employeeCheck->get_result();

    if ($employeeResult->num_rows === 0) {
        $employeeCheck->close();
        editUserRedirect('Selected employee does not exist.');
    }

    $employeeCheck->close();

    // Prevent another user from using the same employee link
    $linkedCheck = $conn->prepare("
        SELECT user_id
        FROM users
        WHERE employee_id = ?
          AND user_id <> ?
        LIMIT 1
    ");

    if (!$linkedCheck) {
        editUserRedirect('Unable to check employee account linkage.');
    }

    $linkedCheck->bind_param('ii', $employeeId, $userId);
    $linkedCheck->execute();

    $linkedResult = $linkedCheck->get_result();

    if ($linkedResult->num_rows > 0) {
        $linkedCheck->close();
        editUserRedirect('This employee is already linked to another system account.');
    }

    $linkedCheck->close();
}

// Check duplicate username/email excluding this user
$duplicateCheck = $conn->prepare("
    SELECT user_id
    FROM users
    WHERE (username = ? OR email = ?)
      AND user_id <> ?
    LIMIT 1
");

if (!$duplicateCheck) {
    editUserRedirect('Unable to validate username and email.');
}

$duplicateCheck->bind_param('ssi', $username, $email, $userId);
$duplicateCheck->execute();

$duplicateResult = $duplicateCheck->get_result();

if ($duplicateResult->num_rows > 0) {
    $duplicateCheck->close();
    editUserRedirect('Username or email is already used by another account.');
}

$duplicateCheck->close();

// Update user
if ($password !== '') {

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    $update = $conn->prepare("
        UPDATE users
        SET
            employee_id = ?,
            full_name = ?,
            username = ?,
            email = ?,
            password = ?,
            role = ?,
            account_status = ?
        WHERE user_id = ?
    ");

    if (!$update) {
        editUserRedirect('Unable to prepare user account update.');
    }

    $update->bind_param(
        'issssssi',
        $employeeId,
        $fullName,
        $username,
        $email,
        $hashedPassword,
        $role,
        $accountStatus,
        $userId
    );

} else {

    $update = $conn->prepare("
        UPDATE users
        SET
            employee_id = ?,
            full_name = ?,
            username = ?,
            email = ?,
            role = ?,
            account_status = ?
        WHERE user_id = ?
    ");

    if (!$update) {
        editUserRedirect('Unable to prepare user account update.');
    }

    $update->bind_param(
        'isssssi',
        $employeeId,
        $fullName,
        $username,
        $email,
        $role,
        $accountStatus,
        $userId
    );
}

if ($update->execute()) {

    $update->close();

    $_SESSION['user_management_csrf'] = bin2hex(random_bytes(32));

    editUserRedirect('User account successfully updated.', 'success');

} else {

    $update->close();

    editUserRedirect('Failed to update user account.');
}
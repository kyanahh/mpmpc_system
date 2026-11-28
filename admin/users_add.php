<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --------------------------------------------------
// CSRF PROTECTION
// --------------------------------------------------
if (empty($_SESSION['user_management_csrf'])) {
    $_SESSION['user_management_csrf'] = bin2hex(random_bytes(32));
}

// --------------------------------------------------
// FLASH MESSAGE
// --------------------------------------------------
function addUserRedirect($message, $type = 'danger') {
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
    addUserRedirect('Invalid request. Please try again.');
}

// --------------------------------------------------
// INPUT
// --------------------------------------------------
$fullName = trim($_POST['full_name'] ?? '');
$employeeId = $_POST['employee_id'] ?? '';
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';
$role = $_POST['role'] ?? '';
$accountStatus = $_POST['account_status'] ?? 'Active';

// --------------------------------------------------
// VALIDATION
// --------------------------------------------------
if ($fullName === '' || $username === '' || $email === '') {
    addUserRedirect('Full name, username, and email are required.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    addUserRedirect('Please enter a valid email address.');
}

if (strlen($username) < 3) {
    addUserRedirect('Username must be at least 3 characters long.');
}

if (strlen($password) < 8) {
    addUserRedirect('Password must be at least 8 characters long.');
}

if ($password !== $confirmPassword) {
    addUserRedirect('Passwords do not match.');
}

$allowedRoles = [
    'Administrator',
    'Payroll Staff',
    'Management'
];

if (!in_array($role, $allowedRoles, true)) {
    addUserRedirect('Invalid user role selected.');
}

$allowedStatuses = [
    'Active',
    'Inactive'
];

if (!in_array($accountStatus, $allowedStatuses, true)) {
    addUserRedirect('Invalid account status selected.');
}

// --------------------------------------------------
// EMPLOYEE VALIDATION
// --------------------------------------------------
$employeeId = ($employeeId === '') ? null : (int)$employeeId;

if ($employeeId !== null) {

    $employeeCheck = $conn->prepare("
        SELECT employee_id, first_name, middle_name, last_name, suffix
        FROM employees
        WHERE employee_id = ?
        LIMIT 1
    ");

    if (!$employeeCheck) {
        addUserRedirect('Unable to validate employee information.');
    }

    $employeeCheck->bind_param('i', $employeeId);
    $employeeCheck->execute();

    $employeeResult = $employeeCheck->get_result();

    if ($employeeResult->num_rows === 0) {
        $employeeCheck->close();
        addUserRedirect('Selected employee does not exist.');
    }

    $employee = $employeeResult->fetch_assoc();
    $employeeCheck->close();

    // Prevent one employee from having multiple linked accounts.
    $linkedCheck = $conn->prepare("
        SELECT user_id
        FROM users
        WHERE employee_id = ?
        LIMIT 1
    ");

    if (!$linkedCheck) {
        addUserRedirect('Unable to check employee account linkage.');
    }

    $linkedCheck->bind_param('i', $employeeId);
    $linkedCheck->execute();

    $linkedResult = $linkedCheck->get_result();

    if ($linkedResult->num_rows > 0) {
        $linkedCheck->close();
        addUserRedirect('This employee is already linked to a system account.');
    }

    $linkedCheck->close();
}

// --------------------------------------------------
// DUPLICATE USERNAME / EMAIL
// --------------------------------------------------
$duplicateCheck = $conn->prepare("
    SELECT user_id
    FROM users
    WHERE username = ? OR email = ?
    LIMIT 1
");

if (!$duplicateCheck) {
    addUserRedirect('Unable to validate username and email.');
}

$duplicateCheck->bind_param('ss', $username, $email);
$duplicateCheck->execute();

$duplicateResult = $duplicateCheck->get_result();

if ($duplicateResult->num_rows > 0) {
    $duplicateCheck->close();
    addUserRedirect('Username or email already exists.');
}

$duplicateCheck->close();

// --------------------------------------------------
// PASSWORD HASH
// --------------------------------------------------
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// --------------------------------------------------
// INSERT USER
// --------------------------------------------------
$insert = $conn->prepare("
    INSERT INTO users (
        employee_id,
        full_name,
        username,
        email,
        password,
        role,
        account_status
    )
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

if (!$insert) {
    addUserRedirect('Unable to prepare user account creation.');
}

$insert->bind_param(
    'issssss',
    $employeeId,
    $fullName,
    $username,
    $email,
    $hashedPassword,
    $role,
    $accountStatus
);

if ($insert->execute()) {

    $insert->close();

    // Regenerate CSRF token after successful operation.
    $_SESSION['user_management_csrf'] = bin2hex(random_bytes(32));

    addUserRedirect('User account successfully created.', 'success');

} else {

    $insert->close();

    addUserRedirect('Failed to create user account. Please try again.');
}
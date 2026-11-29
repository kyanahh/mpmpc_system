
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect helper
function settingsSaveRedirect($message, $type = 'success')
{
    $_SESSION['settings_message'] = $message;
    $_SESSION['settings_message_type'] = $type;

    header('Location: settings.php');
    exit;
}

// POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: settings.php');
    exit;
}

// CSRF validation
if (
    empty($_POST['csrf_token']) ||
    empty($_SESSION['settings_csrf']) ||
    !hash_equals($_SESSION['settings_csrf'], $_POST['csrf_token'])
) {
    settingsSaveRedirect('Invalid security token. Please try again.', 'danger');
}

// Allowed settings
$allowedSettings = [
    'cooperative_name',
    'cooperative_email',
    'cooperative_contact',
    'cooperative_address',

    'attendance_start_time',
    'attendance_end_time',
    'attendance_grace_period',
    'attendance_break_start',
    'attendance_break_end',

    'overtime_multiplier',
    'working_days_per_month',
    'payroll_currency',

    'system_timezone',
    'date_format'
];

// Collect submitted values
$submittedSettings = [];

foreach ($allowedSettings as $key) {
    $submittedSettings[$key] = trim($_POST[$key] ?? '');
}

// Basic validation
if ($submittedSettings['cooperative_name'] === '') {
    settingsSaveRedirect('Cooperative name is required.', 'danger');
}

if (
    $submittedSettings['cooperative_email'] !== '' &&
    !filter_var($submittedSettings['cooperative_email'], FILTER_VALIDATE_EMAIL)
) {
    settingsSaveRedirect('Please enter a valid cooperative email address.', 'danger');
}

if (
    !is_numeric($submittedSettings['attendance_grace_period']) ||
    (int)$submittedSettings['attendance_grace_period'] < 0
) {
    settingsSaveRedirect('Grace period must be a valid non-negative number.', 'danger');
}

if (
    !is_numeric($submittedSettings['overtime_multiplier']) ||
    (float)$submittedSettings['overtime_multiplier'] < 0
) {
    settingsSaveRedirect('Overtime multiplier must be a valid non-negative number.', 'danger');
}

if (
    !is_numeric($submittedSettings['working_days_per_month']) ||
    (int)$submittedSettings['working_days_per_month'] < 1
) {
    settingsSaveRedirect('Working days per month must be at least 1.', 'danger');
}

// Time validation
$timeFields = [
    'attendance_start_time',
    'attendance_end_time',
    'attendance_break_start',
    'attendance_break_end'
];

foreach ($timeFields as $field) {
    if (
        !preg_match('/^\d{2}:\d{2}$/', $submittedSettings[$field]) ||
        !strtotime($submittedSettings[$field])
    ) {
        settingsSaveRedirect('Please provide valid attendance times.', 'danger');
    }
}

// Validate date format
$allowedDateFormats = [
    'F d, Y',
    'Y-m-d',
    'd/m/Y'
];

if (!in_array($submittedSettings['date_format'], $allowedDateFormats, true)) {
    settingsSaveRedirect('Invalid date format selected.', 'danger');
}

// Validate timezone
$allowedTimezones = [
    'Asia/Manila',
    'Asia/Singapore',
    'UTC'
];

if (!in_array($submittedSettings['system_timezone'], $allowedTimezones, true)) {
    settingsSaveRedirect('Invalid timezone selected.', 'danger');
}

// Validate currency
if ($submittedSettings['payroll_currency'] !== 'PHP') {
    settingsSaveRedirect('Invalid currency selected.', 'danger');
}

// Save settings
$stmt = $conn->prepare("
    UPDATE system_settings
    SET setting_value = ?
    WHERE setting_key = ?
");

if (!$stmt) {
    settingsSaveRedirect('Unable to prepare settings update.', 'danger');
}

foreach ($submittedSettings as $key => $value) {
    $stmt->bind_param("ss", $value, $key);

    if (!$stmt->execute()) {
        $stmt->close();
        settingsSaveRedirect('An error occurred while saving system settings.', 'danger');
    }
}

$stmt->close();

// Apply timezone to current PHP request
date_default_timezone_set($submittedSettings['system_timezone']);

// Success
settingsSaveRedirect('System settings successfully saved.', 'success');

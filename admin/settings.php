
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

$pageTitle = "System Settings";
$basePath = "../";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CSRF token
if (empty($_SESSION['settings_csrf'])) {
    $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
}

// Fetch settings
$settings = [];

$result = $conn->query("SELECT setting_key, setting_value FROM system_settings");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
}

function settingValue($settings, $key, $default = '')
{
    return htmlspecialchars($settings[$key] ?? $default, ENT_QUOTES, 'UTF-8');
}

include '../includes/header.php';
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

    <?php
        $settingsMessage = $_SESSION['settings_message'] ?? '';
        $settingsMessageType = $_SESSION['settings_message_type'] ?? 'success';

        unset($_SESSION['settings_message'], $_SESSION['settings_message_type']);
        ?>

        <?php if ($settingsMessage): ?>
            <div class="alert alert-<?= htmlspecialchars($settingsMessageType) ?> alert-dismissible fade show" role="alert">
                <?= htmlspecialchars($settingsMessage) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

    <!-- PAGE HEADER -->

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-1">System Settings</h2>
            <p class="text-muted mb-0">
                Manage cooperative information and system configurations.
            </p>
        </div>
    </div>

    <form action="settings_save.php" method="POST">

        <input type="hidden" name="csrf_token"
               value="<?= settingValue($_SESSION, 'settings_csrf') ?>">

        <!-- Cooperative Information -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">
                    <i class="bi bi-building me-2"></i>
                    Cooperative Information
                </h5>
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">Cooperative Name</label>
                        <input type="text"
                               name="cooperative_name"
                               class="form-control"
                               value="<?= settingValue($settings, 'cooperative_name') ?>"
                               required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Cooperative Email</label>
                        <input type="email"
                               name="cooperative_email"
                               class="form-control"
                               value="<?= settingValue($settings, 'cooperative_email') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Contact Number</label>
                        <input type="text"
                               name="cooperative_contact"
                               class="form-control"
                               value="<?= settingValue($settings, 'cooperative_contact') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Address</label>
                        <input type="text"
                               name="cooperative_address"
                               class="form-control"
                               value="<?= settingValue($settings, 'cooperative_address') ?>">
                    </div>

                </div>
            </div>
        </div>

        <!-- Attendance Settings -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">
                    <i class="bi bi-clock me-2"></i>
                    Attendance Settings
                </h5>
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-4">
                        <label class="form-label">Work Start Time</label>
                        <input type="time"
                               name="attendance_start_time"
                               class="form-control"
                               value="<?= settingValue($settings, 'attendance_start_time', '08:00') ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Work End Time</label>
                        <input type="time"
                               name="attendance_end_time"
                               class="form-control"
                               value="<?= settingValue($settings, 'attendance_end_time', '17:00') ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Grace Period (Minutes)</label>
                        <input type="number"
                               min="0"
                               name="attendance_grace_period"
                               class="form-control"
                               value="<?= settingValue($settings, 'attendance_grace_period', '15') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Break Start</label>
                        <input type="time"
                               name="attendance_break_start"
                               class="form-control"
                               value="<?= settingValue($settings, 'attendance_break_start', '12:00') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Break End</label>
                        <input type="time"
                               name="attendance_break_end"
                               class="form-control"
                               value="<?= settingValue($settings, 'attendance_break_end', '13:00') ?>">
                    </div>

                </div>
            </div>
        </div>

        <!-- Payroll Settings -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">
                    <i class="bi bi-cash-stack me-2"></i>
                    Payroll Settings
                </h5>
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-4">
                        <label class="form-label">Overtime Multiplier</label>
                        <input type="number"
                               step="0.01"
                               min="0"
                               name="overtime_multiplier"
                               class="form-control"
                               value="<?= settingValue($settings, 'overtime_multiplier', '1.25') ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Working Days per Month</label>
                        <input type="number"
                               min="1"
                               name="working_days_per_month"
                               class="form-control"
                               value="<?= settingValue($settings, 'working_days_per_month', '26') ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Currency</label>
                        <select name="payroll_currency" class="form-select">
                            <option value="PHP" <?= ($settings['payroll_currency'] ?? 'PHP') === 'PHP' ? 'selected' : '' ?>>
                                PHP - Philippine Peso
                            </option>
                        </select>
                    </div>

                </div>
            </div>
        </div>

        <!-- System Preferences -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">
                    <i class="bi bi-gear me-2"></i>
                    System Preferences
                </h5>
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">Timezone</label>
                        <select name="system_timezone" class="form-select">
                            <option value="Asia/Manila"
                                <?= ($settings['system_timezone'] ?? 'Asia/Manila') === 'Asia/Manila' ? 'selected' : '' ?>>
                                Asia/Manila
                            </option>
                            <option value="Asia/Singapore"
                                <?= ($settings['system_timezone'] ?? '') === 'Asia/Singapore' ? 'selected' : '' ?>>
                                Asia/Singapore
                            </option>
                            <option value="UTC"
                                <?= ($settings['system_timezone'] ?? '') === 'UTC' ? 'selected' : '' ?>>
                                UTC
                            </option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Date Format</label>
                        <select name="date_format" class="form-select">
                            <option value="F d, Y" <?= ($settings['date_format'] ?? '') === 'F d, Y' ? 'selected' : '' ?>>
                                November 29, 2026
                            </option>
                            <option value="Y-m-d" <?= ($settings['date_format'] ?? '') === 'Y-m-d' ? 'selected' : '' ?>>
                                2026-11-29
                            </option>
                            <option value="d/m/Y" <?= ($settings['date_format'] ?? '') === 'd/m/Y' ? 'selected' : '' ?>>
                                29/11/2026
                            </option>
                        </select>
                    </div>

                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end mb-4">
            <button type="submit" class="btn btn-primary px-4">
                <i class="bi bi-save me-2"></i>
                Save Settings
            </button>
        </div>

    </form>

</div>


</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

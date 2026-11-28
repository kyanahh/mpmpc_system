
<?php
require_once '../includes/auth.php';
requireRole(['Administrator']);

$pageTitle = 'Statutory Contribution Settings';
$currentPage = 'statutory_settings';
$basePath = '../';

$success = '';
$error = '';

$agencies = [
    'SSS' => 'Social Security System (SSS)',
    'PHILHEALTH' => 'PhilHealth',
    'PAGIBIG' => 'Pag-IBIG / HDMF',
    'BIR' => 'Bureau of Internal Revenue (BIR)'
];

if (isset($_SESSION['statutory_success'])) {
    $success = $_SESSION['statutory_success'];
    unset($_SESSION['statutory_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $error = 'Invalid security token. Please refresh the page.';
    } else {

        $agency = $_POST['agency'] ?? '';
        $settingName = trim($_POST['setting_name'] ?? '');
        $settingValue = $_POST['setting_value'] ?? '';
        $description = trim($_POST['setting_description'] ?? '');
        $effectiveDate = $_POST['effective_date'] ?? '';
        $endDate = $_POST['end_date'] ?? '';
        $status = $_POST['status'] ?? 'Active';

        if (!array_key_exists($agency, $agencies)) {
            $error = 'Invalid agency selected.';
        } elseif ($settingName === '') {
            $error = 'Setting name is required.';
        } elseif ($effectiveDate === '') {
            $error = 'Effective date is required.';
        } elseif (!in_array($status, ['Active', 'Inactive'], true)) {
            $error = 'Invalid status.';
        } elseif ($settingValue !== '' && !is_numeric($settingValue)) {
            $error = 'Setting value must be numeric.';
        } else {

            $settingValue = ($settingValue === '')
                ? null
                : (float)$settingValue;

            $endDate = ($endDate === '')
                ? null
                : $endDate;

            $stmt = $conn->prepare("
                INSERT INTO statutory_settings
                (
                    agency,
                    setting_name,
                    setting_value,
                    setting_description,
                    effective_date,
                    end_date,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            if ($stmt) {

                $stmt->bind_param(
                    "ssdssss",
                    $agency,
                    $settingName,
                    $settingValue,
                    $description,
                    $effectiveDate,
                    $endDate,
                    $status
                );

                if ($stmt->execute()) {

                    if (function_exists('logActivity')) {
                        logActivity(
                            'CREATE',
                            'Statutory Settings',
                            $stmt->insert_id,
                            'Created statutory setting: ' . $settingName
                        );
                    }

                    $_SESSION['statutory_success'] =
                        'Statutory setting added successfully.';

                    header('Location: statutory_settings.php');
                    exit;

                } else {
                    $error = 'Database error: ' . $stmt->error;
                }

                $stmt->close();

            } else {
                $error = 'Unable to prepare database query.';
            }
        }
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$settings = [];

$result = $conn->query("
    SELECT *
    FROM statutory_settings
    ORDER BY effective_date DESC, setting_id DESC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $settings[] = $row;
    }
}

$agencyCounts = [
    'SSS' => 0,
    'PHILHEALTH' => 0,
    'PAGIBIG' => 0,
    'BIR' => 0
];

foreach ($settings as $setting) {
    if (isset($agencyCounts[$setting['agency']])) {
        $agencyCounts[$setting['agency']]++;
    }
}

include '../includes/header.php';
?>

    <?php include '../includes/sidebar.php'; ?>

    <div class="main-content">

        <?php include '../includes/navbar.php'; ?>

        <div class="container-fluid p-3 p-lg-4">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

                <div>
                    <h3 class="fw-bold mb-1">
                        Statutory Contribution Settings
                    </h3>

                    <p class="text-muted mb-0">
                        Manage government contribution and tax configurations.
                    </p>
                </div>

                <button
                    class="btn btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#addSettingModal"
                >
                    <i class="bi bi-plus-circle me-1"></i>
                    Add Setting
                </button>

            </div>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?= htmlspecialchars($success) ?>
                    <button class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?= htmlspecialchars($error) ?>
                    <button class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- SUMMARY CARDS -->

            <div class="row g-3 mb-4">

                <?php foreach ($agencies as $code => $name): ?>

                    <div class="col-12 col-md-6 col-xl-3">

                        <div class="card border-0 shadow-sm h-100">

                            <div class="card-body">

                                <div class="text-muted small mb-2">
                                    <?= htmlspecialchars($name) ?>
                                </div>

                                <h3 class="fw-bold mb-0">
                                    <?= $agencyCounts[$code] ?>
                                </h3>

                                <small class="text-muted">
                                    Configuration record(s)
                                </small>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- CONFIGURATION TABLE -->

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-white py-3">

                    <h5 class="fw-semibold mb-0">
                        Configuration Records
                    </h5>

                </div>

                <div class="card-body">

                    <div class="table-responsive">

                        <table class="table table-hover align-middle">

                            <thead class="table-light">

                                <tr>
                                    <th>Agency</th>
                                    <th>Setting Name</th>
                                    <th>Value</th>
                                    <th>Effective Date</th>
                                    <th>End Date</th>
                                    <th>Status</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (empty($settings)): ?>

                                    <tr>
                                        <td colspan="6" class="text-center py-5">

                                            <i class="bi bi-database fs-1 text-muted"></i>

                                            <p class="text-muted mt-2 mb-0">
                                                No statutory settings have been configured.
                                            </p>

                                        </td>
                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($settings as $setting): ?>

                                        <tr>

                                            <td>
                                                <span class="fw-semibold">
                                                    <?= htmlspecialchars($setting['agency']) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($setting['setting_name']) ?>
                                            </td>

                                            <td>
                                                <?= $setting['setting_value'] !== null
                                                    ? htmlspecialchars(number_format((float)$setting['setting_value'], 4))
                                                    : '—' ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($setting['effective_date']) ?>
                                            </td>

                                            <td>
                                                <?= $setting['end_date']
                                                    ? htmlspecialchars($setting['end_date'])
                                                    : '—' ?>
                                            </td>

                                            <td>

                                                <?php if ($setting['status'] === 'Active'): ?>

                                                    <span class="badge bg-success">
                                                        Active
                                                    </span>

                                                <?php else: ?>

                                                    <span class="badge bg-secondary">
                                                        Inactive
                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

            <div class="alert alert-warning mt-4">

                <i class="bi bi-info-circle me-2"></i>

                <strong>Important:</strong>
                These configuration records are not yet used to calculate payroll.
                Actual SSS, PhilHealth, Pag-IBIG and BIR computations will be
                implemented in the succeeding payroll development steps.

            </div>

        </div>

    </div>

</div>


<!-- ADD SETTING MODAL -->

<div class="modal fade" id="addSettingModal" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title fw-bold">
                        Add Statutory Setting
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>

                </div>

                <div class="modal-body">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                    >

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Government Agency
                            </label>

                            <select
                                name="agency"
                                class="form-select"
                                required
                            >

                                <option value="">Select Agency</option>

                                <?php foreach ($agencies as $code => $name): ?>

                                    <option value="<?= htmlspecialchars($code) ?>">
                                        <?= htmlspecialchars($name) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Setting Name
                            </label>

                            <input
                                type="text"
                                name="setting_name"
                                class="form-control"
                                placeholder="e.g. Contribution Rate"
                                required
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Setting Value
                            </label>

                            <input
                                type="number"
                                step="0.0001"
                                name="setting_value"
                                class="form-control"
                                placeholder="Optional numeric value"
                            >

                            <small class="text-muted">
                                Leave blank if this setting does not have a single numeric value.
                            </small>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Effective Date
                            </label>

                            <input
                                type="date"
                                name="effective_date"
                                class="form-control"
                                required
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                End Date
                            </label>

                            <input
                                type="date"
                                name="end_date"
                                class="form-control"
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Status
                            </label>

                            <select
                                name="status"
                                class="form-select"
                                required
                            >

                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>

                            </select>

                        </div>

                        <div class="col-12">

                            <label class="form-label fw-semibold">
                                Description
                            </label>

                            <textarea
                                name="setting_description"
                                class="form-control"
                                rows="3"
                                placeholder="Additional details about this setting..."
                            ></textarea>

                        </div>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        <i class="bi bi-save me-1"></i>
                        Save Setting
                    </button>

                </div>

            </form>

        </div>


</div>

<?php include '../includes/footer.php'; ?>

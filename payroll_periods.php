
<?php
require_once 'includes/auth.php';
requireRole(['Administrator', 'Payroll Staff']);

$pageTitle = 'Payroll Period Management';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$message = '';
$messageType = 'success';
$currentPage = 'payroll_periods';


/* =========================================================
   HANDLE POST REQUESTS
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {

        $message = 'Invalid request. Please refresh the page.';
        $messageType = 'danger';

    } else {

        $action = $_POST['action'] ?? '';

        /* -----------------------------------------------
           SAVE PAYROLL PERIOD
        ------------------------------------------------ */

        if ($action === 'save_period') {

            $periodId = (int)($_POST['payroll_period_id'] ?? 0);
            $periodName = trim($_POST['period_name'] ?? '');
            $startDate = $_POST['start_date'] ?? '';
            $endDate = $_POST['end_date'] ?? '';
            $paymentDate = $_POST['payment_date'] ?? '';
            $status = $_POST['payroll_status'] ?? 'Draft';

            $allowedStatuses = [
                'Draft',
                'Processing',
                'Completed',
                'Released'
            ];

            if (
                empty($periodName) ||
                empty($startDate) ||
                empty($endDate) ||
                empty($paymentDate)
            ) {

                $message = 'Please complete all required fields.';
                $messageType = 'danger';

            } elseif ($startDate > $endDate) {

                $message = 'The start date cannot be later than the end date.';
                $messageType = 'danger';

            } elseif (!in_array($status, $allowedStatuses, true)) {

                $message = 'Invalid payroll status.';
                $messageType = 'danger';

            } elseif ($paymentDate < $endDate) {

                $message = 'The payment date must be on or after the payroll period end date.';
                $messageType = 'danger';

            } else {

                /* Check for overlapping periods */

                $overlapQuery = "
                    SELECT payroll_period_id
                    FROM payroll_periods
                    WHERE start_date <= ?
                      AND end_date >= ?
                      AND payroll_period_id != ?
                    LIMIT 1
                ";

                $overlapStmt = $conn->prepare($overlapQuery);
                $overlapStmt->bind_param(
                    "ssi",
                    $endDate,
                    $startDate,
                    $periodId
                );

                $overlapStmt->execute();
                $overlapResult = $overlapStmt->get_result();

                if ($overlapResult->num_rows > 0) {

                    $message = 'This payroll period overlaps with an existing payroll period.';
                    $messageType = 'danger';

                } else {

                    if ($periodId > 0) {

                        /* Check if period exists */

                        $checkStmt = $conn->prepare("
                            SELECT payroll_status
                            FROM payroll_periods
                            WHERE payroll_period_id = ?
                        ");

                        $checkStmt->bind_param("i", $periodId);
                        $checkStmt->execute();

                        $existingPeriod = $checkStmt->get_result()->fetch_assoc();

                        if (!$existingPeriod) {

                            $message = 'Payroll period not found.';
                            $messageType = 'danger';

                        } elseif ($existingPeriod['payroll_status'] === 'Released') {

                            $message = 'Released payroll periods cannot be modified.';
                            $messageType = 'danger';

                        } else {

                            $updateStmt = $conn->prepare("
                                UPDATE payroll_periods
                                SET period_name = ?,
                                    start_date = ?,
                                    end_date = ?,
                                    payment_date = ?,
                                    payroll_status = ?
                                WHERE payroll_period_id = ?
                            ");

                            $updateStmt->bind_param(
                                "sssssi",
                                $periodName,
                                $startDate,
                                $endDate,
                                $paymentDate,
                                $status,
                                $periodId
                            );

                            if ($updateStmt->execute()) {

                                logActivity(
                                    $_SESSION['user_id'],
                                    'Update',
                                    'Payroll Period',
                                    $periodId,
                                    'Updated payroll period: ' . $periodName
                                );

                                $message = 'Payroll period updated successfully.';

                            } else {

                                $message = 'Failed to update payroll period.';
                                $messageType = 'danger';

                            }
                        }

                    } else {

                        /* Create new payroll period */

                        $createdBy = $_SESSION['user_id'];

                        $insertStmt = $conn->prepare("
                            INSERT INTO payroll_periods (
                                period_name,
                                start_date,
                                end_date,
                                payment_date,
                                payroll_status,
                                created_by
                            )
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");

                        $insertStmt->bind_param(
                            "sssssi",
                            $periodName,
                            $startDate,
                            $endDate,
                            $paymentDate,
                            $status,
                            $createdBy
                        );

                        if ($insertStmt->execute()) {

                            $newPeriodId = $conn->insert_id;

                            logActivity(
                                $_SESSION['user_id'],
                                'Create',
                                'Payroll Period',
                                $newPeriodId,
                                'Created payroll period: ' . $periodName
                            );

                            $message = 'Payroll period created successfully.';

                        } else {

                            $message = 'Failed to create payroll period.';
                            $messageType = 'danger';

                        }
                    }
                }
            }
        }

        /* -----------------------------------------------
           DELETE PAYROLL PERIOD
        ------------------------------------------------ */

        if ($action === 'delete_period') {

            $periodId = (int)($_POST['payroll_period_id'] ?? 0);

            $checkStmt = $conn->prepare("
                SELECT payroll_status
                FROM payroll_periods
                WHERE payroll_period_id = ?
            ");

            $checkStmt->bind_param("i", $periodId);
            $checkStmt->execute();

            $period = $checkStmt->get_result()->fetch_assoc();

            if (!$period) {

                $message = 'Payroll period not found.';
                $messageType = 'danger';

            } elseif ($period['payroll_status'] === 'Released') {

                $message = 'Released payroll periods cannot be deleted.';
                $messageType = 'danger';

            } else {

                /* Prevent deletion if payroll records exist */

                $recordStmt = $conn->prepare("
                    SELECT COUNT(*) AS total
                    FROM payroll_records
                    WHERE payroll_period_id = ?
                ");

                $recordStmt->bind_param("i", $periodId);
                $recordStmt->execute();

                $recordCount = $recordStmt->get_result()->fetch_assoc();

                if ((int)$recordCount['total'] > 0) {

                    $message = 'This payroll period cannot be deleted because payroll records already exist.';
                    $messageType = 'danger';

                } else {

                    $deleteStmt = $conn->prepare("
                        DELETE FROM payroll_periods
                        WHERE payroll_period_id = ?
                    ");

                    $deleteStmt->bind_param("i", $periodId);

                    if ($deleteStmt->execute()) {

                        logActivity(
                            $_SESSION['user_id'],
                            'Delete',
                            'Payroll Period',
                            $periodId,
                            'Deleted payroll period ID: ' . $periodId
                        );

                        $message = 'Payroll period deleted successfully.';

                    } else {

                        $message = 'Failed to delete payroll period.';
                        $messageType = 'danger';

                    }
                }
            }
        }
    }
}

/* =========================================================
   SEARCH AND FILTER
========================================================= */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "
    SELECT
        pp.*,
        u.full_name AS creator_name,
        (
            SELECT COUNT(*)
            FROM payroll_records pr
            WHERE pr.payroll_period_id = pp.payroll_period_id
        ) AS employee_count
    FROM payroll_periods pp
    LEFT JOIN users u ON pp.created_by = u.user_id
    WHERE 1=1
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND pp.period_name LIKE ?";
    $params[] = "%{$search}%";
    $types .= 's';
}

if ($statusFilter !== '' && in_array(
    $statusFilter,
    ['Draft', 'Processing', 'Completed', 'Released'],
    true
)) {
    $sql .= " AND pp.payroll_status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$sql .= " ORDER BY pp.start_date DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$periods = $stmt->get_result();

/* =========================================================
   SUMMARY COUNTS
========================================================= */

$summaryQuery = "
    SELECT
        COUNT(*) AS total,
        SUM(payroll_status = 'Draft') AS draft_count,
        SUM(payroll_status = 'Processing') AS processing_count,
        SUM(payroll_status = 'Completed') AS completed_count,
        SUM(payroll_status = 'Released') AS released_count
    FROM payroll_periods
";

$summaryResult = $conn->query($summaryQuery);
$summary = $summaryResult->fetch_assoc();

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<div class="main-content">

<?php include 'includes/navbar.php'; ?>

<div class="container-fluid py-4">

    <!-- PAGE HEADER -->

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

        <div>
            <h3 class="fw-bold mb-1">Payroll Period Management</h3>
            <p class="text-muted mb-0">
                Manage payroll cutoff periods and payment schedules.
            </p>
        </div>

        <button
            class="btn btn-primary mt-3 mt-md-0"
            data-bs-toggle="modal"
            data-bs-target="#periodModal"
            onclick="resetPeriodForm()">

            <i class="bi bi-plus-circle me-1"></i>
            Create Payroll Period

        </button>

    </div>

    <!-- MESSAGE -->

    <?php if (!empty($message)): ?>

        <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show">

            <?= htmlspecialchars($message) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- SUMMARY CARDS -->

    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Periods</div>
                    <h3 class="fw-bold mb-0">
                        <?= (int)($summary['total'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Draft</div>
                    <h3 class="fw-bold mb-0">
                        <?= (int)($summary['draft_count'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Processing</div>
                    <h3 class="fw-bold mb-0">
                        <?= (int)($summary['processing_count'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Completed / Released</div>
                    <h3 class="fw-bold mb-0">
                        <?= (int)(
                            ($summary['completed_count'] ?? 0) +
                            ($summary['released_count'] ?? 0)
                        ) ?>
                    </h3>
                </div>
            </div>
        </div>

    </div>

    <!-- SEARCH AND FILTER -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <form method="GET" class="row g-3">

                <div class="col-md-6">

                    <label class="form-label">Search Period</label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search payroll period..."
                        value="<?= htmlspecialchars($search) ?>">

                </div>

                <div class="col-md-4">

                    <label class="form-label">Status</label>

                    <select name="status" class="form-select">

                        <option value="">All Statuses</option>

                        <?php foreach (
                            ['Draft', 'Processing', 'Completed', 'Released']
                            as $filterStatus
                        ): ?>

                            <option
                                value="<?= $filterStatus ?>"
                                <?= $statusFilter === $filterStatus ? 'selected' : '' ?>>

                                <?= $filterStatus ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-2 d-flex align-items-end">

                    <button class="btn btn-primary w-100">
                        <i class="bi bi-search me-1"></i>
                        Filter
                    </button>

                </div>

            </form>

        </div>

    </div>

    <!-- PAYROLL PERIOD TABLE -->

    <div class="card border-0 shadow-sm">

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">

                        <tr>
                            <th>Payroll Period</th>
                            <th>Coverage</th>
                            <th>Payment Date</th>
                            <th>Employees</th>
                            <th>Status</th>
                            <th>Created By</th>
                            <th class="text-center">Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($periods->num_rows > 0): ?>

                        <?php while ($row = $periods->fetch_assoc()): ?>

                            <?php

                            $badgeClass = match ($row['payroll_status']) {
                                'Draft' => 'secondary',
                                'Processing' => 'warning',
                                'Completed' => 'success',
                                'Released' => 'primary',
                                default => 'secondary'
                            };

                            ?>

                            <tr>

                                <td>
                                    <div class="fw-semibold">
                                        <?= htmlspecialchars($row['period_name']) ?>
                                    </div>
                                    <small class="text-muted">
                                        ID: <?= (int)$row['payroll_period_id'] ?>
                                    </small>
                                </td>

                                <td>
                                    <?= date('M d, Y', strtotime($row['start_date'])) ?>
                                    <br>
                                    <span class="text-muted">to</span>
                                    <br>
                                    <?= date('M d, Y', strtotime($row['end_date'])) ?>
                                </td>

                                <td>
                                    <?= date('M d, Y', strtotime($row['payment_date'])) ?>
                                </td>

                                <td>
                                    <span class="badge bg-light text-dark">
                                        <?= (int)$row['employee_count'] ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="badge bg-<?= $badgeClass ?>">
                                        <?= htmlspecialchars($row['payroll_status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['creator_name'] ?? 'System') ?>
                                </td>

                                <td class="text-center">

                                    <div class="btn-group">

                                        <?php if ($row['payroll_status'] !== 'Released'): ?>

                                            <button
                                                class="btn btn-sm btn-outline-primary"
                                                onclick='editPeriod(<?= json_encode([
                                                    'payroll_period_id' => $row['payroll_period_id'],
                                                    'period_name' => $row['period_name'],
                                                    'start_date' => $row['start_date'],
                                                    'end_date' => $row['end_date'],
                                                    'payment_date' => $row['payment_date'],
                                                    'payroll_status' => $row['payroll_status']
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>'
                                                data-bs-toggle="modal"
                                                data-bs-target="#periodModal">

                                                <i class="bi bi-pencil"></i>

                                            </button>

                                            <?php if ((int)$row['employee_count'] === 0): ?>

                                                <button
                                                    class="btn btn-sm btn-outline-danger"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#deleteModal"
                                                    onclick="setDeletePeriod(<?= (int)$row['payroll_period_id'] ?>)">

                                                    <i class="bi bi-trash"></i>

                                                </button>

                                            <?php endif; ?>

                                        <?php else: ?>

                                            <button
                                                class="btn btn-sm btn-outline-secondary"
                                                disabled
                                                title="Released periods are locked">

                                                <i class="bi bi-lock"></i>

                                            </button>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="text-center py-5">

                                <i class="bi bi-calendar-x fs-1 text-muted"></i>

                                <p class="text-muted mt-2 mb-0">
                                    No payroll periods found.
                                </p>

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<!-- =========================================================
     CREATE / EDIT MODAL
========================================================= -->

<div class="modal fade" id="periodModal" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($csrfToken) ?>">

                <input type="hidden" name="action" value="save_period">

                <input type="hidden"
                       name="payroll_period_id"
                       id="payroll_period_id">

                <div class="modal-header">

                    <h5 class="modal-title" id="periodModalTitle">
                        Create Payroll Period
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <div class="row g-3">

                        <div class="col-md-12">

                            <label class="form-label">
                                Payroll Period Name
                            </label>

                            <input
                                type="text"
                                name="period_name"
                                id="period_name"
                                class="form-control"
                                placeholder="Example: November 1–15, 2026"
                                required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Start Date
                            </label>

                            <input
                                type="date"
                                name="start_date"
                                id="start_date"
                                class="form-control"
                                required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                End Date
                            </label>

                            <input
                                type="date"
                                name="end_date"
                                id="end_date"
                                class="form-control"
                                required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Payment Date
                            </label>

                            <input
                                type="date"
                                name="payment_date"
                                id="payment_date"
                                class="form-control"
                                required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Payroll Status
                            </label>

                            <select
                                name="payroll_status"
                                id="payroll_status"
                                class="form-select"
                                required>

                                <option value="Draft">Draft</option>
                                <option value="Processing">Processing</option>
                                <option value="Completed">Completed</option>
                                <option value="Released">Released</option>

                            </select>

                        </div>

                    </div>

                    <div class="alert alert-info mt-3 mb-0">

                        <i class="bi bi-info-circle me-1"></i>

                        Payroll periods with existing payroll records cannot be
                        deleted. Released periods are locked.

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                        Cancel

                    </button>

                    <button type="submit" class="btn btn-primary">

                        <i class="bi bi-save me-1"></i>
                        Save Payroll Period

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- =========================================================
     DELETE MODAL
========================================================= -->

<div class="modal fade" id="deleteModal" tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($csrfToken) ?>">

                <input type="hidden" name="action" value="delete_period">

                <input type="hidden"
                       name="payroll_period_id"
                       id="delete_period_id">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Delete Payroll Period
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    Are you sure you want to delete this payroll period?

                    <p class="text-danger small mt-2 mb-0">
                        This action cannot be undone.
                    </p>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                        Cancel

                    </button>

                    <button type="submit" class="btn btn-danger">

                        <i class="bi bi-trash me-1"></i>
                        Delete

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script>

/* =========================================================
   RESET FORM
========================================================= */

function resetPeriodForm() {

    document.getElementById('periodModalTitle').textContent =
        'Create Payroll Period';

    document.getElementById('payroll_period_id').value = '';
    document.getElementById('period_name').value = '';
    document.getElementById('start_date').value = '';
    document.getElementById('end_date').value = '';
    document.getElementById('payment_date').value = '';
    document.getElementById('payroll_status').value = 'Draft';

}

/* =========================================================
   EDIT PERIOD
========================================================= */

function editPeriod(period) {

    document.getElementById('periodModalTitle').textContent =
        'Edit Payroll Period';

    document.getElementById('payroll_period_id').value =
        period.payroll_period_id;

    document.getElementById('period_name').value =
        period.period_name;

    document.getElementById('start_date').value =
        period.start_date;

    document.getElementById('end_date').value =
        period.end_date;

    document.getElementById('payment_date').value =
        period.payment_date;

    document.getElementById('payroll_status').value =
        period.payroll_status;

}

/* =========================================================
   DELETE PERIOD
========================================================= */

function setDeletePeriod(id) {

    document.getElementById('delete_period_id').value = id;

}

</script>

</div><!-- End main-content -->

<?php include 'includes/footer.php'; ?>

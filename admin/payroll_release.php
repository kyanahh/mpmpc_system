<?php
/*
========================================================
MPMPC MANAGEMENT SYSTEM
PAYROLL RELEASE MODULE
========================================================
*/

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$currentPage = 'payroll_release';

$pageTitle = 'Payroll Release';
$basePath = '../';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentUserId = (int)($_SESSION['user_id'] ?? 0);

if ($currentUserId <= 0) {
    die('Your session is invalid. Please log in again.');
}

/*
========================================================
CSRF TOKEN
========================================================
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/*
========================================================
HELPER FUNCTIONS
========================================================
*/

function release_money($amount)
{
    return '₱' . number_format((float)$amount, 2);
}

function release_escape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
========================================================
NOTIFICATIONS
========================================================
*/

$successMessage = '';
$errorMessage = '';

if (isset($_SESSION['payroll_release_success'])) {
    $successMessage = $_SESSION['payroll_release_success'];
    unset($_SESSION['payroll_release_success']);
}

if (isset($_SESSION['payroll_release_error'])) {
    $errorMessage = $_SESSION['payroll_release_error'];
    unset($_SESSION['payroll_release_error']);
}

/*
========================================================
RELEASE PAYROLL PROCESS
========================================================
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['release_payroll'])) {

    try {

        /*
        Validate CSRF
        */

        if (!hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new Exception('Invalid request token.');
        }

        $periodId = (int)($_POST['period_id'] ?? 0);

        $releaseMethod = trim(
            $_POST['release_method'] ?? ''
        );

        $releaseRemarks = trim(
            $_POST['release_remarks'] ?? ''
        );

        $allowedMethods = [
            'Cash',
            'Bank Transfer',
            'Cheque',
            'Other'
        ];

        if ($periodId <= 0) {
            throw new Exception('Invalid payroll period.');
        }

        if (!in_array(
            $releaseMethod,
            $allowedMethods,
            true
        )) {
            throw new Exception('Invalid release method.');
        }

        /*
        Begin transaction
        */

        $conn->begin_transaction();

        /*
        Lock the payroll period
        */

        $periodStmt = $conn->prepare("
            SELECT
                payroll_period_id,
                period_name,
                payroll_status
            FROM payroll_periods
            WHERE payroll_period_id = ?
            FOR UPDATE
        ");

        $periodStmt->bind_param(
            'i',
            $periodId
        );

        $periodStmt->execute();

        $period = $periodStmt
            ->get_result()
            ->fetch_assoc();

        $periodStmt->close();

        if (!$period) {
            throw new Exception('Payroll period not found.');
        }

        if ($period['payroll_status'] !== 'Completed') {
            throw new Exception(
                'Only completed payroll periods can be released.'
            );
        }

        /*
        Check if already released
        */

        $existingReleaseStmt = $conn->prepare("
            SELECT release_id
            FROM payroll_release_details
            WHERE payroll_period_id = ?
            LIMIT 1
        ");

        $existingReleaseStmt->bind_param(
            'i',
            $periodId
        );

        $existingReleaseStmt->execute();

        $existingRelease = $existingReleaseStmt
            ->get_result()
            ->fetch_assoc();

        $existingReleaseStmt->close();

        if ($existingRelease) {
            throw new Exception(
                'This payroll period has already been released.'
            );
        }

        /*
        Count approved payroll records
        */

        $approvedStmt = $conn->prepare("
            SELECT
                COUNT(*) AS employee_count,
                COALESCE(SUM(gross_pay), 0) AS total_gross,
                COALESCE(SUM(total_deductions), 0) AS total_deductions,
                COALESCE(SUM(net_pay), 0) AS total_net
            FROM payroll_records
            WHERE payroll_period_id = ?
              AND payroll_status = 'Approved'
        ");

        $approvedStmt->bind_param(
            'i',
            $periodId
        );

        $approvedStmt->execute();

        $approvedSummary = $approvedStmt
            ->get_result()
            ->fetch_assoc();

        $approvedStmt->close();

        $approvedCount = (int)$approvedSummary['employee_count'];

        if ($approvedCount <= 0) {
            throw new Exception(
                'There are no approved payroll records available for release.'
            );
        }

        /*
        Verify no unexpected payroll statuses
        */

        $statusCheckStmt = $conn->prepare("
            SELECT COUNT(*) AS invalid_count
            FROM payroll_records
            WHERE payroll_period_id = ?
              AND payroll_status NOT IN ('Approved', 'Released')
        ");

        $statusCheckStmt->bind_param(
            'i',
            $periodId
        );

        $statusCheckStmt->execute();

        $statusCheck = $statusCheckStmt
            ->get_result()
            ->fetch_assoc();

        $statusCheckStmt->close();

        if ((int)$statusCheck['invalid_count'] > 0) {
            throw new Exception(
                'This payroll period contains payroll records that are not yet approved.'
            );
        }

        /*
        Release approved payroll records
        */

        $releaseRecordsStmt = $conn->prepare("
            UPDATE payroll_records
            SET
                payroll_status = 'Released',
                released_at = NOW(),
                remarks = CASE
                    WHEN ? <> ''
                    THEN CONCAT(
                        COALESCE(remarks, ''),
                        CASE
                            WHEN COALESCE(remarks, '') <> ''
                            THEN '\n'
                            ELSE ''
                        END,
                        'Release Remarks: ',
                        ?
                    )
                    ELSE remarks
                END
            WHERE payroll_period_id = ?
              AND payroll_status = 'Approved'
        ");

        $releaseRecordsStmt->bind_param(
            'ssi',
            $releaseRemarks,
            $releaseRemarks,
            $periodId
        );

        $releaseRecordsStmt->execute();

        $releasedRows = $releaseRecordsStmt->affected_rows;

        $releaseRecordsStmt->close();

        if ($releasedRows !== $approvedCount) {
            throw new Exception(
                'The number of released payroll records did not match the expected count.'
            );
        }

        /*
        Insert release details
        */

        $releaseDetailsStmt = $conn->prepare("
            INSERT INTO payroll_release_details
            (
                payroll_period_id,
                released_by,
                release_date,
                release_method,
                remarks
            )
            VALUES
            (?, ?, NOW(), ?, ?)
        ");

        $releaseDetailsStmt->bind_param(
            'iiss',
            $periodId,
            $currentUserId,
            $releaseMethod,
            $releaseRemarks
        );

        $releaseDetailsStmt->execute();

        $releaseDetailsStmt->close();

        /*
        Update payroll period status
        */

        $updatePeriodStmt = $conn->prepare("
            UPDATE payroll_periods
            SET payroll_status = 'Released'
            WHERE payroll_period_id = ?
        ");

        $updatePeriodStmt->bind_param(
            'i',
            $periodId
        );

        $updatePeriodStmt->execute();

        $updatePeriodStmt->close();

        /*
        Commit transaction
        */

        $conn->commit();

        /*
        Audit log after successful transaction
        */

        if (function_exists('logActivity')) {

            try {

                logActivity(
                    $currentUserId,
                    'RELEASE',
                    'Payroll Release',
                    $periodId,
                    'Released payroll for '
                    . $period['period_name']
                    . '. Employees: '
                    . $approvedCount
                    . '. Method: '
                    . $releaseMethod
                );

            } catch (Throwable $auditException) {
                /*
                Payroll release remains successful.
                Audit failure does not undo committed payroll.
                */
            }
        }

        $_SESSION['payroll_release_success'] =
            'Payroll for '
            . $period['period_name']
            . ' was successfully released.';

        header(
            'Location: payroll_release.php?period_id='
            . $periodId
        );

        exit;

    } catch (Throwable $e) {

        if ($conn->errno || $conn->connect_errno === 0) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackException) {
                // Ignore rollback failure.
            }
        }

        $_SESSION['payroll_release_error'] =
            $e->getMessage();

        $redirectPeriodId = (int)(
            $_POST['period_id'] ?? 0
        );

        header(
            'Location: payroll_release.php'
            . ($redirectPeriodId > 0
                ? '?period_id=' . $redirectPeriodId
                : '')
        );

        exit;
    }
}

/*
========================================================
GET PAYROLL PERIODS
========================================================
*/

$periods = [];

$periodQuery = $conn->query("
    SELECT
        payroll_period_id,
        period_name,
        start_date,
        end_date,
        payment_date,
        payroll_status
    FROM payroll_periods
    WHERE payroll_status IN ('Completed', 'Released')
    ORDER BY start_date DESC
");

if ($periodQuery) {
    while ($row = $periodQuery->fetch_assoc()) {
        $periods[] = $row;
    }
}

/*
========================================================
SELECT CURRENT PERIOD
========================================================
*/

$selectedPeriodId = (int)(
    $_GET['period_id'] ?? 0
);

$selectedPeriod = null;

if ($selectedPeriodId > 0) {

    $selectedPeriodStmt = $conn->prepare("
        SELECT *
        FROM payroll_periods
        WHERE payroll_period_id = ?
        LIMIT 1
    ");

    $selectedPeriodStmt->bind_param(
        'i',
        $selectedPeriodId
    );

    $selectedPeriodStmt->execute();

    $selectedPeriod = $selectedPeriodStmt
        ->get_result()
        ->fetch_assoc();

    $selectedPeriodStmt->close();
}

/*
========================================================
GET PAYROLL RECORDS
========================================================
*/

$payrollEmployees = [];

$totalGross = 0;
$totalDeductions = 0;
$totalNet = 0;

$employeeCount = 0;

if ($selectedPeriod) {

    $recordsStmt = $conn->prepare("
        SELECT
            pr.payroll_id,
            pr.employee_id,
            pr.salary_type,
            pr.basic_salary,
            pr.days_worked,
            pr.hours_worked,
            pr.overtime_hours,
            pr.gross_pay,
            pr.total_deductions,
            pr.net_pay,
            pr.payroll_status,
            pr.approved_at,
            pr.released_at,

            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix

        FROM payroll_records pr

        INNER JOIN employees e
            ON e.employee_id = pr.employee_id

        WHERE pr.payroll_period_id = ?

        ORDER BY e.last_name, e.first_name
    ");

    $recordsStmt->bind_param(
        'i',
        $selectedPeriodId
    );

    $recordsStmt->execute();

    $recordsResult = $recordsStmt->get_result();

    while ($row = $recordsResult->fetch_assoc()) {

        $payrollEmployees[] = $row;

        if ($row['payroll_status'] === 'Approved') {

            $totalGross += (float)$row['gross_pay'];

            $totalDeductions +=
                (float)$row['total_deductions'];

            $totalNet += (float)$row['net_pay'];

            $employeeCount++;
        }
    }

    $recordsStmt->close();
}

/*
========================================================
GET RELEASE DETAILS
========================================================
*/

$releaseDetails = null;

if ($selectedPeriod) {

    $releaseDetailsStmt = $conn->prepare("
        SELECT
            prd.*,
            u.username
        FROM payroll_release_details prd

        LEFT JOIN users u
            ON u.user_id = prd.released_by

        WHERE prd.payroll_period_id = ?
        LIMIT 1
    ");

    $releaseDetailsStmt->bind_param(
        'i',
        $selectedPeriodId
    );

    $releaseDetailsStmt->execute();

    $releaseDetails = $releaseDetailsStmt
        ->get_result()
        ->fetch_assoc();

    $releaseDetailsStmt->close();
}

/*
========================================================
LAYOUT
========================================================
*/

$pageTitle = 'Payroll Release';
$basePath = '../';

include '../includes/header.php';
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <!-- PAGE HEADER -->

        <div>

            <h2 class="fw-bold mb-1">

                <i class="bi bi-cash-stack text-primary me-2"></i>

                Payroll Release

            </h2>

            <p class="text-muted mb-0">
                Authorize and record the release of approved payroll.
            </p>

        </div>

    </div>

    <!-- ALERTS -->

    <?php if ($successMessage): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <i class="bi bi-check-circle me-2"></i>

            <?= release_escape($successMessage) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($errorMessage): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <i class="bi bi-exclamation-circle me-2"></i>

            <?= release_escape($errorMessage) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- SELECT PAYROLL PERIOD -->

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body">

            <h5 class="fw-semibold mb-3">

                <i class="bi bi-calendar3 text-primary me-2"></i>

                Select Payroll Period

            </h5>

            <form
                method="GET"
                action="payroll_release.php">

                <div class="row g-3 align-items-end">

                    <div class="col-md-8">

                        <label class="form-label">
                            Payroll Period
                        </label>

                        <select
                            name="period_id"
                            class="form-select"
                            required>

                            <option value="">
                                Select Payroll Period
                            </option>

                            <?php foreach ($periods as $period): ?>

                                <option
                                    value="<?= (int)$period['payroll_period_id'] ?>"
                                    <?= (
                                        $selectedPeriodId ==
                                        $period['payroll_period_id']
                                    ) ? 'selected' : '' ?>>

                                    <?= release_escape(
                                        $period['period_name']
                                    ) ?>

                                    (<?= release_escape(
                                        $period['payroll_status']
                                    ) ?>)

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-4">

                        <button
                            type="submit"
                            class="btn btn-primary w-100">

                            <i class="bi bi-search me-1"></i>

                            Load Payroll Period

                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <?php if ($selectedPeriod): ?>

        <!-- PERIOD INFORMATION -->

        <div class="card shadow-sm border-0 mb-4">

            <div class="card-body">

                <div class="d-flex justify-content-between flex-wrap gap-3">

                    <div>

                        <h4 class="fw-bold mb-1">

                            <?= release_escape(
                                $selectedPeriod['period_name']
                            ) ?>

                        </h4>

                        <div class="text-muted">

                            <?= date(
                                'F d, Y',
                                strtotime($selectedPeriod['start_date'])
                            ) ?>

                            –

                            <?= date(
                                'F d, Y',
                                strtotime($selectedPeriod['end_date'])
                            ) ?>

                        </div>

                    </div>

                    <div>

                        <?php if (
                            $selectedPeriod['payroll_status'] === 'Released'
                        ): ?>

                            <span class="badge bg-success fs-6">
                                Released
                            </span>

                        <?php else: ?>

                            <span class="badge bg-primary fs-6">
                                Completed
                            </span>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>

        <!-- SUMMARY CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Approved Employees
                        </small>

                        <h3 class="fw-bold text-primary mb-1">

                            <?= number_format($employeeCount) ?>

                        </h3>

                        <small class="text-muted">
                            Awaiting release
                        </small>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Gross Pay
                        </small>

                        <h3 class="fw-bold text-success mb-1">

                            <?= release_money($totalGross) ?>

                        </h3>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Deductions
                        </small>

                        <h3 class="fw-bold text-danger mb-1">

                            <?= release_money($totalDeductions) ?>

                        </h3>

                    </div>

                </div>

            </div>

            <div class="col-md-3">

                <div class="card shadow-sm border-0 h-100">

                    <div class="card-body">

                        <small class="text-muted">
                            Total Net Pay
                        </small>

                        <h3 class="fw-bold text-primary mb-1">

                            <?= release_money($totalNet) ?>

                        </h3>

                    </div>

                </div>

            </div>

        </div>

        <!-- RELEASE HISTORY -->

        <?php if ($releaseDetails): ?>

            <div class="alert alert-success mb-4">

                <h5 class="fw-bold">

                    <i class="bi bi-check-circle me-2"></i>

                    Payroll Already Released

                </h5>

                <div class="row mt-3">

                    <div class="col-md-4">

                        <strong>Released By:</strong>

                        <?= release_escape(
                            $releaseDetails['username']
                                ?? 'Former User'
                        ) ?>

                    </div>

                    <div class="col-md-4">

                        <strong>Release Method:</strong>

                        <?= release_escape(
                            $releaseDetails['release_method']
                        ) ?>

                    </div>

                    <div class="col-md-4">

                        <strong>Release Date:</strong>

                        <?= date(
                            'M d, Y h:i A',
                            strtotime(
                                $releaseDetails['release_date']
                            )
                        ) ?>

                    </div>

                </div>

                <?php if (!empty($releaseDetails['remarks'])): ?>

                    <div class="mt-3">

                        <strong>Remarks:</strong>

                        <?= release_escape(
                            $releaseDetails['remarks']
                        ) ?>

                    </div>

                <?php endif; ?>

            </div>

        <?php endif; ?>

        <!-- PAYROLL TABLE -->

        <div class="card shadow-sm border-0 mb-4">

            <div class="card-header bg-white py-3">

                <h5 class="fw-semibold mb-0">

                    <i class="bi bi-table text-primary me-2"></i>

                    Payroll Records

                </h5>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover table-bordered align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Employee Code</th>

                                <th>Employee Name</th>

                                <th>Salary Type</th>

                                <th class="text-end">Days</th>

                                <th class="text-end">Hours</th>

                                <th class="text-end">Gross Pay</th>

                                <th class="text-end">Deductions</th>

                                <th class="text-end">Net Pay</th>

                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($payrollEmployees)): ?>

                                <tr>

                                    <td colspan="9" class="text-center">

                                        No payroll records found.

                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach (
                                    $payrollEmployees as $employee
                                ): ?>

                                    <tr>

                                        <td>

                                            <?= release_escape(
                                                $employee['employee_code']
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= release_escape(
                                                $employee['last_name']
                                                . ', '
                                                . $employee['first_name']
                                                . ' '
                                                . (
                                                    $employee['middle_name']
                                                    ?? ''
                                                )
                                                . ' '
                                                . (
                                                    $employee['suffix']
                                                    ?? ''
                                                )
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= release_escape(
                                                $employee['salary_type']
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= number_format(
                                                (float)$employee['days_worked'],
                                                2
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= number_format(
                                                (float)$employee['hours_worked'],
                                                2
                                            ) ?>

                                        </td>

                                        <td class="text-end">

                                            <?= release_money(
                                                $employee['gross_pay']
                                            ) ?>

                                        </td>

                                        <td class="text-end text-danger">

                                            <?= release_money(
                                                $employee['total_deductions']
                                            ) ?>

                                        </td>

                                        <td class="text-end fw-semibold">

                                            <?= release_money(
                                                $employee['net_pay']
                                            ) ?>

                                        </td>

                                        <td>

                                            <?php if (
                                                $employee['payroll_status']
                                                === 'Released'
                                            ): ?>

                                                <span class="badge bg-success">

                                                    Released

                                                </span>

                                            <?php elseif (
                                                $employee['payroll_status']
                                                === 'Approved'
                                            ): ?>

                                                <span class="badge bg-primary">

                                                    Approved

                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-secondary">

                                                    <?= release_escape(
                                                        $employee[
                                                            'payroll_status'
                                                        ]
                                                    ) ?>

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

        <!-- RELEASE ACTION -->

        <?php if (
            $selectedPeriod['payroll_status'] === 'Completed'
            && !$releaseDetails
            && $employeeCount > 0
        ): ?>

            <div class="card shadow-sm border-0 mb-4">

                <div class="card-body">

                    <h5 class="fw-semibold mb-3">

                        <i class="bi bi-cash-stack text-success me-2"></i>

                        Authorize Payroll Release

                    </h5>

                    <p class="text-muted">

                        Review the totals and employee records above
                        before authorizing the payroll release.

                    </p>

                    <button
                        type="button"
                        class="btn btn-success btn-lg"
                        data-bs-toggle="modal"
                        data-bs-target="#releasePayrollModal">

                        <i class="bi bi-check-circle me-2"></i>

                        Release Payroll

                    </button>

                </div>

            </div>

        <?php elseif (
            $selectedPeriod['payroll_status'] === 'Released'
        ): ?>

            <div class="alert alert-success">

                <i class="bi bi-check-circle me-2"></i>

                This payroll period has already been released.

            </div>

        <?php endif; ?>

        <!-- RELEASE MODAL -->

        <?php if (
            $selectedPeriod['payroll_status'] === 'Completed'
            && !$releaseDetails
            && $employeeCount > 0
        ): ?>

            <div
                class="modal fade"
                id="releasePayrollModal"
                tabindex="-1"
                aria-hidden="true">

                <div class="modal-dialog modal-dialog-centered">

                    <div class="modal-content">

                        <form method="POST">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= release_escape($csrfToken) ?>">

                            <input
                                type="hidden"
                                name="period_id"
                                value="<?= (int)$selectedPeriodId ?>">

                            <div class="modal-header">

                                <h5 class="modal-title fw-bold">

                                    Confirm Payroll Release

                                </h5>

                                <button
                                    type="button"
                                    class="btn-close"
                                    data-bs-dismiss="modal">
                                </button>

                            </div>

                            <div class="modal-body">

                                <div class="alert alert-warning">

                                    <i class="bi bi-exclamation-triangle me-2"></i>

                                    You are about to release payroll
                                    for this period. This action will
                                    mark the payroll records and period
                                    as Released.

                                </div>

                                <div class="mb-3">

                                    <label class="form-label fw-semibold">

                                        Release Method

                                    </label>

                                    <select
                                        name="release_method"
                                        class="form-select"
                                        required>

                                        <option value="Cash">
                                            Cash
                                        </option>

                                        <option value="Bank Transfer">
                                            Bank Transfer
                                        </option>

                                        <option value="Cheque">
                                            Cheque
                                        </option>

                                        <option value="Other">
                                            Other
                                        </option>

                                    </select>

                                </div>

                                <div class="mb-3">

                                    <label class="form-label fw-semibold">

                                        Release Remarks

                                    </label>

                                    <textarea
                                        name="release_remarks"
                                        class="form-control"
                                        rows="3"
                                        placeholder="Optional release notes..."></textarea>

                                </div>

                                <hr>

                                <div class="d-flex justify-content-between">

                                    <strong>Employees:</strong>

                                    <strong>
                                        <?= number_format($employeeCount) ?>
                                    </strong>

                                </div>

                                <div class="d-flex justify-content-between">

                                    <strong>Total Net Pay:</strong>

                                    <strong class="text-primary">

                                        <?= release_money($totalNet) ?>

                                    </strong>

                                </div>

                            </div>

                            <div class="modal-footer">

                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    data-bs-dismiss="modal">

                                    Cancel

                                </button>

                                <button
                                    type="submit"
                                    name="release_payroll"
                                    value="1"
                                    class="btn btn-success">

                                    <i class="bi bi-check-circle me-1"></i>

                                    Confirm Release

                                </button>

                            </div>

                        </form>

                    </div>

                </div>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>


<?php include __DIR__ . '/../includes/footer.php'; ?>
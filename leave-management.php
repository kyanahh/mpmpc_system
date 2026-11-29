
<?php
require_once 'includes/auth.php';

$currentPage = 'leave-management';
$pageTitle = 'Leave Management';

requireLogin();

require_once 'config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
========================================================
HELPERS
========================================================
*/

function admin_leave_escape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/*
========================================================
CSRF TOKEN
========================================================
*/

if (empty($_SESSION['admin_leave_csrf'])) {
    $_SESSION['admin_leave_csrf'] = bin2hex(random_bytes(32));
}

/*
========================================================
FLASH MESSAGE
========================================================
*/

$flashMessage = $_SESSION['admin_leave_message'] ?? '';
$flashType = $_SESSION['admin_leave_type'] ?? 'success';

unset($_SESSION['admin_leave_message']);
unset($_SESSION['admin_leave_type']);

/*
========================================================
HANDLE REVIEW ACTIONS
========================================================
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['admin_leave_csrf'], $csrfToken)) {

        $_SESSION['admin_leave_message'] =
            'Invalid request. Please refresh the page.';

        $_SESSION['admin_leave_type'] = 'danger';

        header("Location: leave-management.php");
        exit;
    }

    $action = $_POST['action'] ?? '';
    $leaveRequestId = (int)($_POST['leave_request_id'] ?? 0);
    $remarks = trim($_POST['admin_remarks'] ?? '');

    /*
    ----------------------------------------------------
    APPROVE REQUEST
    ----------------------------------------------------
    */

    if ($action === 'approve_leave' && $leaveRequestId > 0) {

        $checkStmt = $conn->prepare("
            SELECT leave_request_id, status
            FROM employee_leave_requests
            WHERE leave_request_id = ?
            LIMIT 1
        ");

        $checkStmt->bind_param("i", $leaveRequestId);
        $checkStmt->execute();

        $checkResult = $checkStmt->get_result();
        $leaveRequest = $checkResult->fetch_assoc();

        $checkStmt->close();

        if (!$leaveRequest) {

            $_SESSION['admin_leave_message'] =
                'Leave request not found.';

            $_SESSION['admin_leave_type'] = 'danger';

        } elseif ($leaveRequest['status'] !== 'Pending') {

            $_SESSION['admin_leave_message'] =
                'This leave request has already been reviewed.';

            $_SESSION['admin_leave_type'] = 'warning';

        } else {

            /*
             * reviewed_by is assumed to use the logged-in
             * Admin user ID from the users table/session.
             */

            $reviewedBy = $_SESSION['user_id'] ?? null;

            $updateStmt = $conn->prepare("
                UPDATE employee_leave_requests
                SET
                    status = 'Approved',
                    admin_remarks = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW()
                WHERE leave_request_id = ?
                  AND status = 'Pending'
            ");

            $updateStmt->bind_param(
                "sii",
                $remarks,
                $reviewedBy,
                $leaveRequestId
            );

            if ($updateStmt->execute() && $updateStmt->affected_rows > 0) {

                $_SESSION['admin_leave_message'] =
                    'Leave request approved successfully.';

                $_SESSION['admin_leave_type'] = 'success';

            } else {

                $_SESSION['admin_leave_message'] =
                    'Unable to approve the leave request.';

                $_SESSION['admin_leave_type'] = 'danger';
            }

            $updateStmt->close();
        }

        header("Location: leave-management.php");
        exit;
    }

    /*
    ----------------------------------------------------
    REJECT REQUEST
    ----------------------------------------------------
    */

    if ($action === 'reject_leave' && $leaveRequestId > 0) {

        if (empty($remarks)) {

            $_SESSION['admin_leave_message'] =
                'Remarks are required when rejecting a leave request.';

            $_SESSION['admin_leave_type'] = 'warning';

        } else {

            $checkStmt = $conn->prepare("
                SELECT leave_request_id, status
                FROM employee_leave_requests
                WHERE leave_request_id = ?
                LIMIT 1
            ");

            $checkStmt->bind_param("i", $leaveRequestId);
            $checkStmt->execute();

            $checkResult = $checkStmt->get_result();
            $leaveRequest = $checkResult->fetch_assoc();

            $checkStmt->close();

            if (!$leaveRequest) {

                $_SESSION['admin_leave_message'] =
                    'Leave request not found.';

                $_SESSION['admin_leave_type'] = 'danger';

            } elseif ($leaveRequest['status'] !== 'Pending') {

                $_SESSION['admin_leave_message'] =
                    'This leave request has already been reviewed.';

                $_SESSION['admin_leave_type'] = 'warning';

            } else {

                $reviewedBy = $_SESSION['user_id'] ?? null;

                $updateStmt = $conn->prepare("
                    UPDATE employee_leave_requests
                    SET
                        status = 'Rejected',
                        admin_remarks = ?,
                        reviewed_by = ?,
                        reviewed_at = NOW()
                    WHERE leave_request_id = ?
                      AND status = 'Pending'
                ");

                $updateStmt->bind_param(
                    "sii",
                    $remarks,
                    $reviewedBy,
                    $leaveRequestId
                );

                if (
                    $updateStmt->execute() &&
                    $updateStmt->affected_rows > 0
                ) {

                    $_SESSION['admin_leave_message'] =
                        'Leave request rejected successfully.';

                    $_SESSION['admin_leave_type'] = 'success';

                } else {

                    $_SESSION['admin_leave_message'] =
                        'Unable to reject the leave request.';

                    $_SESSION['admin_leave_type'] = 'danger';
                }

                $updateStmt->close();
            }
        }

        header("Location: leave-management.php");
        exit;
    }
}

/*
========================================================
STATISTICS
========================================================
*/

$leaveStats = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'cancelled' => 0
];

$statsQuery = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Pending') AS pending,
        SUM(status = 'Approved') AS approved,
        SUM(status = 'Rejected') AS rejected,
        SUM(status = 'Cancelled') AS cancelled
    FROM employee_leave_requests
");

if ($statsQuery) {
    $leaveStats = $statsQuery->fetch_assoc();
}

/*
========================================================
SEARCH AND FILTER
========================================================
*/

$filterStatus = $_GET['status'] ?? 'All';
$search = trim($_GET['search'] ?? '');

$allowedStatuses = [
    'All',
    'Pending',
    'Approved',
    'Rejected',
    'Cancelled'
];

if (!in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = 'All';
}

/*
========================================================
FETCH LEAVE REQUESTS
========================================================
*/

$leaveRecords = [];

$sql = "
    SELECT
        lr.*,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,
        e.position,
        e.department_id
    FROM employee_leave_requests lr
    LEFT JOIN employees e
        ON lr.employee_id = e.employee_id
    WHERE 1=1
";

$params = [];
$types = '';

if ($filterStatus !== 'All') {
    $sql .= " AND lr.status = ?";
    $params[] = $filterStatus;
    $types .= 's';
}

if (!empty($search)) {

    $sql .= "
        AND (
            e.employee_code LIKE ?
            OR e.first_name LIKE ?
            OR e.middle_name LIKE ?
            OR e.last_name LIKE ?
            OR lr.leave_type LIKE ?
        )
    ";

    $searchTerm = '%' . $search . '%';

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= 'sssss';
}

$sql .= "
    ORDER BY
        CASE
            WHEN lr.status = 'Pending' THEN 0
            ELSE 1
        END,
        lr.created_at DESC
";

$stmt = $conn->prepare($sql);

if ($stmt) {

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $leaveRecords[] = $row;
    }

    $stmt->close();
}

require_once 'includes/header.php';
require_once 'includes/sidebar.php';
?>

<style>
.leave-admin-page {
    width: 100%;
}

.leave-admin-header {
    margin-bottom: 25px;
}

.leave-admin-header h2 {
    font-size: 24px;
    font-weight: 700;
    margin-bottom: 5px;
}

.leave-admin-header p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 0;
}

.leave-admin-stat-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 15px;
    padding: 22px;
    height: 100%;
    transition: .2s;
}

.leave-admin-stat-card:hover {
    transform: translateY(-2px);
}

.leave-admin-stat-icon {
    width: 46px;
    height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 20px;
    margin-bottom: 15px;
}

.leave-admin-stat-label {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 8px;
}

.leave-admin-stat-value {
    font-size: 28px;
    font-weight: 700;
    color: #1e293b;
}

.leave-admin-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 15px;
    overflow: hidden;
}

.leave-admin-card-header {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
}

.leave-admin-card-header h5 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.leave-admin-card-body {
    padding: 20px;
}

.leave-admin-table {
    min-width: 1050px;
}

.leave-admin-table th {
    background: #f8fafc;
    color: #64748b;
    font-size: 12px;
    text-transform: uppercase;
    font-weight: 600;
    padding: 13px;
    white-space: nowrap;
}

.leave-admin-table td {
    padding: 13px;
    vertical-align: middle;
    font-size: 13px;
}

.leave-admin-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 10px;
    border-radius: 50px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.leave-admin-pending {
    background: #fef3c7;
    color: #92400e;
}

.leave-admin-approved {
    background: #dcfce7;
    color: #166534;
}

.leave-admin-rejected {
    background: #fee2e2;
    color: #991b1b;
}

.leave-admin-cancelled {
    background: #e2e8f0;
    color: #475569;
}

.leave-admin-empty {
    padding: 50px 20px;
    text-align: center;
}

.leave-admin-empty i {
    font-size: 40px;
    color: #cbd5e1;
}

.leave-admin-empty h6 {
    font-weight: 700;
    margin-top: 15px;
}

.leave-admin-empty p {
    color: #64748b;
    font-size: 13px;
}

.leave-admin-filter {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.leave-admin-filter .form-control,
.leave-admin-filter .form-select {
    min-width: 180px;
}

.leave-admin-employee {
    min-width: 200px;
}

.leave-admin-employee-name {
    font-weight: 700;
    color: #1e293b;
}

.leave-admin-employee-code {
    color: #64748b;
    font-size: 12px;
}

.leave-admin-reason {
    max-width: 200px;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

@media(max-width:768px) {
    .leave-admin-card-body {
        padding: 15px;
    }
}
</style>

<div class="main-content">

    <?php require_once 'includes/navbar.php'; ?>

    <div class="content-area">

        <div class="leave-admin-page">

            <!-- HEADER -->
            <div class="leave-admin-header">

                <h2>Leave Management</h2>

                <p>
                    Review, approve, or reject employee leave requests.
                </p>

            </div>

            <!-- FLASH MESSAGE -->
            <?php if (!empty($flashMessage)): ?>

                <div class="alert alert-<?= admin_leave_escape($flashType) ?> alert-dismissible fade show">

                    <i class="bi bi-info-circle me-2"></i>

                    <?= admin_leave_escape($flashMessage) ?>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                    </button>

                </div>

            <?php endif; ?>

            <!-- STATISTICS -->
            <div class="row g-3 mb-4">

                <div class="col-md-6 col-xl-3">

                    <div class="leave-admin-stat-card">

                        <div class="leave-admin-stat-icon bg-primary-subtle text-primary">
                            <i class="bi bi-file-earmark-text"></i>
                        </div>

                        <div class="leave-admin-stat-label">
                            Total Requests
                        </div>

                        <div class="leave-admin-stat-value">
                            <?= (int)$leaveStats['total'] ?>
                        </div>

                    </div>

                </div>

                <div class="col-md-6 col-xl-3">

                    <div class="leave-admin-stat-card">

                        <div class="leave-admin-stat-icon bg-warning-subtle text-warning">
                            <i class="bi bi-hourglass-split"></i>
                        </div>

                        <div class="leave-admin-stat-label">
                            Pending
                        </div>

                        <div class="leave-admin-stat-value">
                            <?= (int)$leaveStats['pending'] ?>
                        </div>

                    </div>

                </div>

                <div class="col-md-6 col-xl-3">

                    <div class="leave-admin-stat-card">

                        <div class="leave-admin-stat-icon bg-success-subtle text-success">
                            <i class="bi bi-check-circle"></i>
                        </div>

                        <div class="leave-admin-stat-label">
                            Approved
                        </div>

                        <div class="leave-admin-stat-value">
                            <?= (int)$leaveStats['approved'] ?>
                        </div>

                    </div>

                </div>

                <div class="col-md-6 col-xl-3">

                    <div class="leave-admin-stat-card">

                        <div class="leave-admin-stat-icon bg-danger-subtle text-danger">
                            <i class="bi bi-x-circle"></i>
                        </div>

                        <div class="leave-admin-stat-label">
                            Rejected
                        </div>

                        <div class="leave-admin-stat-value">
                            <?= (int)$leaveStats['rejected'] ?>
                        </div>

                    </div>

                </div>

            </div>

            <!-- REQUEST TABLE -->
            <div class="leave-admin-card">

                <div class="leave-admin-card-header">

                    <h5>
                        <i class="bi bi-calendar2-check text-primary me-2"></i>
                        Employee Leave Requests
                    </h5>

                    <form method="GET" class="leave-admin-filter">

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Search employee..."
                            value="<?= admin_leave_escape($search) ?>">

                        <select
                            name="status"
                            class="form-select">

                            <?php foreach ($allowedStatuses as $statusOption): ?>

                                <option
                                    value="<?= admin_leave_escape($statusOption) ?>"
                                    <?= $filterStatus === $statusOption ? 'selected' : '' ?>>

                                    <?= admin_leave_escape($statusOption) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button
                            type="submit"
                            class="btn btn-primary">

                            <i class="bi bi-search me-1"></i>
                            Search

                        </button>

                        <a
                            href="leave-management.php"
                            class="btn btn-light">

                            Reset

                        </a>

                    </form>

                </div>

                <div class="leave-admin-card-body">

                    <?php if (!empty($leaveRecords)): ?>

                        <div class="table-responsive">

                            <table class="table leave-admin-table align-middle mb-0">

                                <thead>

                                    <tr>
                                        <th>Employee</th>
                                        <th>Leave Type</th>
                                        <th>Leave Period</th>
                                        <th>Days</th>
                                        <th>Date Filed</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($leaveRecords as $record): ?>

                                        <?php

                                        $statusClass = 'leave-admin-pending';

                                        if ($record['status'] === 'Approved') {
                                            $statusClass = 'leave-admin-approved';
                                        } elseif ($record['status'] === 'Rejected') {
                                            $statusClass = 'leave-admin-rejected';
                                        } elseif ($record['status'] === 'Cancelled') {
                                            $statusClass = 'leave-admin-cancelled';
                                        }

                                        $fullName = trim(
                                            ($record['first_name'] ?? '') . ' ' .
                                            ($record['middle_name'] ?? '') . ' ' .
                                            ($record['last_name'] ?? '') . ' ' .
                                            ($record['suffix'] ?? '')
                                        );

                                        ?>

                                        <tr>

                                            <td>

                                                <div class="leave-admin-employee">

                                                    <div class="leave-admin-employee-name">

                                                        <?= admin_leave_escape(
                                                            $fullName ?: 'Unknown Employee'
                                                        ) ?>

                                                    </div>

                                                    <div class="leave-admin-employee-code">

                                                        <?= admin_leave_escape(
                                                            $record['employee_code'] ?? 'No Employee Code'
                                                        ) ?>

                                                    </div>

                                                </div>

                                            </td>

                                            <td class="fw-semibold">

                                                <?= admin_leave_escape(
                                                    $record['leave_type']
                                                ) ?>

                                            </td>

                                            <td>

                                                <div class="fw-semibold">

                                                    <?= date(
                                                        'M d, Y',
                                                        strtotime($record['start_date'])
                                                    ) ?>

                                                </div>

                                                <div class="text-muted small">

                                                    to

                                                    <?= date(
                                                        'M d, Y',
                                                        strtotime($record['end_date'])
                                                    ) ?>

                                                </div>

                                            </td>

                                            <td>

                                                <?= number_format(
                                                    (float)$record['total_days'],
                                                    2
                                                ) ?>

                                            </td>

                                            <td>

                                                <?= date(
                                                    'M d, Y',
                                                    strtotime($record['created_at'])
                                                ) ?>

                                            </td>

                                            <td>

                                                <span class="leave-admin-badge <?= $statusClass ?>">

                                                    <?= admin_leave_escape(
                                                        $record['status']
                                                    ) ?>

                                                </span>

                                            </td>

                                            <td>

                                                <button
                                                    type="button"
                                                    class="btn btn-outline-primary btn-sm rounded-3"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#reviewLeaveModal<?= (int)$record['leave_request_id'] ?>">

                                                    <i class="bi bi-eye me-1"></i>

                                                    Review

                                                </button>

                                            </td>

                                        </tr>

                                        <!-- REVIEW MODAL -->
                                        <div class="modal fade"
                                             id="reviewLeaveModal<?= (int)$record['leave_request_id'] ?>"
                                             tabindex="-1">

                                            <div class="modal-dialog modal-dialog-centered modal-lg">

                                                <div class="modal-content border-0 shadow rounded-4">

                                                    <div class="modal-header border-0">

                                                        <div>

                                                            <h5 class="modal-title fw-bold">

                                                                Leave Request Details

                                                            </h5>

                                                            <small class="text-muted">

                                                                Review employee application

                                                            </small>

                                                        </div>

                                                        <button
                                                            type="button"
                                                            class="btn-close"
                                                            data-bs-dismiss="modal">
                                                        </button>

                                                    </div>

                                                    <div class="modal-body">

                                                        <div class="row g-3">

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    Employee
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= admin_leave_escape(
                                                                        $fullName ?: 'Unknown Employee'
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    Employee Code
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= admin_leave_escape(
                                                                        $record['employee_code'] ?? '--'
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    Position
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= admin_leave_escape(
                                                                        $record['position'] ?? '--'
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    Leave Type
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= admin_leave_escape(
                                                                        $record['leave_type']
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    Start Date
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= date(
                                                                        'M d, Y',
                                                                        strtotime($record['start_date'])
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    End Date
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= date(
                                                                        'M d, Y',
                                                                        strtotime($record['end_date'])
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    Total Days
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= number_format(
                                                                        (float)$record['total_days'],
                                                                        2
                                                                    ) ?>

                                                                    days

                                                                </div>

                                                            </div>

                                                            <div class="col-md-6">

                                                                <label class="text-muted small">
                                                                    Date Filed
                                                                </label>

                                                                <div class="fw-semibold">

                                                                    <?= date(
                                                                        'M d, Y h:i A',
                                                                        strtotime($record['created_at'])
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <div class="col-12">

                                                                <label class="text-muted small">
                                                                    Employee's Reason
                                                                </label>

                                                                <div class="border rounded-3 p-3 mt-1"
                                                                     style="white-space:pre-wrap;">

                                                                    <?= admin_leave_escape(
                                                                        $record['reason']
                                                                    ) ?>

                                                                </div>

                                                            </div>

                                                            <?php if (!empty($record['admin_remarks'])): ?>

                                                                <div class="col-12">

                                                                    <label class="text-muted small">
                                                                        Previous Admin Remarks
                                                                    </label>

                                                                    <div class="alert alert-secondary border-0 mb-0">

                                                                        <?= admin_leave_escape(
                                                                            $record['admin_remarks']
                                                                        ) ?>

                                                                    </div>

                                                                </div>

                                                            <?php endif; ?>

                                                        </div>

                                                    </div>

                                                    <?php if ($record['status'] === 'Pending'): ?>

                                                        <!-- APPROVAL/REJECTION FORM -->
                                                        <div class="modal-footer border-0">

                                                            <form method="POST"
                                                                  class="w-100">

                                                                <input
                                                                    type="hidden"
                                                                    name="csrf_token"
                                                                    value="<?= admin_leave_escape($_SESSION['admin_leave_csrf']) ?>">

                                                                <input
                                                                    type="hidden"
                                                                    name="leave_request_id"
                                                                    value="<?= (int)$record['leave_request_id'] ?>">

                                                                <div class="mb-3">

                                                                    <label class="form-label fw-semibold">

                                                                        Admin Remarks

                                                                        <span class="text-muted small">
                                                                            (Optional for approval, required for rejection)
                                                                        </span>

                                                                    </label>

                                                                    <textarea
                                                                        name="admin_remarks"
                                                                        class="form-control"
                                                                        rows="3"
                                                                        maxlength="5000"
                                                                        placeholder="Enter review remarks..."></textarea>

                                                                </div>

                                                                <div class="d-flex justify-content-end flex-wrap gap-2">

                                                                    <button
                                                                        type="button"
                                                                        class="btn btn-light rounded-3"
                                                                        data-bs-dismiss="modal">

                                                                        Close

                                                                    </button>

                                                                    <button
                                                                        type="submit"
                                                                        name="action"
                                                                        value="reject_leave"
                                                                        class="btn btn-danger rounded-3"
                                                                        onclick="return confirmRejectLeave(this);">

                                                                        <i class="bi bi-x-circle me-1"></i>

                                                                        Reject

                                                                    </button>

                                                                    <button
                                                                        type="submit"
                                                                        name="action"
                                                                        value="approve_leave"
                                                                        class="btn btn-success rounded-3">

                                                                        <i class="bi bi-check-circle me-1"></i>

                                                                        Approve

                                                                    </button>

                                                                </div>

                                                            </form>

                                                        </div>

                                                    <?php else: ?>

                                                        <div class="modal-footer border-0">

                                                            <div class="w-100">

                                                                <div class="alert alert-light border mb-3">

                                                                    This request has already been reviewed.

                                                                    <strong>
                                                                        <?= admin_leave_escape(
                                                                            $record['status']
                                                                        ) ?>
                                                                    </strong>

                                                                </div>

                                                                <button
                                                                    type="button"
                                                                    class="btn btn-light rounded-3"
                                                                    data-bs-dismiss="modal">

                                                                    Close

                                                                </button>

                                                            </div>

                                                        </div>

                                                    <?php endif; ?>

                                                </div>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php else: ?>

                        <div class="leave-admin-empty">

                            <i class="bi bi-calendar2-x"></i>

                            <h6>No Leave Requests Found</h6>

                            <p>
                                There are no leave requests matching your search or filter.
                            </p>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>

</div>

<script>
function confirmRejectLeave(button) {

    const form = button.closest('form');
    const remarksField = form.querySelector('textarea[name="admin_remarks"]');

    if (!remarksField || remarksField.value.trim() === '') {

        alert('Please enter Admin remarks before rejecting this request.');

        if (remarksField) {
            remarksField.focus();
        }

        return false;
    }

    return true;
}
</script>

<?php require_once 'includes/footer.php'; ?>

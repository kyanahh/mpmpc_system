
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['employee_id'])) {
    header("Location: ../login.php");
    exit;
}

$currentPage = 'attendance';
$pageTitle = 'My Attendance';

$employee_id = (int)$_SESSION['employee_id'];

/*
========================================================
HELPERS
========================================================
*/

function attendance_escape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function attendance_time_format($datetime)
{
    if (empty($datetime)) {
        return '--';
    }

    return date('h:i A', strtotime($datetime));
}

function attendance_date_format($date)
{
    if (empty($date)) {
        return '--';
    }

    return date('M d, Y', strtotime($date));
}

/*
========================================================
CSRF TOKEN
========================================================
*/

if (empty($_SESSION['attendance_csrf'])) {
    $_SESSION['attendance_csrf'] = bin2hex(random_bytes(32));
}

/*
========================================================
FLASH MESSAGE
========================================================
*/

$attendanceMessage = $_SESSION['attendance_message'] ?? '';
$attendanceMessageType = $_SESSION['attendance_message_type'] ?? 'success';

unset($_SESSION['attendance_message']);
unset($_SESSION['attendance_message_type']);

/*
========================================================
FETCH TODAY'S ATTENDANCE
========================================================
*/

$todayAttendance = null;

$stmt = $conn->prepare("
    SELECT *
    FROM attendance
    WHERE employee_id = ?
      AND attendance_date = CURDATE()
    ORDER BY attendance_id DESC
    LIMIT 1
");

$stmt->bind_param("i", $employee_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $todayAttendance = $result->fetch_assoc();
}

$stmt->close();

/*
========================================================
HANDLE TIME IN / TIME OUT
========================================================
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['attendance_csrf'], $csrfToken)) {

        $_SESSION['attendance_message'] =
            'Invalid request. Please refresh the page and try again.';

        $_SESSION['attendance_message_type'] = 'danger';

        header("Location: attendance.php");
        exit;
    }

    $action = $_POST['attendance_action'] ?? '';

    /*
    --------------------------------------------
    TIME IN
    --------------------------------------------
    */

    if ($action === 'time_in') {

        // Check if a record already exists today
        $checkStmt = $conn->prepare("
            SELECT attendance_id, time_in, time_out
            FROM attendance
            WHERE employee_id = ?
              AND attendance_date = CURDATE()
            ORDER BY attendance_id DESC
            LIMIT 1
        ");

        $checkStmt->bind_param("i", $employee_id);
        $checkStmt->execute();

        $checkResult = $checkStmt->get_result();
        $existingAttendance = $checkResult->fetch_assoc();

        $checkStmt->close();

        if ($existingAttendance && !empty($existingAttendance['time_in'])) {

            $_SESSION['attendance_message'] =
                'You have already recorded your Time In today.';

            $_SESSION['attendance_message_type'] = 'warning';

        } else {

            $insertStmt = $conn->prepare("
                INSERT INTO attendance
                (
                    employee_id,
                    attendance_date,
                    time_in,
                    attendance_status,
                    late_minutes,
                    undertime_minutes,
                    total_hours,
                    overtime_hours,
                    recorded_by
                )
                VALUES
                (
                    ?,
                    CURDATE(),
                    NOW(),
                    'Present',
                    0,
                    0,
                    0,
                    0,
                    ?
                )
            ");

            // Employee self-recorded attendance
            $recorded_by = $employee_id;

            $insertStmt->bind_param(
                "ii",
                $employee_id,
                $recorded_by
            );

            if ($insertStmt->execute()) {

                $_SESSION['attendance_message'] =
                    'Time In recorded successfully. Have a productive day!';

                $_SESSION['attendance_message_type'] = 'success';

            } else {

                $_SESSION['attendance_message'] =
                    'Unable to record your Time In. Please try again.';

                $_SESSION['attendance_message_type'] = 'danger';
            }

            $insertStmt->close();
        }

        header("Location: attendance.php");
        exit;
    }

    /*
    --------------------------------------------
    TIME OUT
    --------------------------------------------
    */

    if ($action === 'time_out') {

        // Fetch current open attendance
        $checkStmt = $conn->prepare("
            SELECT attendance_id, time_in, time_out
            FROM attendance
            WHERE employee_id = ?
              AND attendance_date = CURDATE()
            ORDER BY attendance_id DESC
            LIMIT 1
        ");

        $checkStmt->bind_param("i", $employee_id);
        $checkStmt->execute();

        $checkResult = $checkStmt->get_result();
        $existingAttendance = $checkResult->fetch_assoc();

        $checkStmt->close();

        if (!$existingAttendance || empty($existingAttendance['time_in'])) {

            $_SESSION['attendance_message'] =
                'You must record your Time In first.';

            $_SESSION['attendance_message_type'] = 'warning';

        } elseif (!empty($existingAttendance['time_out'])) {

            $_SESSION['attendance_message'] =
                'You have already recorded your Time Out today.';

            $_SESSION['attendance_message_type'] = 'warning';

        } else {

            $attendance_id = (int)$existingAttendance['attendance_id'];

            $updateStmt = $conn->prepare("
                UPDATE attendance
                SET
                    time_out = NOW(),
                    total_hours = ROUND(
                        TIMESTAMPDIFF(
                            SECOND,
                            time_in,
                            NOW()
                        ) / 3600,
                        2
                    ),
                    updated_at = CURRENT_TIMESTAMP
                WHERE attendance_id = ?
                  AND employee_id = ?
                  AND time_out IS NULL
            ");

            $updateStmt->bind_param(
                "ii",
                $attendance_id,
                $employee_id
            );

            if ($updateStmt->execute() && $updateStmt->affected_rows > 0) {

                $_SESSION['attendance_message'] =
                    'Time Out recorded successfully. Thank you for your work today!';

                $_SESSION['attendance_message_type'] = 'success';

            } else {

                $_SESSION['attendance_message'] =
                    'Unable to record your Time Out. Please try again.';

                $_SESSION['attendance_message_type'] = 'danger';
            }

            $updateStmt->close();
        }

        header("Location: attendance.php");
        exit;
    }
}

/*
========================================================
REFRESH TODAY'S ATTENDANCE
========================================================
*/

$todayAttendance = null;

$stmt = $conn->prepare("
    SELECT *
    FROM attendance
    WHERE employee_id = ?
      AND attendance_date = CURDATE()
    ORDER BY attendance_id DESC
    LIMIT 1
");

$stmt->bind_param("i", $employee_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $todayAttendance = $result->fetch_assoc();
}

$stmt->close();

/*
========================================================
FETCH ATTENDANCE HISTORY
========================================================
*/

$attendanceHistory = [];

$stmt = $conn->prepare("
    SELECT *
    FROM attendance
    WHERE employee_id = ?
    ORDER BY attendance_date DESC, attendance_id DESC
    LIMIT 30
");

$stmt->bind_param("i", $employee_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $attendanceHistory[] = $row;
}

$stmt->close();

/*
========================================================
SUMMARY
========================================================
*/

$totalAttendanceDays = 0;
$totalHoursWorked = 0;
$totalLateMinutes = 0;

$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_days,
        COALESCE(SUM(total_hours), 0) AS total_hours,
        COALESCE(SUM(late_minutes), 0) AS total_late
    FROM attendance
    WHERE employee_id = ?
      AND attendance_status IN ('Present', 'Late', 'Incomplete')
");

$stmt->bind_param("i", $employee_id);
$stmt->execute();

$result = $stmt->get_result();
$summary = $result->fetch_assoc();

$totalAttendanceDays = (int)$summary['total_days'];
$totalHoursWorked = (float)$summary['total_hours'];
$totalLateMinutes = (int)$summary['total_late'];

$stmt->close();

require_once 'includes/layout_header.php';
?>

<style>
.attendance-page {
    padding-bottom: 25px;
}

.attendance-page-header {
    margin-bottom: 25px;
}

.attendance-page-header h2 {
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.attendance-page-header p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 0;
}

.attendance-clock-card {
    background: linear-gradient(135deg, #1e40af, #2563eb);
    border-radius: 18px;
    padding: 30px;
    color: white;
    position: relative;
    overflow: hidden;
}

.attendance-clock-card:after {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    background: rgba(255,255,255,.08);
    border-radius: 50%;
    top: -100px;
    right: -70px;
}

.attendance-clock-date {
    font-size: 14px;
    opacity: .85;
}

.attendance-clock-time {
    font-size: 42px;
    font-weight: 700;
    margin: 12px 0;
    letter-spacing: 1px;
}

.attendance-clock-status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255,255,255,.15);
    border: 1px solid rgba(255,255,255,.2);
    padding: 8px 13px;
    border-radius: 50px;
    font-size: 13px;
}

.attendance-action-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 25px;
    height: 100%;
}

.attendance-action-card h5 {
    font-size: 16px;
    font-weight: 700;
}

.attendance-action-card p {
    color: #64748b;
    font-size: 13px;
}

.attendance-action-button {
    width: 100%;
    border: 0;
    border-radius: 12px;
    padding: 15px;
    font-size: 15px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    transition: .2s;
}

.attendance-action-button.time-in {
    background: #16a34a;
    color: white;
}

.attendance-action-button.time-in:hover {
    background: #15803d;
}

.attendance-action-button.time-out {
    background: #dc2626;
    color: white;
}

.attendance-action-button.time-out:hover {
    background: #b91c1c;
}

.attendance-action-button.disabled-button {
    background: #e2e8f0;
    color: #64748b;
    cursor: not-allowed;
}

.attendance-time-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 18px;
    height: 100%;
}

.attendance-time-box-label {
    color: #64748b;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: .5px;
}

.attendance-time-box-value {
    font-size: 24px;
    font-weight: 700;
    color: #1e293b;
}

.attendance-time-box-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 12px;
    font-size: 18px;
}

.attendance-history-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    overflow: hidden;
}

.attendance-history-header {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.attendance-history-header h5 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.attendance-history-body {
    padding: 20px;
}

.attendance-history-table {
    min-width: 800px;
}

.attendance-history-table th {
    background: #f8fafc;
    color: #64748b;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    white-space: nowrap;
    padding: 13px;
}

.attendance-history-table td {
    padding: 13px;
    font-size: 13px;
    vertical-align: middle;
}

.attendance-status-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 10px;
    border-radius: 50px;
    font-size: 12px;
    font-weight: 600;
}

.attendance-status-present {
    background: #dcfce7;
    color: #166534;
}

.attendance-status-late {
    background: #fef3c7;
    color: #92400e;
}

.attendance-status-incomplete {
    background: #ffedd5;
    color: #9a3412;
}

.attendance-status-absent {
    background: #fee2e2;
    color: #991b1b;
}

.attendance-status-rest {
    background: #e0f2fe;
    color: #075985;
}

.attendance-status-holiday {
    background: #f3e8ff;
    color: #6b21a8;
}

.attendance-empty-state {
    text-align: center;
    padding: 45px 20px;
}

.attendance-empty-state i {
    font-size: 40px;
    color: #cbd5e1;
    margin-bottom: 15px;
}

.attendance-empty-state h6 {
    font-weight: 700;
    color: #334155;
}

.attendance-empty-state p {
    color: #64748b;
    font-size: 13px;
}

.attendance-summary-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    height: 100%;
}

.attendance-summary-label {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 8px;
}

.attendance-summary-value {
    font-size: 25px;
    font-weight: 700;
    color: #1e293b;
}

@media(max-width:768px) {
    .attendance-clock-card {
        padding: 22px;
    }

    .attendance-clock-time {
        font-size: 34px;
    }

    .attendance-history-body {
        padding: 15px;
    }
}
</style>

<div class="attendance-page">

    <!-- HEADER -->
    <div class="attendance-page-header">

        <h2>My Attendance</h2>

        <p>
            Record your daily attendance and review your attendance history.
        </p>

    </div>

    <!-- FLASH MESSAGE -->
    <?php if (!empty($attendanceMessage)): ?>

        <div class="alert alert-<?= attendance_escape($attendanceMessageType) ?> alert-dismissible fade show">

            <i class="bi bi-info-circle me-2"></i>

            <?= attendance_escape($attendanceMessage) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- TODAY'S CLOCK -->
    <div class="attendance-clock-card mb-4">

        <div class="attendance-clock-date" id="attendanceCurrentDate">
            Loading date...
        </div>

        <div class="attendance-clock-time" id="attendanceCurrentTime">
            --:--:--
        </div>

        <div class="attendance-clock-status">

            <i class="bi bi-clock"></i>

            <?php if (!$todayAttendance): ?>

                Not Yet Clocked In

            <?php elseif (empty($todayAttendance['time_out'])): ?>

                Currently Clocked In

            <?php else: ?>

                Attendance Completed

            <?php endif; ?>

        </div>

    </div>

    <!-- TODAY'S ACTIONS -->
    <div class="row g-3 mb-4">

        <!-- TIME IN -->
        <div class="col-md-6">

            <div class="attendance-action-card">

                <div class="attendance-time-box-icon bg-success-subtle text-success">

                    <i class="bi bi-box-arrow-in-right"></i>

                </div>

                <h5>Time In</h5>

                <p>
                    Record the time you started your work today.
                </p>

                <?php if (!$todayAttendance): ?>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= attendance_escape($_SESSION['attendance_csrf']) ?>">

                        <input
                            type="hidden"
                            name="attendance_action"
                            value="time_in">

                        <button
                            type="submit"
                            class="attendance-action-button time-in">

                            <i class="bi bi-box-arrow-in-right"></i>

                            Time In Now

                        </button>

                    </form>

                <?php else: ?>

                    <button
                        type="button"
                        class="attendance-action-button disabled-button"
                        disabled>

                        <i class="bi bi-check-circle"></i>

                        Time In Recorded

                    </button>

                <?php endif; ?>

            </div>

        </div>

        <!-- TIME OUT -->
        <div class="col-md-6">

            <div class="attendance-action-card">

                <div class="attendance-time-box-icon bg-danger-subtle text-danger">

                    <i class="bi bi-box-arrow-right"></i>

                </div>

                <h5>Time Out</h5>

                <p>
                    Record the time you completed your work today.
                </p>

                <?php if (
                    $todayAttendance &&
                    !empty($todayAttendance['time_in']) &&
                    empty($todayAttendance['time_out'])
                ): ?>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= attendance_escape($_SESSION['attendance_csrf']) ?>">

                        <input
                            type="hidden"
                            name="attendance_action"
                            value="time_out">

                        <button
                            type="button"
                            class="attendance-action-button time-out"
                            data-bs-toggle="modal"
                            data-bs-target="#confirmTimeOutModal">

                            <i class="bi bi-box-arrow-right"></i>

                            Time Out Now

                        </button>
                    </form>

                <?php elseif (
                    $todayAttendance &&
                    !empty($todayAttendance['time_out'])
                ): ?>

                    <button
                        type="button"
                        class="attendance-action-button disabled-button"
                        disabled>

                        <i class="bi bi-check-circle"></i>

                        Time Out Recorded

                    </button>

                <?php else: ?>

                    <button
                        type="button"
                        class="attendance-action-button disabled-button"
                        disabled>

                        <i class="bi bi-lock"></i>

                        Time In Required

                    </button>

                <?php endif; ?>

            </div>

        </div>

    </div>

    <!-- TODAY'S TIME RECORDS -->
    <div class="row g-3 mb-4">

        <div class="col-md-6">

            <div class="attendance-time-box">

                <div class="attendance-time-box-icon bg-success-subtle text-success">

                    <i class="bi bi-box-arrow-in-right"></i>

                </div>

                <div class="attendance-time-box-label">
                    Today's Time In
                </div>

                <div class="attendance-time-box-value">

                    <?= $todayAttendance
                        ? attendance_time_format($todayAttendance['time_in'])
                        : '--:--' ?>

                </div>

            </div>

        </div>

        <div class="col-md-6">

            <div class="attendance-time-box">

                <div class="attendance-time-box-icon bg-danger-subtle text-danger">

                    <i class="bi bi-box-arrow-right"></i>

                </div>

                <div class="attendance-time-box-label">
                    Today's Time Out
                </div>

                <div class="attendance-time-box-value">

                    <?= $todayAttendance && !empty($todayAttendance['time_out'])
                        ? attendance_time_format($todayAttendance['time_out'])
                        : '--:--' ?>

                </div>

            </div>

        </div>

    </div>

    <!-- SUMMARY -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">

            <div class="attendance-summary-card">

                <div class="attendance-summary-label">
                    Recorded Attendance Days
                </div>

                <div class="attendance-summary-value">
                    <?= $totalAttendanceDays ?>
                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="attendance-summary-card">

                <div class="attendance-summary-label">
                    Total Recorded Hours
                </div>

                <div class="attendance-summary-value">
                    <?= number_format($totalHoursWorked, 2) ?>
                    <small class="text-muted fs-6">hrs</small>
                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="attendance-summary-card">

                <div class="attendance-summary-label">
                    Total Late Minutes
                </div>

                <div class="attendance-summary-value">
                    <?= number_format($totalLateMinutes) ?>
                    <small class="text-muted fs-6">mins</small>
                </div>

            </div>

        </div>

    </div>

    <!-- ATTENDANCE HISTORY -->
    <div class="attendance-history-card">

        <div class="attendance-history-header">

            <h5>
                <i class="bi bi-calendar-check text-primary me-2"></i>
                Attendance History
            </h5>

            <span class="text-muted small">
                Latest 30 records
            </span>

        </div>

        <div class="attendance-history-body">

            <?php if (!empty($attendanceHistory)): ?>

                <div class="table-responsive">

                    <table class="table attendance-history-table align-middle mb-0">

                        <thead>

                            <tr>

                                <th>Date</th>
                                <th>Time In</th>
                                <th>Time Out</th>
                                <th>Total Hours</th>
                                <th>Late</th>
                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($attendanceHistory as $record): ?>

                                <?php

                                $status = $record['attendance_status'] ?? 'Present';

                                $statusClass = 'attendance-status-present';

                                if ($status === 'Late') {
                                    $statusClass = 'attendance-status-late';
                                } elseif ($status === 'Incomplete') {
                                    $statusClass = 'attendance-status-incomplete';
                                } elseif ($status === 'Absent') {
                                    $statusClass = 'attendance-status-absent';
                                } elseif ($status === 'On Rest Day') {
                                    $statusClass = 'attendance-status-rest';
                                } elseif ($status === 'Holiday') {
                                    $statusClass = 'attendance-status-holiday';
                                }

                                ?>

                                <tr>

                                    <td class="fw-semibold">

                                        <?= attendance_date_format(
                                            $record['attendance_date']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= attendance_time_format(
                                            $record['time_in']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= attendance_time_format(
                                            $record['time_out']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= number_format(
                                            (float)$record['total_hours'],
                                            2
                                        ) ?> hrs

                                    </td>

                                    <td>

                                        <?= (int)$record['late_minutes'] ?> mins

                                    </td>

                                    <td>

                                        <span class="attendance-status-badge <?= $statusClass ?>">

                                            <?= attendance_escape($status) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="attendance-empty-state">

                    <i class="bi bi-calendar-x d-block"></i>

                    <h6>No Attendance Records</h6>

                    <p>
                        Your attendance records will appear here once you start recording attendance.
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<script>
function updateAttendanceClock() {

    const now = new Date();

    const dateElement = document.getElementById('attendanceCurrentDate');
    const timeElement = document.getElementById('attendanceCurrentTime');

    if (dateElement) {
        dateElement.textContent = now.toLocaleDateString('en-PH', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric'
        });
    }

    if (timeElement) {
        timeElement.textContent = now.toLocaleTimeString('en-PH', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: true
        });
    }
}

updateAttendanceClock();

setInterval(updateAttendanceClock, 1000);
</script>

<!-- TIME OUT CONFIRMATION MODAL -->
<div class="modal fade" id="confirmTimeOutModal" tabindex="-1"
     aria-labelledby="confirmTimeOutModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content border-0 shadow rounded-4">

            <div class="modal-header border-0 pb-0">

                <div class="d-flex align-items-center gap-3">

                    <div class="rounded-circle bg-danger-subtle text-danger d-flex align-items-center justify-content-center"
                         style="width:50px;height:50px;">

                        <i class="bi bi-box-arrow-right fs-4"></i>

                    </div>

                    <div>

                        <h5 class="modal-title fw-bold mb-1"
                            id="confirmTimeOutModalLabel">

                            Confirm Time Out

                        </h5>

                        <small class="text-muted">
                            Attendance Confirmation
                        </small>

                    </div>

                </div>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close">
                </button>

            </div>

            <div class="modal-body pt-4">

                <p class="mb-3">

                    Are you sure you want to record your
                    <strong class="text-danger">Time Out</strong>?

                </p>

                <div class="alert alert-warning border-0 rounded-3 small mb-0">

                    <i class="bi bi-exclamation-triangle me-2"></i>

                    Once recorded, your Time Out will be saved in the attendance system.

                </div>

            </div>

            <div class="modal-footer border-0 pt-0">

                <button type="button"
                        class="btn btn-light rounded-3 px-4"
                        data-bs-dismiss="modal">

                    Cancel

                </button>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= attendance_escape($_SESSION['attendance_csrf']) ?>">

                    <input
                        type="hidden"
                        name="attendance_action"
                        value="time_out">

                    <button type="submit"
                            class="btn btn-danger rounded-3 px-4">

                        <i class="bi bi-box-arrow-right me-1"></i>

                        Confirm Time Out

                    </button>

                </form>

            </div>

        </div>

    </div>

</div>
<!-- END TIME OUT CONFIRMATION MODAL -->

<?php require_once 'includes/layout_footer.php'; ?>

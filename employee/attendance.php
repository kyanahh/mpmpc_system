
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['employee_id'])) {
    header("Location: ../login.php");
    exit;
}

$employee_id = (int) $_SESSION['employee_id'];

$currentPage = 'attendance';
$pageTitle = 'My Attendance';

// Current filter
$selectedMonth = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('m');
$selectedYear = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');

if ($selectedMonth < 1 || $selectedMonth > 12) {
    $selectedMonth = (int) date('m');
}

if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = (int) date('Y');
}

$monthStart = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$monthEnd = date('Y-m-t', strtotime($monthStart));

// Fetch attendance summary
$summaryQuery = "
    SELECT
        COUNT(*) AS total_records,
        SUM(CASE WHEN attendance_status = 'Present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN attendance_status = 'Late' THEN 1 ELSE 0 END) AS late_count,
        SUM(CASE WHEN attendance_status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
        SUM(CASE WHEN attendance_status = 'Incomplete' THEN 1 ELSE 0 END) AS incomplete_count,
        SUM(late_minutes) AS total_late_minutes,
        SUM(undertime_minutes) AS total_undertime_minutes,
        SUM(total_hours) AS total_hours,
        SUM(overtime_hours) AS total_overtime
    FROM attendance
    WHERE employee_id = ?
      AND attendance_date BETWEEN ? AND ?
";

$stmt = $conn->prepare($summaryQuery);
$stmt->bind_param("iss", $employee_id, $monthStart, $monthEnd);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Fetch attendance records
$attendanceQuery = "
    SELECT
        attendance_id,
        attendance_date,
        time_in,
        time_out,
        attendance_status,
        late_minutes,
        undertime_minutes,
        total_hours,
        overtime_hours,
        remarks
    FROM attendance
    WHERE employee_id = ?
      AND attendance_date BETWEEN ? AND ?
    ORDER BY attendance_date DESC
";

$stmt = $conn->prepare($attendanceQuery);
$stmt->bind_param("iss", $employee_id, $monthStart, $monthEnd);
$stmt->execute();
$attendanceResult = $stmt->get_result();

$attendanceRecords = [];

while ($row = $attendanceResult->fetch_assoc()) {
    $attendanceRecords[] = $row;
}

$stmt->close();

// Helpers
function attendanceEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function attendanceFormatTime($time)
{
    if (empty($time)) {
        return '--';
    }

    return date('h:i A', strtotime($time));
}

function attendanceFormatDate($date)
{
    return date('M d, Y', strtotime($date));
}

function attendanceStatusBadge($status)
{
    $status = trim((string)$status);

    $classes = [
        'Present'     => 'status-present',
        'Late'        => 'status-late',
        'Absent'      => 'status-absent',
        'Incomplete'  => 'status-incomplete',
        'On Rest Day' => 'status-rest',
        'Holiday'     => 'status-holiday'
    ];

    $class = $classes[$status] ?? 'status-default';

    return '<span class="attendance-badge ' . $class . '">' .
        attendanceEscape($status) .
        '</span>';
}

$presentCount = (int)($summary['present_count'] ?? 0);
$lateCount = (int)($summary['late_count'] ?? 0);
$absentCount = (int)($summary['absent_count'] ?? 0);
$incompleteCount = (int)($summary['incomplete_count'] ?? 0);

$totalLateMinutes = (int)($summary['total_late_minutes'] ?? 0);
$totalUndertimeMinutes = (int)($summary['total_undertime_minutes'] ?? 0);

$totalHours = (float)($summary['total_hours'] ?? 0);
$totalOvertime = (float)($summary['total_overtime'] ?? 0);

$monthName = date('F', strtotime($monthStart));

require_once 'includes/layout_header.php';
?>

<style>
.attendance-page {
    width: 100%;
}

.attendance-page .attendance-heading {
    margin-bottom: 24px;
}

.attendance-page .attendance-heading h2 {
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 6px;
}

.attendance-page .attendance-heading p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 0;
}

.attendance-stat-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.attendance-stat-card .stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 18px;
}

.attendance-stat-card .stat-label {
    color: #64748b;
    font-size: 13px;
    font-weight: 500;
}

.attendance-stat-card .stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.attendance-stat-card .stat-value {
    font-size: 26px;
    font-weight: 700;
    margin-bottom: 4px;
}

.attendance-stat-card .stat-subtitle {
    color: #64748b;
    font-size: 12px;
}

.attendance-filter-card,
.attendance-table-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.attendance-filter-card {
    padding: 20px;
    margin-bottom: 20px;
}

.attendance-table-card {
    overflow: hidden;
}

.attendance-table-card .table-header {
    padding: 18px 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.attendance-table-card .table-header h5 {
    font-size: 15px;
    font-weight: 600;
    margin: 0;
}

.attendance-table-card table {
    margin-bottom: 0;
}

.attendance-table-card th {
    background: #f8fafc;
    color: #64748b;
    font-size: 12px;
    font-weight: 600;
    padding: 14px 16px;
    white-space: nowrap;
}

.attendance-table-card td {
    font-size: 13px;
    padding: 14px 16px;
    vertical-align: middle;
}

.attendance-badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.status-present {
    background: #dcfce7;
    color: #15803d;
}

.status-late {
    background: #fef3c7;
    color: #b45309;
}

.status-absent {
    background: #fee2e2;
    color: #b91c1c;
}

.status-incomplete {
    background: #ffedd5;
    color: #c2410c;
}

.status-rest {
    background: #e0e7ff;
    color: #4338ca;
}

.status-holiday {
    background: #f3e8ff;
    color: #7e22ce;
}

.status-default {
    background: #f1f5f9;
    color: #475569;
}

.attendance-empty {
    text-align: center;
    padding: 60px 20px;
}

.attendance-empty i {
    font-size: 42px;
    color: #94a3b8;
    margin-bottom: 15px;
}

.attendance-empty h5 {
    font-size: 16px;
    font-weight: 600;
}

.attendance-empty p {
    color: #64748b;
    font-size: 13px;
}

.attendance-summary-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px 20px;
}

.attendance-summary-box .summary-label {
    font-size: 12px;
    color: #64748b;
    margin-bottom: 5px;
}

.attendance-summary-box .summary-value {
    font-weight: 700;
    font-size: 18px;
}

@media (max-width: 768px) {
    .attendance-stat-card {
        padding: 16px;
    }

    .attendance-stat-card .stat-value {
        font-size: 22px;
    }

    .attendance-table-card .table-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
}
</style>

<div class="attendance-page">

    <!-- PAGE HEADING -->
    <div class="attendance-heading">
        <h2>My Attendance</h2>
        <p>View and monitor your attendance records and working hours.</p>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="row g-3 mb-4">

        <div class="col-xl-3 col-md-6">
            <div class="attendance-stat-card">
                <div class="stat-top">
                    <span class="stat-label">Present</span>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-calendar-check"></i>
                    </div>
                </div>
                <div class="stat-value">
                    <?= $presentCount ?>
                </div>
                <div class="stat-subtitle">Present attendance records</div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="attendance-stat-card">
                <div class="stat-top">
                    <span class="stat-label">Late</span>
                    <div class="stat-icon bg-warning-subtle text-warning">
                        <i class="bi bi-clock-history"></i>
                    </div>
                </div>
                <div class="stat-value">
                    <?= $lateCount ?>
                </div>
                <div class="stat-subtitle">Late attendance records</div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="attendance-stat-card">
                <div class="stat-top">
                    <span class="stat-label">Absent</span>
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-calendar-x"></i>
                    </div>
                </div>
                <div class="stat-value">
                    <?= $absentCount ?>
                </div>
                <div class="stat-subtitle">Recorded absences</div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="attendance-stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Hours</span>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>
                <div class="stat-value">
                    <?= number_format($totalHours, 2) ?>
                </div>
                <div class="stat-subtitle">Hours recorded this month</div>
            </div>
        </div>

    </div>

    <!-- ADDITIONAL SUMMARY -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="attendance-summary-box">
                <div class="summary-label">Total Late Minutes</div>
                <div class="summary-value text-warning">
                    <?= number_format($totalLateMinutes) ?> minutes
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="attendance-summary-box">
                <div class="summary-label">Total Undertime</div>
                <div class="summary-value text-danger">
                    <?= number_format($totalUndertimeMinutes) ?> minutes
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="attendance-summary-box">
                <div class="summary-label">Overtime Hours</div>
                <div class="summary-value text-success">
                    <?= number_format($totalOvertime, 2) ?> hours
                </div>
            </div>
        </div>

    </div>

    <!-- FILTER -->
    <div class="attendance-filter-card">

        <form method="GET" class="row g-3 align-items-end">

            <div class="col-md-4">
                <label class="form-label fw-semibold">Month</label>
                <select name="month" class="form-select">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>"
                            <?= $selectedMonth === $m ? 'selected' : '' ?>>
                            <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Year</label>
                <select name="year" class="form-select">
                    <?php
                    $currentYear = (int)date('Y');

                    for ($y = $currentYear; $y >= $currentYear - 5; $y--):
                    ?>
                        <option value="<?= $y ?>"
                            <?= $selectedYear === $y ? 'selected' : '' ?>>
                            <?= $y ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-filter me-1"></i>
                    Filter Attendance
                </button>
            </div>

        </form>

    </div>

    <!-- ATTENDANCE TABLE -->
    <div class="attendance-table-card">

        <div class="table-header">
            <h5>
                <i class="bi bi-calendar3 me-2 text-primary"></i>
                Attendance History
            </h5>

            <span class="text-muted small">
                <?= attendanceEscape($monthName) ?> <?= $selectedYear ?>
            </span>
        </div>

        <?php if (count($attendanceRecords) > 0): ?>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Time In</th>
                            <th>Time Out</th>
                            <th>Status</th>
                            <th>Late</th>
                            <th>Undertime</th>
                            <th>Hours</th>
                            <th>Overtime</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($attendanceRecords as $record): ?>

                            <tr>

                                <td class="fw-semibold">
                                    <?= attendanceFormatDate($record['attendance_date']) ?>
                                </td>

                                <td>
                                    <?= attendanceFormatTime($record['time_in']) ?>
                                </td>

                                <td>
                                    <?= attendanceFormatTime($record['time_out']) ?>
                                </td>

                                <td>
                                    <?= attendanceStatusBadge($record['attendance_status']) ?>
                                </td>

                                <td>
                                    <?php if ((int)$record['late_minutes'] > 0): ?>
                                        <span class="text-warning fw-semibold">
                                            <?= (int)$record['late_minutes'] ?> min
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">--</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if ((int)$record['undertime_minutes'] > 0): ?>
                                        <span class="text-danger fw-semibold">
                                            <?= (int)$record['undertime_minutes'] ?> min
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">--</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= number_format((float)$record['total_hours'], 2) ?>
                                </td>

                                <td>
                                    <?= number_format((float)$record['overtime_hours'], 2) ?>
                                </td>

                                <td>
                                    <?php if (!empty($record['remarks'])): ?>
                                        <span title="<?= attendanceEscape($record['remarks']) ?>">
                                            <?= attendanceEscape($record['remarks']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">--</span>
                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="attendance-empty">

                <i class="bi bi-calendar-x d-block"></i>

                <h5>No Attendance Records</h5>

                <p>
                    No attendance records were found for
                    <?= attendanceEscape($monthName) ?>
                    <?= $selectedYear ?>.
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php require_once 'includes/layout_footer.php'; ?>

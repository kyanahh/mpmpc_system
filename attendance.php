
<?php
require_once 'includes/auth.php';

requireRole(['Administrator', 'Payroll Staff']);

$pageTitle = 'Attendance Monitoring';
$currentPage = 'attendance';
$basePath = '';

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/* =========================================
   ATTENDANCE ACTIONS
========================================= */

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid security token.';
    } else {

        $action = $_POST['action'] ?? '';

        /* =================================
           DELETE ATTENDANCE
        ================================= */

        if ($action === 'delete') {

            $attendanceId = (int)($_POST['attendance_id'] ?? 0);

            if ($attendanceId > 0) {

                $stmt = $conn->prepare("
                    DELETE FROM attendance
                    WHERE attendance_id = ?
                ");

                $stmt->bind_param('i', $attendanceId);

                if ($stmt->execute()) {

                    logActivity(
                        $_SESSION['user_id'],
                        'DELETE',
                        'Attendance',
                        $attendanceId,
                        'Deleted attendance record.'
                    );

                    $success = 'Attendance record deleted successfully.';

                } else {

                    $error = 'Unable to delete attendance record.';

                }

                $stmt->close();

            }

        }

        /* =================================
           SAVE ATTENDANCE
        ================================= */

        if ($action === 'save') {

            $attendanceId = (int)($_POST['attendance_id'] ?? 0);
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $attendanceDate = $_POST['attendance_date'] ?? '';
            $timeIn = $_POST['time_in'] ?? '';
            $timeOut = $_POST['time_out'] ?? '';
            $status = $_POST['attendance_status'] ?? '';
            $remarks = trim($_POST['remarks'] ?? '');

            $validStatuses = [
                'Present',
                'Late',
                'Absent',
                'Incomplete',
                'On Rest Day',
                'Holiday'
            ];

            /* =============================
               VALIDATION
            ============================= */

            if (
                $employeeId <= 0 ||
                $attendanceDate === '' ||
                !in_array($status, $validStatuses, true)
            ) {

                $error = 'Please complete the required attendance information.';

            } elseif (
                $timeIn !== '' &&
                $timeOut !== '' &&
                strtotime($timeOut) <= strtotime($timeIn)
            ) {

                $error = 'Time-out must be later than time-in.';

            } else {

                /* =============================
                   CALCULATIONS
                ============================= */

                $lateMinutes = 0;
                $undertimeMinutes = 0;
                $totalHours = 0;
                $overtimeHours = 0;

                if (
                    $timeIn !== '' &&
                    $timeOut !== ''
                ) {

                    $timeInTimestamp = strtotime($timeIn);
                    $timeOutTimestamp = strtotime($timeOut);

                    $workedMinutes = (
                        $timeOutTimestamp - $timeInTimestamp
                    ) / 60;

                    // Temporary standard work schedule:
                    // 8:00 AM to 5:00 PM with 1-hour break.
                    $standardStart = strtotime('08:00');
                    $standardEnd = strtotime('17:00');

                    $lateMinutes = max(
                        0,
                        (int)(($timeInTimestamp - $standardStart) / 60)
                    );

                    $undertimeMinutes = max(
                        0,
                        (int)(($standardEnd - $timeOutTimestamp) / 60)
                    );

                    // Deduct a standard 1-hour break.
                    $totalHours = max(
                        0,
                        round(($workedMinutes - 60) / 60, 2)
                    );

                    $overtimeHours = max(
                        0,
                        round(($timeOutTimestamp - $standardEnd) / 3600, 2)
                    );

                    if ($lateMinutes > 0 && $status === 'Present') {
                        $status = 'Late';
                    }

                }

                if ($status === 'Absent') {

                    $timeIn = '';
                    $timeOut = '';
                    $lateMinutes = 0;
                    $undertimeMinutes = 0;
                    $totalHours = 0;
                    $overtimeHours = 0;

                }

                /* =============================
                   CHECK EMPLOYEE
                ============================= */

                $employeeCheck = $conn->prepare("
                    SELECT employee_id
                    FROM employees
                    WHERE employee_id = ?
                ");

                $employeeCheck->bind_param('i', $employeeId);
                $employeeCheck->execute();

                $employeeResult = $employeeCheck->get_result();

                if ($employeeResult->num_rows === 0) {

                    $error = 'Selected employee does not exist.';

                }

                $employeeCheck->close();

                /* =============================
                   CHECK DUPLICATE
                ============================= */

                if ($error === '') {

                    if ($attendanceId > 0) {

                        $duplicateCheck = $conn->prepare("
                            SELECT attendance_id
                            FROM attendance
                            WHERE employee_id = ?
                              AND attendance_date = ?
                              AND attendance_id != ?
                        ");

                        $duplicateCheck->bind_param(
                            'isi',
                            $employeeId,
                            $attendanceDate,
                            $attendanceId
                        );

                    } else {

                        $duplicateCheck = $conn->prepare("
                            SELECT attendance_id
                            FROM attendance
                            WHERE employee_id = ?
                              AND attendance_date = ?
                        ");

                        $duplicateCheck->bind_param(
                            'is',
                            $employeeId,
                            $attendanceDate
                        );

                    }

                    $duplicateCheck->execute();

                    $duplicateResult = $duplicateCheck->get_result();

                    if ($duplicateResult->num_rows > 0) {

                        $error = 'This employee already has an attendance record for this date.';

                    }

                    $duplicateCheck->close();

                }

                /* =============================
                   INSERT OR UPDATE
                ============================= */

                if ($error === '') {

                    $timeInValue = $timeIn !== ''
                        ? $timeIn
                        : null;

                    $timeOutValue = $timeOut !== ''
                        ? $timeOut
                        : null;

                    if ($attendanceId > 0) {

                        $stmt = $conn->prepare("
                            UPDATE attendance
                            SET
                                employee_id = ?,
                                attendance_date = ?,
                                time_in = ?,
                                time_out = ?,
                                attendance_status = ?,
                                late_minutes = ?,
                                undertime_minutes = ?,
                                total_hours = ?,
                                overtime_hours = ?,
                                remarks = ?
                            WHERE attendance_id = ?
                        ");

                        $stmt->bind_param(
                            'issssiidssi',
                            $employeeId,
                            $attendanceDate,
                            $timeInValue,
                            $timeOutValue,
                            $status,
                            $lateMinutes,
                            $undertimeMinutes,
                            $totalHours,
                            $overtimeHours,
                            $remarks,
                            $attendanceId
                        );

                    } else {

                        $stmt = $conn->prepare("
                            INSERT INTO attendance (
                                employee_id,
                                attendance_date,
                                time_in,
                                time_out,
                                attendance_status,
                                late_minutes,
                                undertime_minutes,
                                total_hours,
                                overtime_hours,
                                remarks,
                                recorded_by
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->bind_param(
                            'issssiidssi',
                            $employeeId,
                            $attendanceDate,
                            $timeInValue,
                            $timeOutValue,
                            $status,
                            $lateMinutes,
                            $undertimeMinutes,
                            $totalHours,
                            $overtimeHours,
                            $remarks,
                            $_SESSION['user_id']
                        );

                    }

                    if ($stmt->execute()) {

                        $savedId = $attendanceId > 0
                            ? $attendanceId
                            : $stmt->insert_id;

                        logActivity(
                            $_SESSION['user_id'],
                            $attendanceId > 0 ? 'UPDATE' : 'CREATE',
                            'Attendance',
                            $savedId,
                            $attendanceId > 0
                                ? 'Updated attendance record.'
                                : 'Created attendance record.'
                        );

                        $success = 'Attendance record saved successfully.';

                    } else {

                        $error = 'Unable to save attendance: ' .
                            $stmt->error;

                    }

                    $stmt->close();

                }

            }

        }

    }

}

/* =========================================
   EMPLOYEES
========================================= */

$employees = [];

$employeeQuery = $conn->query("
    SELECT employee_id, employee_code, first_name, middle_name, last_name, suffix
    FROM employees
    WHERE status = 'Active'
    ORDER BY last_name, first_name
");

if ($employeeQuery) {

    while ($row = $employeeQuery->fetch_assoc()) {
        $employees[] = $row;
    }

}

/* =========================================
   FILTERS
========================================= */

$search = trim($_GET['search'] ?? '');
$dateFilter = $_GET['date'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$where = [];
$params = [];
$types = '';

if ($search !== '') {

    $where[] = "(
        e.employee_code LIKE ?
        OR e.first_name LIKE ?
        OR e.last_name LIKE ?
    )";

    $searchTerm = "%{$search}%";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= 'sss';

}

if ($dateFilter !== '') {

    $where[] = "a.attendance_date = ?";

    $params[] = $dateFilter;
    $types .= 's';

}

if ($statusFilter !== '') {

    $where[] = "a.attendance_status = ?";

    $params[] = $statusFilter;
    $types .= 's';

}

$whereSQL = '';

if (!empty($where)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $where);
}

/* =========================================
   FETCH ATTENDANCE
========================================= */

$sql = "
    SELECT
        a.*,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix
    FROM attendance a
    INNER JOIN employees e
        ON a.employee_id = e.employee_id
    $whereSQL
    ORDER BY a.attendance_date DESC, e.last_name ASC
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

/* =========================================
   LAYOUT
========================================= */

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<div class="main-content">

    <?php include 'includes/navbar.php'; ?>

    <div class="content-area">

        <!-- PAGE HEADER -->

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">

            <div>

                <h3 class="page-title mb-1">
                    Attendance Monitoring
                </h3>

                <p class="text-muted mb-0">
                    Monitor and manage employee attendance records.
                </p>

            </div>

            <button
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#attendanceModal"
                onclick="prepareAddAttendance()"
            >

                <i class="bi bi-plus-circle me-1"></i>
                Record Attendance

            </button>

        </div>

        <!-- ALERTS -->

        <?php if ($success !== ''): ?>

            <div class="alert alert-success alert-dismissible fade show">

                <i class="bi bi-check-circle me-2"></i>

                <?= htmlspecialchars($success) ?>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                ></button>

            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="alert alert-danger alert-dismissible fade show">

                <i class="bi bi-exclamation-circle me-2"></i>

                <?= htmlspecialchars($error) ?>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                ></button>

            </div>

        <?php endif; ?>

        <!-- FILTERS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <form method="GET">

                    <div class="row g-3">

                        <div class="col-md-5">

                            <label class="form-label">
                                Search Employee
                            </label>

                            <input
                                type="text"
                                name="search"
                                class="form-control"
                                placeholder="Employee code or name"
                                value="<?= htmlspecialchars($search) ?>"
                            >

                        </div>

                        <div class="col-md-3">

                            <label class="form-label">
                                Attendance Date
                            </label>

                            <input
                                type="date"
                                name="date"
                                class="form-control"
                                value="<?= htmlspecialchars($dateFilter) ?>"
                            >

                        </div>

                        <div class="col-md-2">

                            <label class="form-label">
                                Status
                            </label>

                            <select
                                name="status"
                                class="form-select"
                            >

                                <option value="">
                                    All Status
                                </option>

                                <?php foreach (
                                    ['Present', 'Late', 'Absent', 'Incomplete', 'On Rest Day', 'Holiday']
                                    as $status
                                ): ?>

                                    <option
                                        value="<?= htmlspecialchars($status) ?>"
                                        <?= $statusFilter === $status ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($status) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-2 d-flex align-items-end">

                            <div class="d-flex gap-2 w-100">

                                <button class="btn btn-primary w-100">

                                    <i class="bi bi-search"></i>
                                    Filter

                                </button>

                                <a
                                    href="attendance.php"
                                    class="btn btn-outline-secondary"
                                >

                                    <i class="bi bi-arrow-counterclockwise"></i>

                                </a>

                            </div>

                        </div>

                    </div>

                </form>

            </div>

        </div>

        <!-- ATTENDANCE TABLE -->

        <div class="card border-0 shadow-sm">

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead>

                            <tr>

                                <th>Date</th>
                                <th>Employee</th>
                                <th>Time In</th>
                                <th>Time Out</th>
                                <th>Hours</th>
                                <th>Late</th>
                                <th>Undertime</th>
                                <th>Status</th>
                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($result->num_rows > 0): ?>

                                <?php while ($attendance = $result->fetch_assoc()): ?>

                                    <?php

                                    $fullName = trim(
                                        $attendance['first_name'] . ' ' .
                                        ($attendance['middle_name'] ?? '') . ' ' .
                                        $attendance['last_name'] . ' ' .
                                        ($attendance['suffix'] ?? '')
                                    );

                                    $statusClass = match (
                                        $attendance['attendance_status']
                                    ) {
                                        'Present' => 'success',
                                        'Late' => 'warning',
                                        'Absent' => 'danger',
                                        'Incomplete' => 'info',
                                        'On Rest Day' => 'secondary',
                                        'Holiday' => 'primary',
                                        default => 'secondary'
                                    };

                                    ?>

                                    <tr>

                                        <td>

                                            <?= date(
                                                'M d, Y',
                                                strtotime($attendance['attendance_date'])
                                            ) ?>

                                        </td>

                                        <td>

                                            <div class="fw-semibold">

                                                <?= htmlspecialchars($fullName) ?>

                                            </div>

                                            <small class="text-muted">

                                                <?= htmlspecialchars($attendance['employee_code']) ?>

                                            </small>

                                        </td>

                                        <td>

                                            <?= !empty($attendance['time_in'])
                                                ? date('h:i A', strtotime($attendance['time_in']))
                                                : '-' ?>

                                        </td>

                                        <td>

                                            <?= !empty($attendance['time_out'])
                                                ? date('h:i A', strtotime($attendance['time_out']))
                                                : '-' ?>

                                        </td>

                                        <td>

                                            <?= number_format(
                                                (float)$attendance['total_hours'],
                                                2
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= (int)$attendance['late_minutes'] ?> min

                                        </td>

                                        <td>

                                            <?= (int)$attendance['undertime_minutes'] ?> min

                                        </td>

                                        <td>

                                            <span class="badge text-bg-<?= $statusClass ?>">

                                                <?= htmlspecialchars($attendance['attendance_status']) ?>

                                            </span>

                                        </td>

                                        <td>

                                            <div class="d-flex gap-1">

                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-primary"
                                                    onclick='editAttendance(<?= json_encode($attendance, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#attendanceModal"
                                                >

                                                    <i class="bi bi-pencil"></i>

                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#deleteModal"
                                                    onclick="setDeleteId(<?= (int)$attendance['attendance_id'] ?>)"
                                                >

                                                    <i class="bi bi-trash"></i>

                                                </button>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="9" class="text-center py-5">

                                        <i class="bi bi-calendar-check fs-1 text-muted"></i>

                                        <p class="text-muted mt-2 mb-0">

                                            No attendance records found.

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

</div>

<!-- =========================================
     ATTENDANCE MODAL
========================================= -->

<div class="modal fade" id="attendanceModal" tabindex="-1">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="save"
                >

                <input
                    type="hidden"
                    name="attendance_id"
                    id="attendance_id"
                    value="0"
                >

                <div class="modal-header">

                    <h5 class="modal-title" id="attendanceModalTitle">

                        Record Attendance

                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>

                </div>

                <div class="modal-body">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Employee <span class="text-danger">*</span>
                            </label>

                            <select
                                name="employee_id"
                                id="employee_id"
                                class="form-select"
                                required
                            >

                                <option value="">
                                    Select Employee
                                </option>

                                <?php foreach ($employees as $employee): ?>

                                    <?php

                                    $employeeName = trim(
                                        $employee['first_name'] . ' ' .
                                        ($employee['middle_name'] ?? '') . ' ' .
                                        $employee['last_name'] . ' ' .
                                        ($employee['suffix'] ?? '')
                                    );

                                    ?>

                                    <option
                                        value="<?= (int)$employee['employee_id'] ?>"
                                    >

                                        <?= htmlspecialchars(
                                            $employee['employee_code'] .
                                            ' - ' .
                                            $employeeName
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Attendance Date <span class="text-danger">*</span>
                            </label>

                            <input
                                type="date"
                                name="attendance_date"
                                id="attendance_date"
                                class="form-control"
                                required
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Time In
                            </label>

                            <input
                                type="time"
                                name="time_in"
                                id="time_in"
                                class="form-control"
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Time Out
                            </label>

                            <input
                                type="time"
                                name="time_out"
                                id="time_out"
                                class="form-control"
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Attendance Status <span class="text-danger">*</span>
                            </label>

                            <select
                                name="attendance_status"
                                id="attendance_status"
                                class="form-select"
                                required
                            >

                                <option value="Present">
                                    Present
                                </option>

                                <option value="Late">
                                    Late
                                </option>

                                <option value="Absent">
                                    Absent
                                </option>

                                <option value="Incomplete">
                                    Incomplete
                                </option>

                                <option value="On Rest Day">
                                    On Rest Day
                                </option>

                                <option value="Holiday">
                                    Holiday
                                </option>

                            </select>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Remarks
                            </label>

                            <input
                                type="text"
                                name="remarks"
                                id="remarks"
                                class="form-control"
                                placeholder="Optional notes"
                            >

                        </div>

                    </div>

                    <div class="alert alert-info mt-3 mb-0">

                        <i class="bi bi-info-circle me-2"></i>

                        <small>

                            Calculations currently use a temporary standard
                            schedule of 8:00 AM–5:00 PM with a one-hour break.
                            Schedule-specific calculations will be implemented
                            in the Schedule Management phase.

                        </small>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal"
                    >

                        Cancel

                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >

                        <i class="bi bi-save me-1"></i>
                        Save Attendance

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- =========================================
     DELETE MODAL
========================================= -->

<div class="modal fade" id="deleteModal" tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="delete"
                >

                <input
                    type="hidden"
                    name="attendance_id"
                    id="delete_attendance_id"
                >

                <div class="modal-header">

                    <h5 class="modal-title">
                        Delete Attendance
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>

                </div>

                <div class="modal-body">

                    Are you sure you want to delete this attendance record?

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal"
                    >

                        Cancel

                    </button>

                    <button
                        type="submit"
                        class="btn btn-danger"
                    >

                        Delete Record

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- =========================================
     JAVASCRIPT
========================================= -->

<script>

function prepareAddAttendance() {

    document.getElementById('attendanceModalTitle').textContent =
        'Record Attendance';

    document.getElementById('attendance_id').value = 0;

    document.getElementById('employee_id').value = '';

    document.getElementById('attendance_date').value =
        new Date().toISOString().split('T')[0];

    document.getElementById('time_in').value = '';

    document.getElementById('time_out').value = '';

    document.getElementById('attendance_status').value = 'Present';

    document.getElementById('remarks').value = '';

}

function editAttendance(attendance) {

    document.getElementById('attendanceModalTitle').textContent =
        'Edit Attendance';

    document.getElementById('attendance_id').value =
        attendance.attendance_id;

    document.getElementById('employee_id').value =
        attendance.employee_id;

    document.getElementById('attendance_date').value =
        attendance.attendance_date;

    document.getElementById('time_in').value =
        attendance.time_in ? attendance.time_in.substring(0, 5) : '';

    document.getElementById('time_out').value =
        attendance.time_out ? attendance.time_out.substring(0, 5) : '';

    document.getElementById('attendance_status').value =
        attendance.attendance_status;

    document.getElementById('remarks').value =
        attendance.remarks || '';

}

function setDeleteId(id) {

    document.getElementById('delete_attendance_id').value = id;

}

</script>

<?php
$stmt->close();

include 'includes/footer.php';
?>

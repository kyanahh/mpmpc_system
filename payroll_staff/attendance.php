
<?php

require_once '../config/database.php';

/* =====================================================
   PAGE CONFIGURATION
===================================================== */

$pageTitle = 'Attendance Records';
$currentPage = 'attendance_payroll';

/* =====================================================
   FILTERS
===================================================== */

$search = trim($_GET['search'] ?? '');
$dateFilter = trim($_GET['date'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$searchEscaped = $conn->real_escape_string($search);
$dateEscaped = $conn->real_escape_string($dateFilter);
$statusEscaped = $conn->real_escape_string($statusFilter);

/* =====================================================
   ATTENDANCE QUERY
===================================================== */

$sql = "
    SELECT
        a.attendance_id,
        a.employee_id,
        a.attendance_date,
        a.time_in,
        a.time_out,
        a.attendance_status,
        a.late_minutes,
        a.undertime_minutes,
        a.total_hours,
        a.overtime_hours,
        a.remarks,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        d.department_name
    FROM attendance a
    INNER JOIN employees e
        ON a.employee_id = e.employee_id
    LEFT JOIN departments d
        ON e.department_id = d.department_id
    WHERE 1=1
";

/* SEARCH FILTER */

if ($search !== '') {
    $sql .= "
        AND (
            e.first_name LIKE '%$searchEscaped%'
            OR e.middle_name LIKE '%$searchEscaped%'
            OR e.last_name LIKE '%$searchEscaped%'
            OR e.employee_code LIKE '%$searchEscaped%'
        )
    ";
}

/* DATE FILTER */

if ($dateFilter !== '') {
    $sql .= " AND a.attendance_date = '$dateEscaped'";
}

/* STATUS FILTER */

if ($statusFilter !== '') {
    $sql .= " AND a.attendance_status = '$statusEscaped'";
}

/* SORT */

$sql .= "
    ORDER BY a.attendance_date DESC, e.last_name ASC
";

$result = $conn->query($sql);

/* =====================================================
   TOTAL RECORDS DISPLAYED
===================================================== */

$totalRecords = $result ? $result->num_rows : 0;

/* =====================================================
   REUSABLE LAYOUT
===================================================== */

require_once 'includes/layout_header.php';

?>

<!-- =====================================================
     PAGE HEADER
===================================================== -->

<div class="dashboard-welcome mb-4">

    <div>

        <h4 class="mb-1">
            Attendance Records
        </h4>

        <p class="mb-0">
            Review employee attendance records for payroll preparation.
        </p>

    </div>

</div>

<!-- =====================================================
     ATTENDANCE STATISTICS
===================================================== -->

<div class="row g-3 mb-4">

    <div class="col-md-6 col-xl-3">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>

                        <div class="payroll-stat-label">
                            Records Found
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format($totalRecords) ?>
                        </div>

                    </div>

                    <div class="payroll-stat-icon bg-primary-subtle text-primary">

                        <i class="bi bi-calendar-check"></i>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- =====================================================
     ATTENDANCE DIRECTORY
===================================================== -->

<div class="card payroll-workspace-card">

    <div class="card-header">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

            <div>

                <h5 class="fw-bold mb-1">

                    <i class="bi bi-calendar-check text-primary me-2"></i>
                    Attendance Directory

                </h5>

                <p class="text-muted mb-0">

                    Attendance information for payroll verification.

                </p>

            </div>

        </div>

    </div>

    <div class="card-body">

        <!-- FILTERS -->

        <form method="GET" class="mb-4">

            <div class="row g-3 align-items-end">

                <!-- SEARCH -->

                <div class="col-lg-4 col-md-6">

                    <label class="form-label fw-semibold">
                        Search Employee
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Employee name or ID..."
                        value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
                    >

                </div>

                <!-- DATE -->

                <div class="col-lg-3 col-md-6">

                    <label class="form-label fw-semibold">
                        Attendance Date
                    </label>

                    <input
                        type="date"
                        name="date"
                        class="form-control"
                        value="<?= htmlspecialchars($dateFilter, ENT_QUOTES, 'UTF-8') ?>"
                    >

                </div>

                <!-- STATUS -->

                <div class="col-lg-3 col-md-6">

                    <label class="form-label fw-semibold">
                        Attendance Status
                    </label>

                    <select name="status" class="form-select">

                        <option value="">
                            All Statuses
                        </option>

                        <option value="Present" <?= $statusFilter === 'Present' ? 'selected' : '' ?>>
                            Present
                        </option>

                        <option value="Late" <?= $statusFilter === 'Late' ? 'selected' : '' ?>>
                            Late
                        </option>

                        <option value="Absent" <?= $statusFilter === 'Absent' ? 'selected' : '' ?>>
                            Absent
                        </option>

                        <option value="Half Day" <?= $statusFilter === 'Half Day' ? 'selected' : '' ?>>
                            Half Day
                        </option>

                    </select>

                </div>

                <!-- ACTIONS -->

                <div class="col-lg-2 col-md-6">

                    <div class="d-flex gap-2">

                        <button
                            type="submit"
                            class="btn btn-primary flex-grow-1"
                        >

                            <i class="bi bi-search me-1"></i>
                            Filter

                        </button>

                        <a
                            href="attendance.php"
                            class="btn btn-outline-secondary"
                            title="Reset Filters"
                        >

                            <i class="bi bi-arrow-counterclockwise"></i>

                        </a>

                    </div>

                </div>

            </div>

        </form>

        <!-- TABLE -->

        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>

                    <tr>

                        <th>Employee</th>
                        <th>Department</th>
                        <th>Date</th>
                        <th>Time In</th>
                        <th>Time Out</th>
                        <th>Total Hours</th>
                        <th>Late</th>
                        <th>Undertime</th>
                        <th>Status</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if ($result && $result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <?php

                            $fullName = trim(
                                $row['first_name'] . ' ' .
                                (!empty($row['middle_name']) ? $row['middle_name'] . ' ' : '') .
                                $row['last_name']
                            );

                            $status = $row['attendance_status'] ?? '';

                            $badgeClass = 'bg-secondary';

                            if ($status === 'Present') {
                                $badgeClass = 'bg-success';
                            } elseif ($status === 'Late') {
                                $badgeClass = 'bg-warning text-dark';
                            } elseif ($status === 'Absent') {
                                $badgeClass = 'bg-danger';
                            } elseif ($status === 'Half Day') {
                                $badgeClass = 'bg-info text-dark';
                            }

                            ?>

                            <tr>

                                <!-- EMPLOYEE -->

                                <td>

                                    <div class="fw-semibold">

                                        <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>

                                    </div>

                                    <small class="text-muted">

                                        <?= htmlspecialchars($row['employee_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>

                                    </small>

                                </td>

                                <!-- DEPARTMENT -->

                                <td>

                                    <?= htmlspecialchars(
                                        $row['department_name'] ?? 'N/A',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                </td>

                                <!-- DATE -->

                                <td>

                                    <?= !empty($row['attendance_date'])
                                        ? date('M d, Y', strtotime($row['attendance_date']))
                                        : 'N/A' ?>

                                </td>

                                <!-- TIME IN -->

                                <td>

                                    <?= !empty($row['time_in'])
                                        ? date('h:i A', strtotime($row['time_in']))
                                        : '--' ?>

                                </td>

                                <!-- TIME OUT -->

                                <td>

                                    <?= !empty($row['time_out'])
                                        ? date('h:i A', strtotime($row['time_out']))
                                        : '--' ?>

                                </td>

                                <!-- TOTAL HOURS -->

                                <td>

                                    <?= number_format((float)($row['total_hours'] ?? 0), 2) ?>

                                    <small class="text-muted">hrs</small>

                                </td>

                                <!-- LATE -->

                                <td>

                                    <?= number_format((int)($row['late_minutes'] ?? 0)) ?>

                                    <small class="text-muted">min</small>

                                </td>

                                <!-- UNDERTIME -->

                                <td>

                                    <?= number_format((int)($row['undertime_minutes'] ?? 0)) ?>

                                    <small class="text-muted">min</small>

                                </td>

                                <!-- STATUS -->

                                <td>

                                    <span class="badge <?= $badgeClass ?>">

                                        <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="9" class="text-center py-5">

                                <div class="mb-2">

                                    <i class="bi bi-calendar-x text-muted" style="font-size: 2rem;"></i>

                                </div>

                                <h6 class="fw-bold">
                                    No Attendance Records Found
                                </h6>

                                <p class="text-muted mb-0">
                                    Try changing your search or filter criteria.
                                </p>

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<!-- =====================================================
     READ-ONLY NOTICE
===================================================== -->

<div class="payroll-role-info mt-4">

    <h6 class="fw-bold mb-2">

        <i class="bi bi-shield-lock text-primary me-2"></i>
        Read-Only Attendance Access

    </h6>

    <p class="text-muted mb-0">

        Payroll Staff may review employee attendance records for payroll preparation.
        Attendance editing, deletion, and administrative attendance management
        are restricted to authorized administrators.

    </p>

</div>

<!-- =====================================================
     REUSABLE LAYOUT FOOTER
===================================================== -->

<?php require_once 'includes/layout_footer.php'; ?>

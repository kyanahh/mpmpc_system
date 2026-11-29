
<?php

require_once '../config/database.php';

/* =====================================================
   PAGE CONFIGURATION
===================================================== */

$pageTitle = 'Payroll Periods';
$currentPage = 'payroll_periods_payroll';

/* =====================================================
   FILTERS
===================================================== */

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$searchEscaped = $conn->real_escape_string($search);
$statusEscaped = $conn->real_escape_string($statusFilter);

/* =====================================================
   PAYROLL PERIOD QUERY
===================================================== */

$sql = "
    SELECT
        payroll_period_id,
        period_name,
        start_date,
        end_date,
        payment_date,
        payroll_status,
        created_at
    FROM payroll_periods
    WHERE 1=1
";

/* SEARCH */

if ($search !== '') {
    $sql .= "
        AND period_name LIKE '%$searchEscaped%'
    ";
}

/* STATUS FILTER */

if ($statusFilter !== '') {
    $sql .= "
        AND payroll_status = '$statusEscaped'
    ";
}

/* SORT */

$sql .= "
    ORDER BY start_date DESC
";

$result = $conn->query($sql);

/* =====================================================
   SUMMARY COUNTS
===================================================== */

$summaryQuery = "
    SELECT
        COUNT(*) AS total_periods,
        SUM(CASE WHEN payroll_status = 'Draft' THEN 1 ELSE 0 END) AS draft_periods,
        SUM(CASE WHEN payroll_status = 'Processing' THEN 1 ELSE 0 END) AS processing_periods,
        SUM(CASE WHEN payroll_status = 'Completed' THEN 1 ELSE 0 END) AS completed_periods,
        SUM(CASE WHEN payroll_status = 'Released' THEN 1 ELSE 0 END) AS released_periods
    FROM payroll_periods
";

$summaryResult = $conn->query($summaryQuery);

$summary = [
    'total_periods' => 0,
    'draft_periods' => 0,
    'processing_periods' => 0,
    'completed_periods' => 0,
    'released_periods' => 0
];

if ($summaryResult) {
    $summary = $summaryResult->fetch_assoc();
}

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
            Payroll Periods
        </h4>

        <p class="mb-0">
            Review payroll schedules and monitor payroll period status.
        </p>

    </div>

</div>


<!-- =====================================================
     SUMMARY CARDS
===================================================== -->

<div class="row g-3 mb-4">

    <!-- TOTAL -->

    <div class="col-md-6 col-xl">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>

                        <div class="payroll-stat-label">
                            Total Periods
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format((int)$summary['total_periods']) ?>
                        </div>

                    </div>

                    <div class="payroll-stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-calendar-range"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- DRAFT -->

    <div class="col-md-6 col-xl">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>

                        <div class="payroll-stat-label">
                            Draft
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format((int)$summary['draft_periods']) ?>
                        </div>

                    </div>

                    <div class="payroll-stat-icon bg-secondary-subtle text-secondary">
                        <i class="bi bi-file-earmark"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- PROCESSING -->

    <div class="col-md-6 col-xl">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>

                        <div class="payroll-stat-label">
                            Processing
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format((int)$summary['processing_periods']) ?>
                        </div>

                    </div>

                    <div class="payroll-stat-icon bg-info-subtle text-info">
                        <i class="bi bi-arrow-repeat"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- COMPLETED -->

    <div class="col-md-6 col-xl">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>

                        <div class="payroll-stat-label">
                            Completed
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format((int)$summary['completed_periods']) ?>
                        </div>

                    </div>

                    <div class="payroll-stat-icon bg-success-subtle text-success">
                        <i class="bi bi-check-circle"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- RELEASED -->

    <div class="col-md-6 col-xl">

        <div class="card payroll-stat-card h-100">

            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center">

                    <div>

                        <div class="payroll-stat-label">
                            Released
                        </div>

                        <div class="payroll-stat-number">
                            <?= number_format((int)$summary['released_periods']) ?>
                        </div>

                    </div>

                    <div class="payroll-stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-send-check"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- =====================================================
     PAYROLL PERIOD DIRECTORY
===================================================== -->

<div class="card payroll-workspace-card">

    <div class="card-header">

        <div>

            <h5 class="fw-bold mb-1">

                <i class="bi bi-calendar-range text-primary me-2"></i>
                Payroll Period Directory

            </h5>

            <p class="text-muted mb-0">

                View payroll schedules and their processing status.

            </p>

        </div>

    </div>

    <div class="card-body">

        <!-- FILTERS -->

        <form method="GET" class="mb-4">

            <div class="row g-3 align-items-end">

                <!-- SEARCH -->

                <div class="col-lg-5 col-md-6">

                    <label class="form-label fw-semibold">
                        Search Payroll Period
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search period name..."
                        value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
                    >

                </div>

                <!-- STATUS -->

                <div class="col-lg-4 col-md-6">

                    <label class="form-label fw-semibold">
                        Payroll Status
                    </label>

                    <select name="status" class="form-select">

                        <option value="">
                            All Statuses
                        </option>

                        <option value="Draft" <?= $statusFilter === 'Draft' ? 'selected' : '' ?>>
                            Draft
                        </option>

                        <option value="Processing" <?= $statusFilter === 'Processing' ? 'selected' : '' ?>>
                            Processing
                        </option>

                        <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>
                            Completed
                        </option>

                        <option value="Released" <?= $statusFilter === 'Released' ? 'selected' : '' ?>>
                            Released
                        </option>

                    </select>

                </div>

                <!-- BUTTONS -->

                <div class="col-lg-3 col-md-12">

                    <div class="d-flex gap-2">

                        <button
                            type="submit"
                            class="btn btn-primary flex-grow-1"
                        >

                            <i class="bi bi-search me-1"></i>
                            Filter

                        </button>

                        <a
                            href="payroll_periods.php"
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

                        <th>Payroll Period</th>
                        <th>Period Start</th>
                        <th>Period End</th>
                        <th>Payment Date</th>
                        <th>Status</th>
                        <th>Created</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if ($result && $result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <?php

                            $status = $row['payroll_status'] ?? '';

                            $badgeClass = 'bg-secondary';

                            switch ($status) {

                                case 'Draft':
                                    $badgeClass = 'bg-secondary';
                                    break;

                                case 'Processing':
                                    $badgeClass = 'bg-info text-dark';
                                    break;

                                case 'Completed':
                                    $badgeClass = 'bg-success';
                                    break;

                                case 'Released':
                                    $badgeClass = 'bg-primary';
                                    break;

                            }

                            ?>

                            <tr>

                                <!-- PERIOD NAME -->

                                <td>

                                    <div class="fw-semibold">

                                        <?= htmlspecialchars(
                                            $row['period_name'] ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>

                                    </div>

                                    <small class="text-muted">

                                        Period #<?= (int)$row['payroll_period_id'] ?>

                                    </small>

                                </td>

                                <!-- START DATE -->

                                <td>

                                    <?= !empty($row['start_date'])
                                        ? date('M d, Y', strtotime($row['start_date']))
                                        : 'N/A' ?>

                                </td>

                                <!-- END DATE -->

                                <td>

                                    <?= !empty($row['end_date'])
                                        ? date('M d, Y', strtotime($row['end_date']))
                                        : 'N/A' ?>

                                </td>

                                <!-- PAYMENT DATE -->

                                <td>

                                    <?= !empty($row['payment_date'])
                                        ? date('M d, Y', strtotime($row['payment_date']))
                                        : 'Not Set' ?>

                                </td>

                                <!-- STATUS -->

                                <td>

                                    <span class="badge <?= $badgeClass ?>">

                                        <?= htmlspecialchars(
                                            $status,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>

                                    </span>

                                </td>

                                <!-- CREATED DATE -->

                                <td>

                                    <?= !empty($row['created_at'])
                                        ? date('M d, Y', strtotime($row['created_at']))
                                        : 'N/A' ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="text-center py-5">

                                <div class="mb-2">

                                    <i
                                        class="bi bi-calendar-x text-muted"
                                        style="font-size: 2rem;"
                                    ></i>

                                </div>

                                <h6 class="fw-bold">
                                    No Payroll Periods Found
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
     ROLE INFORMATION
===================================================== -->

<div class="payroll-role-info mt-4">

    <h6 class="fw-bold mb-2">

        <i class="bi bi-shield-lock text-primary me-2"></i>
        Payroll Period Access

    </h6>

    <p class="text-muted mb-0">

        Payroll Staff can review payroll periods, schedules, and their current status.
        Creating, editing, deleting, or changing payroll period statuses
        remains restricted to authorized administrators.

    </p>

</div>

<!-- =====================================================
     LAYOUT FOOTER
===================================================== -->

<?php require_once 'includes/layout_footer.php'; ?>

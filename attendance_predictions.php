<?php

require_once 'includes/auth.php';

requireRole(['Administrator', 'Payroll Staff']);

$pageTitle = 'Attendance Prediction';
$currentPage = 'attendance_predictions';
$basePath = '';

date_default_timezone_set('Asia/Manila');

/* =========================================================
   CSRF TOKEN
========================================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/* =========================================================
   SELECT DATE
========================================================= */

$selectedDate = $_GET['date'] ?? date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

/* =========================================================
   SUMMARY COUNTS
========================================================= */

$totalPredictions = 0;
$flaggedCount = 0;
$notFlaggedCount = 0;
$averageProbability = 0;

/* =========================================================
   SUMMARY QUERY
========================================================= */

$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_predictions,

        SUM(
            CASE
                WHEN prediction_status = 'Flagged'
                THEN 1
                ELSE 0
            END
        ) AS flagged_count,

        SUM(
            CASE
                WHEN prediction_status = 'Not Flagged'
                THEN 1
                ELSE 0
            END
        ) AS not_flagged_count,

        AVG(absence_probability) AS average_probability

    FROM attendance_predictions

    WHERE prediction_date = ?
");

$stmt->bind_param('s', $selectedDate);
$stmt->execute();

$summary = $stmt->get_result()->fetch_assoc();

$totalPredictions = (int)($summary['total_predictions'] ?? 0);
$flaggedCount = (int)($summary['flagged_count'] ?? 0);
$notFlaggedCount = (int)($summary['not_flagged_count'] ?? 0);
$averageProbability = (float)($summary['average_probability'] ?? 0);

$stmt->close();

/* =========================================================
   FETCH PREDICTIONS
========================================================= */

$predictions = [];

$stmt = $conn->prepare("
    SELECT
        ap.prediction_id,
        ap.employee_id,
        ap.prediction_date,
        ap.absence_probability,
        ap.threshold_value,
        ap.prediction_status,
        ap.model_name,
        ap.generated_at,

        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.suffix,
        e.position,

        COALESCE(d.department_name, 'Unassigned')
            AS department_name

    FROM attendance_predictions ap

    INNER JOIN employees e
        ON e.employee_id = ap.employee_id

    LEFT JOIN departments d
        ON d.department_id = e.department_id

    WHERE ap.prediction_date = ?

    ORDER BY
        ap.absence_probability DESC,
        e.last_name ASC

");

$stmt->bind_param('s', $selectedDate);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $predictions[] = $row;
}

$stmt->close();

/* =========================================================
   EMPLOYEE NAME
========================================================= */

function predictionEmployeeName($row)
{
    $name = $row['first_name'] . ' ';

    if (!empty($row['middle_name'])) {
        $name .= $row['middle_name'] . ' ';
    }

    $name .= $row['last_name'];

    if (!empty($row['suffix'])) {
        $name .= ' ' . $row['suffix'];
    }

    return trim($name);
}

?>

<?php require_once 'includes/header.php'; ?>

<?php require_once 'includes/sidebar.php'; ?>

<div class="main-content">

    <?php require_once 'includes/navbar.php'; ?>

    <div class="content-area">

    <?php

        $predictionSuccess = $_SESSION['prediction_success'] ?? '';
        $predictionError = $_SESSION['prediction_error'] ?? '';

        unset(
            $_SESSION['prediction_success'],
            $_SESSION['prediction_error']
        );

        ?>

        <?php if ($predictionSuccess !== ''): ?>

            <div class="alert alert-success alert-dismissible fade show"
                role="alert">

                <i class="bi bi-check-circle me-2"></i>

                <?= htmlspecialchars($predictionSuccess) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">

                </button>

            </div>

        <?php endif; ?>

        <?php if ($predictionError !== ''): ?>

            <div class="alert alert-danger alert-dismissible fade show"
                role="alert">

                <i class="bi bi-exclamation-triangle me-2"></i>

                <?= htmlspecialchars($predictionError) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">

                </button>

            </div>

        <?php endif; ?>

        <!-- =================================================
            PAGE HEADER
        ================================================== -->

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <div>

                <h4 class="fw-bold mb-1">

                    <i class="bi bi-robot text-primary me-2"></i>
                    Attendance Prediction

                </h4>

                <p class="text-muted mb-0">

                    AI-powered attendance forecasting using
                    historical employee attendance patterns.

                </p>

            </div>

            <div>

                <form method="POST"
                    action="ml/generate_predictions_action.php"
                    id="generatePredictionForm">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($csrfToken) ?>">

                    <input type="hidden"
                        name="prediction_date"
                        value="<?= htmlspecialchars($selectedDate) ?>">

                    <button type="button"
                            class="btn btn-primary"
                            data-bs-toggle="modal"
                            data-bs-target="#generatePredictionModal">

                        <i class="bi bi-cpu me-2"></i>
                        Generate Predictions

                    </button>

                </form>

            </div>

        </div>

        <!-- =================================================
             DATE FILTER
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <form method="GET"
                      class="row g-3 align-items-end">

                    <div class="col-md-4">

                        <label class="form-label fw-semibold">

                            Prediction Date

                        </label>

                        <input type="date"
                               name="date"
                               class="form-control"
                               value="<?= htmlspecialchars($selectedDate) ?>"
                               required>

                    </div>

                    <div class="col-md-auto">

                        <button type="submit"
                                class="btn btn-primary">

                            <i class="bi bi-search me-1"></i>
                            View Predictions

                        </button>

                    </div>

                </form>

            </div>

        </div>

        <!-- =================================================
             SUMMARY CARDS
        ================================================== -->

        <div class="row g-3 mb-4">

            <!-- TOTAL -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">

                                    Total Predictions

                                </p>

                                <h3 class="fw-bold mb-0">

                                    <?= number_format($totalPredictions) ?>

                                </h3>

                            </div>

                            <div class="text-primary fs-3">

                                <i class="bi bi-people"></i>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- FLAGGED -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">

                                    Flagged

                                </p>

                                <h3 class="fw-bold text-danger mb-0">

                                    <?= number_format($flaggedCount) ?>

                                </h3>

                            </div>

                            <div class="text-danger fs-3">

                                <i class="bi bi-exclamation-triangle"></i>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- NOT FLAGGED -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">

                                    Not Flagged

                                </p>

                                <h3 class="fw-bold text-success mb-0">

                                    <?= number_format($notFlaggedCount) ?>

                                </h3>

                            </div>

                            <div class="text-success fs-3">

                                <i class="bi bi-check-circle"></i>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- AVERAGE -->

            <div class="col-sm-6 col-xl-3">

                <div class="card stat-card shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div>

                                <p class="text-muted mb-1">

                                    Average Probability

                                </p>

                                <h3 class="fw-bold mb-0">

                                    <?= number_format(
                                        $averageProbability * 100,
                                        2
                                    ) ?>%

                                </h3>

                            </div>

                            <div class="text-info fs-3">

                                <i class="bi bi-graph-up"></i>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- =================================================
             PREDICTION RESULTS
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                    <div>

                        <h5 class="fw-bold mb-1">

                            <i class="bi bi-table text-primary me-2"></i>
                            Prediction Results

                        </h5>

                        <small class="text-muted">

                            <?= date(
                                'F d, Y',
                                strtotime($selectedDate)
                            ) ?>

                        </small>

                    </div>

                </div>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Employee</th>
                                <th>Department</th>
                                <th>Position</th>
                                <th>Probability</th>
                                <th>Threshold</th>
                                <th>Status</th>
                                <th>Model</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (!empty($predictions)): ?>

                                <?php foreach ($predictions as $row): ?>

                                    <?php

                                    $probability =
                                        (float)$row['absence_probability'];

                                    $percentage =
                                        $probability * 100;

                                    ?>

                                    <tr>

                                        <!-- EMPLOYEE -->

                                        <td>

                                            <div class="fw-semibold">

                                                <?= htmlspecialchars(
                                                    predictionEmployeeName($row)
                                                ) ?>

                                            </div>

                                            <small class="text-muted">

                                                <?= htmlspecialchars(
                                                    $row['employee_code']
                                                ) ?>

                                            </small>

                                        </td>

                                        <!-- DEPARTMENT -->

                                        <td>

                                            <?= htmlspecialchars(
                                                $row['department_name']
                                            ) ?>

                                        </td>

                                        <!-- POSITION -->

                                        <td>

                                            <?= htmlspecialchars(
                                                $row['position'] ?? 'N/A'
                                            ) ?>

                                        </td>

                                        <!-- PROBABILITY -->

                                        <td>

                                            <div class="fw-semibold">

                                                <?= number_format(
                                                    $percentage,
                                                    2
                                                ) ?>%

                                            </div>

                                            <div class="progress mt-1"
                                                 style="height: 6px;">

                                                <div class="progress-bar
                                                    <?= $percentage >= 15
                                                        ? 'bg-danger'
                                                        : 'bg-primary'
                                                    ?>"

                                                    role="progressbar"

                                                    style="width: <?= min(
                                                        100,
                                                        max(0, $percentage)
                                                    ) ?>%;">

                                                </div>

                                            </div>

                                        </td>

                                        <!-- THRESHOLD -->

                                        <td>

                                            <?= number_format(
                                                (float)$row['threshold_value'] * 100,
                                                2
                                            ) ?>%

                                        </td>

                                        <!-- STATUS -->

                                        <td>

                                            <?php if (
                                                $row['prediction_status']
                                                === 'Flagged'
                                            ): ?>

                                                <span class="badge bg-danger">

                                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                                    Flagged

                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-success">

                                                    <i class="bi bi-check-circle me-1"></i>
                                                    Not Flagged

                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <!-- MODEL -->

                                        <td>

                                            <span class="badge bg-secondary">

                                                <?= htmlspecialchars(
                                                    $row['model_name']
                                                ) ?>

                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="7"
                                        class="text-center text-muted py-5">

                                        <i class="bi bi-robot fs-1 d-block mb-3"></i>

                                        <h6 class="fw-semibold">

                                            No Predictions Found

                                        </h6>

                                        <p class="mb-0">

                                            No saved attendance predictions
                                            are available for this date.

                                        </p>

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <!-- =================================================
             MODEL INFORMATION
        ================================================== -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <h5 class="fw-bold mb-3">

                    <i class="bi bi-info-circle text-primary me-2"></i>
                    Model Information

                </h5>

                <div class="row g-3">

                    <div class="col-md-4">

                        <div class="border rounded p-3 h-100">

                            <small class="text-muted d-block mb-1">

                                Machine Learning Model

                            </small>

                            <h6 class="fw-bold mb-0">

                                Random Forest

                            </h6>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded p-3 h-100">

                            <small class="text-muted d-block mb-1">

                                Experimental Threshold

                            </small>

                            <h6 class="fw-bold mb-0">

                                15%

                            </h6>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded p-3 h-100">

                            <small class="text-muted d-block mb-1">

                                Prediction Type

                            </small>

                            <h6 class="fw-bold mb-0">

                                Absence Risk Forecast

                            </h6>

                        </div>

                    </div>

                </div>

                <div class="alert alert-warning mt-3 mb-0">

                    <i class="bi bi-exclamation-circle me-2"></i>

                    <strong>Experimental decision-support tool:</strong>
                    these predictions estimate patterns based on historical
                    attendance data. They do not determine whether an employee
                    will be absent and should not be used as the sole basis
                    for disciplinary or employment decisions.

                </div>

            </div>

        </div>

    </div>

</div>

<!-- =================================================
     GENERATE PREDICTIONS CONFIRMATION MODAL
================================================== -->

<div class="modal fade"
     id="generatePredictionModal"
     tabindex="-1"
     aria-labelledby="generatePredictionModalLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content border-0 shadow">

            <!-- HEADER -->
            <div class="modal-header">

                <h5 class="modal-title fw-bold"
                    id="generatePredictionModalLabel">

                    <i class="bi bi-robot text-primary me-2"></i>
                    Generate Attendance Predictions

                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close">

                </button>

            </div>

            <!-- BODY -->
            <div class="modal-body">

                <div class="text-center mb-3">

                    <i class="bi bi-cpu text-primary"
                       style="font-size: 3rem;">

                    </i>

                </div>

                <p class="text-center mb-3">

                    Are you sure you want to generate
                    attendance predictions for the selected date?

                </p>

                <div class="alert alert-light border mb-0">

                    <div class="d-flex align-items-center">

                        <i class="bi bi-calendar-event text-primary me-3 fs-4"></i>

                        <div>

                            <small class="text-muted d-block">
                                Prediction Date
                            </small>

                            <strong>
                                <?= date(
                                    'F d, Y',
                                    strtotime($selectedDate)
                                ) ?>
                            </strong>

                        </div>

                    </div>

                </div>

                <small class="text-muted d-block mt-3">

                    The system will analyze historical attendance
                    records and generate absence-risk predictions
                    for employees scheduled on this date.

                </small>

            </div>

            <!-- FOOTER -->
            <div class="modal-footer">

                <button type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal">

                    <i class="bi bi-x-circle me-1"></i>
                    Cancel

                </button>

                <button type="submit"
                        form="generatePredictionForm"
                        class="btn btn-primary">

                    <i class="bi bi-cpu me-2"></i>
                    Confirm Generation

                </button>

            </div>

        </div>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>
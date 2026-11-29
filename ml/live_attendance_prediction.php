
<?php
/**
 * MPMPC LIVE ATTENDANCE PREDICTION
 * --------------------------------
 * Generates live attendance predictions using:
 * - Existing MySQL attendance records
 * - Existing employee schedule assignments
 * - Existing Random Forest training dataset
 *
 * CLI testing version. Does not save predictions to DB.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is currently CLI-only.\n");
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Rubix\ML\Classifiers\RandomForest;
use Rubix\ML\Classifiers\ClassificationTree;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Datasets\Unlabeled;

// --------------------------------------------------
// CONFIGURATION
// --------------------------------------------------

$datasetFile = __DIR__ . '/attendance_training_dataset.csv';

$threshold = 0.15;

// Optional target date from command line.
// Example:
// php ml\live_attendance_prediction.php 2026-11-30

$targetDate = $argv[1] ?? date('Y-m-d', strtotime('+1 day'));

$dateObject = DateTime::createFromFormat('Y-m-d', $targetDate);

if (!$dateObject || $dateObject->format('Y-m-d') !== $targetDate) {
    exit("Invalid target date. Use YYYY-MM-DD.\n");
}

$targetWeekday = date('l', strtotime($targetDate));
$targetMonth = (int) date('n', strtotime($targetDate));

// --------------------------------------------------
// FEATURE DEFINITIONS
// --------------------------------------------------

$categoricalFields = [
    'department_id',
    'employment_type',
    'weekday',
    'previous_status'
];

$numericFields = [
    'month',

    'history_records_7d',
    'history_present_7d',
    'history_late_7d',
    'history_absent_7d',

    'history_records_30d',
    'history_present_30d',
    'history_late_30d',
    'history_absent_30d',

    'history_records_90d',
    'history_present_90d',
    'history_late_90d',
    'history_absent_90d',

    'attendance_rate_30d',
    'attendance_rate_90d',

    'history_late_minutes_30d',
    'history_undertime_minutes_30d',

    'consecutive_absences'
];

// --------------------------------------------------
// LOAD TRAINING CSV
// --------------------------------------------------

if (!file_exists($datasetFile)) {
    exit("Training dataset not found.\n");
}

$handle = fopen($datasetFile, 'r');

if (!$handle) {
    exit("Unable to open training dataset.\n");
}

$headers = fgetcsv($handle);
$allRows = [];

while (($data = fgetcsv($handle)) !== false) {

    if (count($data) !== count($headers)) {
        continue;
    }

    $row = array_combine($headers, $data);

    if ($row) {
        $allRows[] = $row;
    }
}

fclose($handle);

if (empty($allRows)) {
    exit("Training dataset is empty.\n");
}

// --------------------------------------------------
// FILTER TRAINING DATA BEFORE TARGET DATE
// --------------------------------------------------

$trainingRows = [];

foreach ($allRows as $row) {

    if (
        isset($row['attendance_date']) &&
        $row['attendance_date'] < $targetDate
    ) {
        $trainingRows[] = $row;
    }
}

if (count($trainingRows) < 20) {
    exit(
        "Not enough historical training records before " .
        "{$targetDate}.\n"
    );
}

$trainingLabelsCheck = array_unique(
    array_map(
        function ($row) {
            return (int) $row['target_absent'];
        },
        $trainingRows
    )
);

if (count($trainingLabelsCheck) < 2) {
    exit(
        "Training records before the target date must " .
        "contain both classes (absent and non-absent).\n"
    );
}

// --------------------------------------------------
// CATEGORY MAPS
// --------------------------------------------------

// Category maps are built using the complete CSV so that
// feature positions remain consistent with the dataset.

$categoryMaps = [];

foreach ($categoricalFields as $field) {

    $values = [];

    foreach ($allRows as $row) {
        $values[] = (string) ($row[$field] ?? '');
    }

    $values = array_values(array_unique($values));

    sort($values);

    $categoryMaps[$field] = $values;
}

// --------------------------------------------------
// FEATURE ENCODING
// --------------------------------------------------

function encodeSample(
    $row,
    $categoricalFields,
    $numericFields,
    $categoryMaps
) {
    $sample = [];

    foreach ($numericFields as $field) {
        $sample[] = (float) ($row[$field] ?? 0);
    }

    foreach ($categoricalFields as $field) {

        $categories = $categoryMaps[$field] ?? [];

        foreach ($categories as $category) {

            $sample[] = (
                (string) ($row[$field] ?? '') ===
                (string) $category
            ) ? 1 : 0;
        }
    }

    return $sample;
}

// --------------------------------------------------
// TRAIN RANDOM FOREST
// --------------------------------------------------

$trainingSamples = [];
$trainingLabels = [];

foreach ($trainingRows as $row) {

    $trainingSamples[] = encodeSample(
        $row,
        $categoricalFields,
        $numericFields,
        $categoryMaps
    );

    $trainingLabels[] = (int) $row['target_absent'];
}

$forest = new RandomForest(
    new ClassificationTree(10),
    100,
    0.1,
    false
);

$forest->train(
    new Labeled(
        $trainingSamples,
        $trainingLabels
    )
);

// --------------------------------------------------
// SCHEDULED EMPLOYEES
// --------------------------------------------------

$sqlEmployees = "
    SELECT DISTINCT
        e.employee_id,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.department_id,
        e.employment_type,
        esa.schedule_id,
        ws.schedule_name,
        ws.days_of_week

    FROM employees e

    INNER JOIN employee_schedule_assignments esa
        ON esa.employee_id = e.employee_id

    INNER JOIN work_schedules ws
        ON ws.schedule_id = esa.schedule_id

    WHERE e.status = 'Active'
      AND ws.status = 'Active'
      AND esa.effective_from <= ?
      AND (
          esa.effective_until IS NULL
          OR esa.effective_until >= ?
      )

    ORDER BY e.employee_code
";

$stmtEmployees = $conn->prepare($sqlEmployees);

$stmtEmployees->bind_param(
    'ss',
    $targetDate,
    $targetDate
);

$stmtEmployees->execute();

$employeeResult = $stmtEmployees->get_result();

$employees = [];

while ($employee = $employeeResult->fetch_assoc()) {

    $scheduledDays = array_map(
        'trim',
        explode(',', (string) $employee['days_of_week'])
    );

    if (
        in_array(
            $targetWeekday,
            $scheduledDays,
            true
        )
    ) {
        $employees[] = $employee;
    }
}

$stmtEmployees->close();

// --------------------------------------------------
// HISTORY QUERY
// --------------------------------------------------

$sqlHistory = "
    SELECT
        a.attendance_date,
        a.attendance_status,
        a.late_minutes,
        a.undertime_minutes

    FROM attendance a

    INNER JOIN employee_schedule_assignments esa
        ON esa.employee_id = a.employee_id
        AND a.attendance_date >= esa.effective_from
        AND (
            esa.effective_until IS NULL
            OR a.attendance_date <= esa.effective_until
        )

    INNER JOIN work_schedules ws
        ON ws.schedule_id = esa.schedule_id

    WHERE a.employee_id = ?
      AND a.attendance_date < ?
      AND a.attendance_status IN (
          'Present',
          'Late',
          'Absent'
      )
      AND ws.status = 'Active'

    ORDER BY
        a.attendance_date DESC,
        a.attendance_id DESC
";

$stmtHistory = $conn->prepare($sqlHistory);

// --------------------------------------------------
// DAYS BETWEEN
// --------------------------------------------------

function daysBetween($earlierDate, $laterDate)
{
    $earlier = new DateTime($earlierDate);
    $later = new DateTime($laterDate);

    return (int) $earlier->diff($later)->days;
}

// --------------------------------------------------
// CALCULATE HISTORY FEATURES
// --------------------------------------------------

function calculateHistoryFeatures(
    $historyRecords,
    $targetDate
) {

    $history7 = [];
    $history30 = [];
    $history90 = [];

    foreach ($historyRecords as $record) {

        // Strictly exclude target date and future dates.
        if ($record['attendance_date'] >= $targetDate) {
            continue;
        }

        $daysAgo = daysBetween(
            $record['attendance_date'],
            $targetDate
        );

        if ($daysAgo <= 7) {
            $history7[] = $record;
        }

        if ($daysAgo <= 30) {
            $history30[] = $record;
        }

        if ($daysAgo <= 90) {
            $history90[] = $record;
        }
    }

    $countStatus = function ($records, $status) {

        return count(
            array_filter(
                $records,
                function ($record) use ($status) {
                    return $record['attendance_status'] === $status;
                }
            )
        );
    };

    $present7 = $countStatus($history7, 'Present');
    $late7 = $countStatus($history7, 'Late');
    $absent7 = $countStatus($history7, 'Absent');

    $present30 = $countStatus($history30, 'Present');
    $late30 = $countStatus($history30, 'Late');
    $absent30 = $countStatus($history30, 'Absent');

    $present90 = $countStatus($history90, 'Present');
    $late90 = $countStatus($history90, 'Late');
    $absent90 = $countStatus($history90, 'Absent');

    $records7 = count($history7);
    $records30 = count($history30);
    $records90 = count($history90);

    $attendanceRate30 = $records30 > 0
        ? ($present30 + $late30) / $records30
        : 0;

    $attendanceRate90 = $records90 > 0
        ? ($present90 + $late90) / $records90
        : 0;

    // History records are sorted newest first.
    $previousStatus = !empty($historyRecords)
        ? $historyRecords[0]['attendance_status']
        : 'Unknown';

    // Consecutive absence count.
    $consecutiveAbsences = 0;

    foreach ($historyRecords as $record) {

        if ($record['attendance_status'] === 'Absent') {
            $consecutiveAbsences++;
        } else {
            break;
        }
    }

    $lateMinutes30 = 0;
    $undertimeMinutes30 = 0;

    foreach ($history30 as $record) {

        $lateMinutes30 +=
            (int) $record['late_minutes'];

        $undertimeMinutes30 +=
            (int) $record['undertime_minutes'];
    }

    return [
        'history_records_7d' => $records7,
        'history_present_7d' => $present7,
        'history_late_7d' => $late7,
        'history_absent_7d' => $absent7,

        'history_records_30d' => $records30,
        'history_present_30d' => $present30,
        'history_late_30d' => $late30,
        'history_absent_30d' => $absent30,

        'history_records_90d' => $records90,
        'history_present_90d' => $present90,
        'history_late_90d' => $late90,
        'history_absent_90d' => $absent90,

        'attendance_rate_30d' => round(
            $attendanceRate30,
            4
        ),

        'attendance_rate_90d' => round(
            $attendanceRate90,
            4
        ),

        'history_late_minutes_30d' =>
            $lateMinutes30,

        'history_undertime_minutes_30d' =>
            $undertimeMinutes30,

        'previous_status' => $previousStatus,

        'consecutive_absences' =>
            $consecutiveAbsences
    ];
}

// --------------------------------------------------
// GENERATE PREDICTIONS
// --------------------------------------------------

$predictions = [];

// --------------------------------------------------
// SAVE PREDICTIONS TO DATABASE
// --------------------------------------------------

$sqlSavePrediction = "
    INSERT INTO attendance_predictions (
        employee_id,
        prediction_date,
        absence_probability,
        threshold_value,
        prediction_status,
        model_name
    )
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        absence_probability = VALUES(absence_probability),
        threshold_value = VALUES(threshold_value),
        prediction_status = VALUES(prediction_status),
        model_name = VALUES(model_name),
        generated_at = CURRENT_TIMESTAMP
";

$stmtSavePrediction = $conn->prepare($sqlSavePrediction);

foreach ($employees as $employee) {

    $employeeId = (int) $employee['employee_id'];

    $stmtHistory->bind_param(
        'is',
        $employeeId,
        $targetDate
    );

    $stmtHistory->execute();

    $historyResult = $stmtHistory->get_result();

    $historyRecords = [];

    while ($record = $historyResult->fetch_assoc()) {
        $historyRecords[] = $record;
    }

    // History query is ordered newest first.
    $features = calculateHistoryFeatures(
        $historyRecords,
        $targetDate
    );

    $inputData = array_merge(
        [
            'month' => $targetMonth,

            'department_id' =>
                (string) ($employee['department_id'] ?? ''),

            'employment_type' =>
                (string) $employee['employment_type'],

            'weekday' => $targetWeekday
        ],
        $features
    );

    $sample = encodeSample(
        $inputData,
        $categoricalFields,
        $numericFields,
        $categoryMaps
    );

    $predictionDataset = new Unlabeled([$sample]);

    $probabilities = $forest->proba(
        $predictionDataset
    );

    $probabilityRow = $probabilities[0] ?? [];

    $absenceProbability = (float) (
        $probabilityRow[1] ?? 0
    );

    $flagged = $absenceProbability >= $threshold;

    // Save prediction to MySQL.

    $predictionStatus = $flagged
        ? 'Flagged'
        : 'Not Flagged';

    $modelName = 'Random Forest';

    $stmtSavePrediction->bind_param(
        'isddss',
        $employeeId,
        $targetDate,
        $absenceProbability,
        $threshold,
        $predictionStatus,
        $modelName
    );

    $stmtSavePrediction->execute();

    $predictions[] = [
        'employee_id' => $employeeId,

        'employee_code' =>
            $employee['employee_code'],

        'employee_name' =>
            trim(
                $employee['first_name'] . ' ' .
                ($employee['middle_name'] ?? '') . ' ' .
                $employee['last_name']
            ),

        'department_id' =>
            $employee['department_id'],

        'schedule' =>
            $employee['schedule_name'],

        'prediction_date' =>
            $targetDate,

        'absence_probability' =>
            round($absenceProbability, 4),

        'absence_probability_percentage' =>
            round($absenceProbability * 100, 2),

        'threshold' => $threshold,

        'prediction' =>
            $flagged ? 1 : 0,

        'prediction_label' =>
            $flagged
                ? 'Flagged for review'
                : 'Not flagged',

        'history_features' => $features
    ];
}

$stmtHistory->close();
$stmtSavePrediction->close();
// --------------------------------------------------
// OUTPUT
// --------------------------------------------------

echo json_encode(
    [
        'success' => true,

        'model' => 'Random Forest',

        'prediction_date' => $targetDate,

        'weekday' => $targetWeekday,

        'training_records' =>
            count($trainingRows),

        'training_absences' =>
            count(
                array_filter(
                    $trainingLabels,
                    function ($label) {
                        return $label === 1;
                    }
                )
            ),

        'threshold' => $threshold,

        'scheduled_employees' =>
            count($employees),

        'predictions' => $predictions,

        'warning' =>
            'Experimental decision-support predictions. ' .
            'Predictions are not determinations of employee absence.'
    ],
    JSON_PRETTY_PRINT
);


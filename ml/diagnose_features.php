
<?php

// --------------------------------------------------
// ATTENDANCE FEATURE DIAGNOSTICS
// TRAINING DATA ONLY
// --------------------------------------------------

echo "Attendance Feature Diagnostics\n";
echo "=============================\n\n";

$file = __DIR__ . '/attendance_training_dataset.csv';

if (!file_exists($file)) {
    die("Dataset file not found: " . $file . "\n");
}

$handle = fopen($file, 'r');

if (!$handle) {
    die("Unable to open dataset.\n");
}

$headers = fgetcsv($handle);

if (!$headers) {
    die("Unable to read CSV headers.\n");
}

// Normalize header names
$normalizedHeaders = [];

foreach ($headers as $header) {
    $normalizedHeaders[] = strtolower(trim($header));
}

$records = [];

while (($row = fgetcsv($handle)) !== false) {

    if (count($row) !== count($headers)) {
        continue;
    }

    $records[] = array_combine($headers, $row);
}

fclose($handle);

// --------------------------------------------------
// FIND DATE COLUMN
// --------------------------------------------------

$dateCandidates = [
    'attendance_date',
    'date',
    'record_date',
    'day'
];

$dateColumn = null;

foreach ($dateCandidates as $candidate) {

    foreach ($headers as $header) {

        if (strtolower(trim($header)) === $candidate) {
            $dateColumn = $header;
            break 2;
        }
    }
}

// --------------------------------------------------
// FIND TARGET COLUMN
// --------------------------------------------------

$targetCandidates = [
    'target_absent',
    'is_absent',
    'target',
    'label',
    'absence',
    'absent',
    'attendance_target',
    'attendance_status'
];

$targetColumn = null;

foreach ($targetCandidates as $candidate) {

    foreach ($headers as $header) {

        if (strtolower(trim($header)) === $candidate) {
            $targetColumn = $header;
            break 2;
        }
    }
}

// --------------------------------------------------
// DISPLAY HEADERS IF REQUIRED COLUMNS NOT FOUND
// --------------------------------------------------

if (!$dateColumn || !$targetColumn) {

    echo "Unable to automatically identify required columns.\n\n";

    echo "Detected CSV headers:\n";

    foreach ($headers as $header) {
        echo "- " . $header . "\n";
    }

    echo "\nDetected date column: "
        . ($dateColumn ?? "NONE")
        . "\n";

    echo "Detected target column: "
        . ($targetColumn ?? "NONE")
        . "\n";

    exit;
}

// --------------------------------------------------
// FILTER TRAINING DATA
// --------------------------------------------------

$trainingStart = '2026-10-01';
$trainingEnd   = '2026-11-05';

$trainingRecords = [];

foreach ($records as $record) {

    $date = trim($record[$dateColumn]);

    $date = date('Y-m-d', strtotime($date));

    if ($date >= $trainingStart && $date <= $trainingEnd) {

        $trainingRecords[] = $record;
    }
}

// --------------------------------------------------
// IDENTIFY ABSENCE AND NON-ABSENCE RECORDS
// --------------------------------------------------

$absenceRecords = [];
$nonAbsenceRecords = [];

foreach ($trainingRecords as $record) {

    $value = strtolower(trim($record[$targetColumn]));

    if (
        $value === '1' ||
        $value === 'true' ||
        $value === 'yes' ||
        $value === 'absent'
    ) {

        $absenceRecords[] = $record;

    } else {

        $nonAbsenceRecords[] = $record;
    }
}

// --------------------------------------------------
// SUMMARY
// --------------------------------------------------

echo "Training Date Range: "
    . $trainingStart
    . " to "
    . $trainingEnd
    . "\n\n";

echo "Total Training Records: "
    . count($trainingRecords)
    . "\n";

echo "Absence Records: "
    . count($absenceRecords)
    . "\n";

echo "Non-Absence Records: "
    . count($nonAbsenceRecords)
    . "\n\n";

// --------------------------------------------------
// NUMERICAL FEATURE ANALYSIS
// --------------------------------------------------

$numericFeatures = [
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

echo "NUMERICAL FEATURE COMPARISON\n";
echo "===========================\n\n";

foreach ($numericFeatures as $feature) {

    $actualColumn = null;

    foreach ($headers as $header) {

        if (strtolower(trim($header)) === $feature) {
            $actualColumn = $header;
            break;
        }
    }

    if (!$actualColumn) {
        continue;
    }

    $absenceValues = [];
    $nonAbsenceValues = [];

    foreach ($absenceRecords as $record) {

        $value = $record[$actualColumn];

        if (is_numeric($value)) {
            $absenceValues[] = (float)$value;
        }
    }

    foreach ($nonAbsenceRecords as $record) {

        $value = $record[$actualColumn];

        if (is_numeric($value)) {
            $nonAbsenceValues[] = (float)$value;
        }
    }

    if (count($absenceValues) === 0 ||
        count($nonAbsenceValues) === 0) {

        continue;
    }

    $absenceMean =
        array_sum($absenceValues) /
        count($absenceValues);

    $nonAbsenceMean =
        array_sum($nonAbsenceValues) /
        count($nonAbsenceValues);

    echo "Feature: " . $actualColumn . "\n";

    echo "  Absence Mean: "
        . round($absenceMean, 4)
        . "\n";

    echo "  Non-Absence Mean: "
        . round($nonAbsenceMean, 4)
        . "\n";

    echo "  Difference: "
        . round($absenceMean - $nonAbsenceMean, 4)
        . "\n\n";
}

// --------------------------------------------------
// CATEGORICAL FEATURE ANALYSIS
// --------------------------------------------------

$categoricalFeatures = [
    'previous_status',
    'weekday',
    'department_id',
    'employment_type'
];

echo "CATEGORICAL FEATURE COMPARISON\n";
echo "==============================\n\n";

foreach ($categoricalFeatures as $feature) {

    $actualColumn = null;

    foreach ($headers as $header) {

        if (strtolower(trim($header)) === $feature) {
            $actualColumn = $header;
            break;
        }
    }

    if (!$actualColumn) {
        continue;
    }

    echo "Feature: " . $actualColumn . "\n";

    echo "  ABSENCE DISTRIBUTION:\n";

    $absenceCounts = [];

    foreach ($absenceRecords as $record) {

        $value = trim($record[$actualColumn]);

        if ($value === '') {
            $value = '(blank)';
        }

        $absenceCounts[$value] =
            ($absenceCounts[$value] ?? 0) + 1;
    }

    foreach ($absenceCounts as $value => $count) {

        echo "    "
            . $value
            . ": "
            . $count
            . "\n";
    }

    echo "  NON-ABSENCE DISTRIBUTION:\n";

    $nonAbsenceCounts = [];

    foreach ($nonAbsenceRecords as $record) {

        $value = trim($record[$actualColumn]);

        if ($value === '') {
            $value = '(blank)';
        }

        $nonAbsenceCounts[$value] =
            ($nonAbsenceCounts[$value] ?? 0) + 1;
    }

    foreach ($nonAbsenceCounts as $value => $count) {

        echo "    "
            . $value
            . ": "
            . $count
            . "\n";
    }

    echo "\n";
}

// --------------------------------------------------
// FINISH
// --------------------------------------------------

echo "Feature diagnostics completed.\n";

?>

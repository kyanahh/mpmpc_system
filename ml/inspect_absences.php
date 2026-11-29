
<?php

// --------------------------------------------------
// INSPECT TRAINING ABSENCE RECORDS
// TRAINING DATA ONLY
// --------------------------------------------------

echo "Training Absence Record Inspection\n";
echo "=================================\n\n";

$file = __DIR__ . '/attendance_training_dataset.csv';

if (!file_exists($file)) {
    die("Dataset file not found.\n");
}

$handle = fopen($file, 'r');

if (!$handle) {
    die("Unable to open dataset.\n");
}

$headers = fgetcsv($handle);

if (!$headers) {
    die("Unable to read CSV headers.\n");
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
// TRAINING PERIOD
// --------------------------------------------------

$trainingStart = '2026-10-01';
$trainingEnd   = '2026-11-05';

// --------------------------------------------------
// FILTER ACTUAL TRAINING ABSENCES
// --------------------------------------------------

$absenceRecords = [];

foreach ($records as $record) {

    $date = date(
        'Y-m-d',
        strtotime($record['attendance_date'])
    );

    $target = (int)$record['target_absent'];

    if (
        $date >= $trainingStart &&
        $date <= $trainingEnd &&
        $target === 1
    ) {

        $absenceRecords[] = $record;
    }
}

// --------------------------------------------------
// FEATURES TO INSPECT
// --------------------------------------------------

$inspectionFeatures = [
    'employee_code',
    'attendance_date',
    'department_id',
    'employment_type',
    'weekday',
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
    'previous_status',
    'consecutive_absences',
    'target_absent'
];

// --------------------------------------------------
// OUTPUT
// --------------------------------------------------

echo "Training period: "
    . $trainingStart
    . " to "
    . $trainingEnd
    . "\n\n";

echo "Total actual training absences: "
    . count($absenceRecords)
    . "\n\n";

foreach ($absenceRecords as $index => $record) {

    echo "ABSENCE RECORD "
        . ($index + 1)
        . "\n";

    echo str_repeat("-", 40)
        . "\n";

    foreach ($inspectionFeatures as $feature) {

        if (isset($record[$feature])) {

            echo $feature
                . ": "
                . $record[$feature]
                . "\n";
        }
    }

    echo "\n";
}

echo "Inspection completed.\n";

?>

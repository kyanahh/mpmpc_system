
<?php

// --------------------------------------------------
// ATTENDANCE DATASET AUDIT
// --------------------------------------------------

echo "Attendance Dataset Audit\n";
echo "=======================\n\n";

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
    die("Unable to read headers.\n");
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
// DATE SPLIT
// --------------------------------------------------

$trainingStart = '2026-10-01';
$trainingEnd   = '2026-11-05';

$testingStart  = '2026-11-06';
$testingEnd    = '2026-11-30';

// --------------------------------------------------
// INITIALIZE
// --------------------------------------------------

$employeeStats = [];
$dateStats = [];

$trainingAbsences = 0;
$trainingNonAbsences = 0;

$testingAbsences = 0;
$testingNonAbsences = 0;

$totalAbsences = 0;
$totalNonAbsences = 0;

// --------------------------------------------------
// PROCESS RECORDS
// --------------------------------------------------

foreach ($records as $record) {

    $date = date(
        'Y-m-d',
        strtotime($record['attendance_date'])
    );

    $employee = trim($record['employee_code']);

    $target = (int)$record['target_absent'];

    if (!isset($employeeStats[$employee])) {

        $employeeStats[$employee] = [
            'total' => 0,
            'absences' => 0,
            'non_absences' => 0
        ];
    }

    $employeeStats[$employee]['total']++;

    if ($target === 1) {

        $employeeStats[$employee]['absences']++;

        $dateStats[$date] =
            ($dateStats[$date] ?? 0) + 1;

        $totalAbsences++;

    } else {

        $employeeStats[$employee]['non_absences']++;

        $totalNonAbsences++;
    }

    // Training
    if ($date >= $trainingStart && $date <= $trainingEnd) {

        if ($target === 1) {
            $trainingAbsences++;
        } else {
            $trainingNonAbsences++;
        }
    }

    // Testing
    if ($date >= $testingStart && $date <= $testingEnd) {

        if ($target === 1) {
            $testingAbsences++;
        } else {
            $testingNonAbsences++;
        }
    }
}

// --------------------------------------------------
// OVERALL SUMMARY
// --------------------------------------------------

echo "OVERALL DATASET\n";
echo "---------------\n";

echo "Total records: "
    . count($records)
    . "\n";

echo "Absences: "
    . $totalAbsences
    . "\n";

echo "Non-absences: "
    . $totalNonAbsences
    . "\n";

if (count($records) > 0) {

    echo "Absence percentage: "
        . round(
            ($totalAbsences / count($records)) * 100,
            2
        )
        . "%\n";
}

echo "\n";

// --------------------------------------------------
// TRAINING AND TESTING
// --------------------------------------------------

echo "TRAINING DATA\n";
echo "-------------\n";

echo "Records: "
    . ($trainingAbsences + $trainingNonAbsences)
    . "\n";

echo "Absences: "
    . $trainingAbsences
    . "\n";

echo "Non-absences: "
    . $trainingNonAbsences
    . "\n\n";

echo "TESTING DATA\n";
echo "------------\n";

echo "Records: "
    . ($testingAbsences + $testingNonAbsences)
    . "\n";

echo "Absences: "
    . $testingAbsences
    . "\n";

echo "Non-absences: "
    . $testingNonAbsences
    . "\n\n";

// --------------------------------------------------
// EMPLOYEE DISTRIBUTION
// --------------------------------------------------

echo "EMPLOYEE ABSENCE DISTRIBUTION\n";
echo "----------------------------\n\n";

ksort($employeeStats);

foreach ($employeeStats as $employee => $stats) {

    $percentage = 0;

    if ($stats['total'] > 0) {

        $percentage =
            ($stats['absences'] / $stats['total']) * 100;
    }

    echo $employee
        . " | Total: "
        . $stats['total']
        . " | Absences: "
        . $stats['absences']
        . " | Non-absences: "
        . $stats['non_absences']
        . " | Absence Rate: "
        . round($percentage, 2)
        . "%\n";
}

echo "\n";

// --------------------------------------------------
// DATE DISTRIBUTION
// --------------------------------------------------

echo "DATES WITH ABSENCE RECORDS\n";
echo "-------------------------\n\n";

ksort($dateStats);

foreach ($dateStats as $date => $count) {

    echo $date
        . " | Absence records: "
        . $count
        . "\n";
}

// --------------------------------------------------
// FINISH
// --------------------------------------------------

echo "\nDataset audit completed.\n";

?>

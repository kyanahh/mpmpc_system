<?php

$csvPath = __DIR__ . '/attendance_training_dataset.csv';

if (!file_exists($csvPath)) {
    exit("Dataset CSV not found. Run prepare_dataset.php first.\n");
}

$file = fopen($csvPath, 'r');

if (!$file) {
    exit("Unable to open dataset CSV.\n");
}

$headers = fgetcsv($file);
$rows = [];

while (($row = fgetcsv($file)) !== false) {
    if (count($row) === count($headers)) {
        $rows[] = array_combine($headers, $row);
    }
}

fclose($file);

if (empty($rows)) {
    exit("Dataset is empty.\n");
}

// Sort records chronologically.
usort($rows, function ($a, $b) {
    return strcmp($a['attendance_date'], $b['attendance_date']);
});

// Get unique dates.
$uniqueDates = array_values(array_unique(
    array_column($rows, 'attendance_date')
));

sort($uniqueDates);

$totalDates = count($uniqueDates);

// Split by unique dates, not individual records.
$splitDateIndex = (int)floor($totalDates * 0.70);

$trainingDates = array_slice(
    $uniqueDates,
    0,
    $splitDateIndex
);

$testingDates = array_slice(
    $uniqueDates,
    $splitDateIndex
);

$trainingDateLookup = array_flip($trainingDates);
$testingDateLookup = array_flip($testingDates);

$trainingRows = [];
$testingRows = [];

foreach ($rows as $row) {

    $date = $row['attendance_date'];

    if (isset($trainingDateLookup[$date])) {
        $trainingRows[] = $row;
    } elseif (isset($testingDateLookup[$date])) {
        $testingRows[] = $row;
    }
}

function countLabels($rows)
{
    $absent = 0;
    $nonAbsent = 0;

    foreach ($rows as $row) {
        if ((int)$row['target_absent'] === 1) {
            $absent++;
        } else {
            $nonAbsent++;
        }
    }

    return [
        'absent' => $absent,
        'non_absent' => $nonAbsent
    ];
}

$trainStats = countLabels($trainingRows);
$testStats = countLabels($testingRows);

echo "Chronological Dataset Split\n";
echo "==========================\n";

echo "Total records: " . count($rows) . "\n";
echo "Unique attendance dates: {$totalDates}\n\n";

echo "Training records: " . count($trainingRows) . "\n";
echo "Testing records: " . count($testingRows) . "\n\n";

echo "Training date range: "
    . (empty($trainingDates) ? 'N/A' : $trainingDates[0])
    . " to "
    . (empty($trainingDates) ? 'N/A' : end($trainingDates))
    . "\n";

echo "Testing date range: "
    . (empty($testingDates) ? 'N/A' : $testingDates[0])
    . " to "
    . (empty($testingDates) ? 'N/A' : end($testingDates))
    . "\n\n";

echo "Training absences: {$trainStats['absent']}\n";
echo "Training non-absences: {$trainStats['non_absent']}\n";

echo "Testing absences: {$testStats['absent']}\n";
echo "Testing non-absences: {$testStats['non_absent']}\n\n";

if (
    !empty($trainingDates) &&
    !empty($testingDates) &&
    end($trainingDates) >= $testingDates[0]
) {
    exit("ERROR: Training and testing dates overlap.\n");
}

echo "Training and testing dates do not overlap.\n";
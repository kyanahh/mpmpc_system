
<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Rubix\ML\Classifiers\RandomForest;
use Rubix\ML\Classifiers\ClassificationTree;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Datasets\Unlabeled;

$csvFile = __DIR__ . '/attendance_training_dataset.csv';

if (!file_exists($csvFile)) {
    die("Dataset not found: attendance_training_dataset.csv\n");
}

$handle = fopen($csvFile, 'r');

$headers = fgetcsv($handle);
$rows = [];

while (($data = fgetcsv($handle)) !== false) {
    if (count($data) !== count($headers)) {
        continue;
    }

    $row = array_combine($headers, $data);

    if (!$row || !isset($row['attendance_date'])) {
        continue;
    }

    $rows[] = $row;
}

fclose($handle);

// Sort chronologically
usort($rows, function ($a, $b) {
    return strcmp($a['attendance_date'], $b['attendance_date']);
});

// Extract unique dates
$dates = [];

foreach ($rows as $row) {
    $dates[] = $row['attendance_date'];
}

$dates = array_values(array_unique($dates));

$totalDates = count($dates);
$initialTrainingDateCount = (int) floor($totalDates * 0.50);

$initialTrainingDates = array_slice(
    $dates,
    0,
    $initialTrainingDateCount
);

$remainingDates = array_slice(
    $dates,
    $initialTrainingDateCount
);

$chunkSize = (int) ceil(count($remainingDates) / 3);

$validationFolds = array_chunk(
    $remainingDates,
    $chunkSize
);

// Categorical fields
$categoricalFields = [
    'department_id',
    'employment_type',
    'weekday',
    'previous_status'
];

// Numeric fields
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

// Build category maps using ONLY the training data
function buildCategoryMaps($trainingRows, $categoricalFields)
{
    $maps = [];

    foreach ($categoricalFields as $field) {
        $values = [];

        foreach ($trainingRows as $row) {
            $values[] = (string) $row[$field];
        }

        $values = array_values(array_unique($values));
        sort($values);

        $maps[$field] = $values;
    }

    return $maps;
}

// Encode features
function encodeRows(
    $rows,
    $categoricalFields,
    $numericFields,
    $categoryMaps
) {
    $samples = [];

    foreach ($rows as $row) {
        $sample = [];

        // Numeric features
        foreach ($numericFields as $field) {
            $sample[] = (float) ($row[$field] ?? 0);
        }

        // One-hot categorical encoding
        foreach ($categoricalFields as $field) {
            $categories = $categoryMaps[$field] ?? [];

            foreach ($categories as $category) {
                $sample[] = (
                    (string) $row[$field] === (string) $category
                ) ? 1 : 0;
            }
        }

        $samples[] = $sample;
    }

    return $samples;
}

// Get records for selected dates
function getRowsByDates($rows, $selectedDates)
{
    $dateSet = array_flip($selectedDates);

    return array_values(array_filter($rows, function ($row) use ($dateSet) {
        return isset($dateSet[$row['attendance_date']]);
    }));
}

// Calculate metrics at a specific threshold
function calculateMetrics($predictions, $threshold)
{
    $tp = 0;
    $tn = 0;
    $fp = 0;
    $fn = 0;

    foreach ($predictions as $prediction) {
        $actual = (int) $prediction['actual'];
        $probability = (float) $prediction['probability'];

        $predicted = ($probability >= $threshold) ? 1 : 0;

        if ($actual === 1 && $predicted === 1) {
            $tp++;
        } elseif ($actual === 0 && $predicted === 0) {
            $tn++;
        } elseif ($actual === 0 && $predicted === 1) {
            $fp++;
        } elseif ($actual === 1 && $predicted === 0) {
            $fn++;
        }
    }

    $total = $tp + $tn + $fp + $fn;

    $accuracy = $total > 0
        ? ($tp + $tn) / $total
        : 0;

    $precision = ($tp + $fp) > 0
        ? $tp / ($tp + $fp)
        : 0;

    $recall = ($tp + $fn) > 0
        ? $tp / ($tp + $fn)
        : 0;

    $f1 = ($precision + $recall) > 0
        ? 2 * ($precision * $recall) / ($precision + $recall)
        : 0;

    return [
        'TP' => $tp,
        'TN' => $tn,
        'FP' => $fp,
        'FN' => $fn,
        'accuracy' => $accuracy,
        'precision' => $precision,
        'recall' => $recall,
        'f1' => $f1
    ];
}

// Convert metrics to percentage
function percentage($value)
{
    return number_format($value * 100, 2) . '%';
}

echo "\n";
echo "THRESHOLD ANALYSIS - WALK-FORWARD RANDOM FOREST\n";
echo "================================================\n\n";

echo "Total records: " . count($rows) . "\n";
echo "Unique dates: " . $totalDates . "\n";
echo "Initial training dates: " . count($initialTrainingDates) . "\n\n";

$trainingDates = $initialTrainingDates;
$allPredictions = [];

foreach ($validationFolds as $foldIndex => $foldDates) {

    if (empty($foldDates)) {
        continue;
    }

    $foldNumber = $foldIndex + 1;

    $trainingRows = getRowsByDates($rows, $trainingDates);
    $validationRows = getRowsByDates($rows, $foldDates);

    $trainingLabels = [];
    $validationLabels = [];

    foreach ($trainingRows as $row) {
        $trainingLabels[] = (int) $row['target_absent'];
    }

    foreach ($validationRows as $row) {
        $validationLabels[] = (int) $row['target_absent'];
    }

    $trainingAbsences = array_sum($trainingLabels);
    $validationAbsences = array_sum($validationLabels);

    echo "FOLD {$foldNumber}\n";
    echo "----------------------------------------\n";
    echo "Training records: " . count($trainingRows) . "\n";
    echo "Training absences: {$trainingAbsences}\n";
    echo "Validation records: " . count($validationRows) . "\n";
    echo "Validation absences: {$validationAbsences}\n";

    // Learn categorical maps from training data only
    $categoryMaps = buildCategoryMaps(
        $trainingRows,
        $categoricalFields
    );

    // Encode data
    $trainingSamples = encodeRows(
        $trainingRows,
        $categoricalFields,
        $numericFields,
        $categoryMaps
    );

    $validationSamples = encodeRows(
        $validationRows,
        $categoricalFields,
        $numericFields,
        $categoryMaps
    );

    // =====================================================
// RANDOM OVERSAMPLING - TRAINING DATA ONLY
// =====================================================

echo "Applying random oversampling to training data...\n";

$classZeroIndices = [];
$classOneIndices = [];

foreach ($trainingLabels as $index => $label) {
    if ((int) $label === 0) {
        $classZeroIndices[] = $index;
    } else {
        $classOneIndices[] = $index;
    }
}

$countZero = count($classZeroIndices);
$countOne = count($classOneIndices);

echo "Original non-absence samples: {$countZero}\n";
echo "Original absence samples: {$countOne}\n";

if ($countZero > 0 && $countOne > 0) {

    $majorityCount = max($countZero, $countOne);
    $minorityIndices = ($countZero < $countOne)
        ? $classZeroIndices
        : $classOneIndices;

    $minorityCount = count($minorityIndices);

    $samplesToAdd = $majorityCount - $minorityCount;

    for ($i = 0; $i < $samplesToAdd; $i++) {

        $randomIndex = $minorityIndices[
            array_rand($minorityIndices)
        ];

        $trainingSamples[] = $trainingSamples[$randomIndex];
        $trainingLabels[] = $trainingLabels[$randomIndex];
    }

    // Shuffle training samples and labels together
    $combinedTrainingData = [];

    foreach ($trainingSamples as $index => $sample) {
        $combinedTrainingData[] = [
            'sample' => $sample,
            'label' => $trainingLabels[$index]
        ];
    }

    shuffle($combinedTrainingData);

    $trainingSamples = [];
    $trainingLabels = [];

    foreach ($combinedTrainingData as $item) {
        $trainingSamples[] = $item['sample'];
        $trainingLabels[] = $item['label'];
    }

    echo "Oversampling completed.\n";
    echo "Balanced training samples: "
        . count($trainingSamples) . "\n";

    echo "Balanced class counts:\n";

    echo "Non-absence: "
        . count(array_filter(
            $trainingLabels,
            fn($label) => (int) $label === 0
        ))
        . "\n";

    echo "Absence: "
        . count(array_filter(
            $trainingLabels,
            fn($label) => (int) $label === 1
        ))
        . "\n";

} else {
    echo "Oversampling skipped: one class is missing.\n";
}

echo "\n";

    // Train the same Random Forest as the baseline
    $forest = new RandomForest(
        new ClassificationTree(10),
        100,
        0.1,
        false
    );

    echo "Training model...\n";

    // Convert training arrays into a Rubix ML Labeled dataset
    $trainingDataset = new Labeled(
        $trainingSamples,
        $trainingLabels
    );

    // Convert validation samples into an Unlabeled dataset
    $validationDataset = new Unlabeled(
        $validationSamples
    );
    // Train the model
    $forest->train($trainingDataset);

    // Generate probability predictions
    $probabilities = $forest->proba($validationDataset);

    // Collect probabilities without applying a threshold yet
    foreach ($validationRows as $i => $row) {

        $probabilityRow = $probabilities[$i] ?? [];

        // Class 1 represents absence
        $absenceProbability = (float) (
            $probabilityRow[1] ?? 0
        );

        $allPredictions[] = [
            'date' => $row['attendance_date'],
            'employee_code' => $row['employee_code'],
            'actual' => (int) $row['target_absent'],
            'probability' => $absenceProbability
        ];
    }

    echo "Fold {$foldNumber} probability collection completed.\n\n";

    // Expanding window: add this fold's dates to future training
    $trainingDates = array_merge(
        $trainingDates,
        $foldDates
    );
}

// Show actual absence probability scores
echo "\n";
echo "ACTUAL ABSENCE RECORD PROBABILITIES\n";
echo "==================================\n\n";

$actualAbsences = array_filter(
    $allPredictions,
    function ($prediction) {
        return (int) $prediction['actual'] === 1;
    }
);

if (empty($actualAbsences)) {
    echo "No actual absences were found in validation predictions.\n";
} else {

    foreach ($actualAbsences as $prediction) {
        echo "Date: " . $prediction['date'] . "\n";
        echo "Employee: " . $prediction['employee_code'] . "\n";
        echo "Absence probability: " .
            percentage($prediction['probability']) . "\n";
        echo "----------------------------------\n";
    }
}

// Show probability ranges for all validation records
echo "\n";
echo "PROBABILITY DISTRIBUTION\n";
echo "=======================\n\n";

$probabilityRanges = [
    '0% - 4.99%' => [0.00, 0.05],
    '5% - 9.99%' => [0.05, 0.10],
    '10% - 14.99%' => [0.10, 0.15],
    '15% - 19.99%' => [0.15, 0.20],
    '20% - 29.99%' => [0.20, 0.30],
    '30% - 49.99%' => [0.30, 0.50],
    '50% - 100%' => [0.50, 1.01]
];

foreach ($probabilityRanges as $rangeName => $bounds) {

    $count = 0;
    $absenceCount = 0;

    foreach ($allPredictions as $prediction) {

        $probability = $prediction['probability'];

        if (
            $probability >= $bounds[0] &&
            $probability < $bounds[1]
        ) {
            $count++;

            if ((int) $prediction['actual'] === 1) {
                $absenceCount++;
            }
        }
    }

    echo $rangeName . "\n";
    echo "Records: {$count}\n";
    echo "Actual absences: {$absenceCount}\n";
    echo "----------------------------------\n";
}

// Evaluate multiple thresholds
$thresholds = [
    0.05,
    0.10,
    0.15,
    0.20,
    0.30,
    0.50
];

echo "\n";
echo "THRESHOLD COMPARISON\n";
echo "====================\n\n";

foreach ($thresholds as $threshold) {

    $metrics = calculateMetrics(
        $allPredictions,
        $threshold
    );

    echo "Threshold: " . percentage($threshold) . "\n";
    echo "TP: " . $metrics['TP'] . "\n";
    echo "TN: " . $metrics['TN'] . "\n";
    echo "FP: " . $metrics['FP'] . "\n";
    echo "FN: " . $metrics['FN'] . "\n";

    echo "Accuracy: " . percentage($metrics['accuracy']) . "\n";
    echo "Precision: " . percentage($metrics['precision']) . "\n";
    echo "Recall: " . percentage($metrics['recall']) . "\n";
    echo "F1-score: " . percentage($metrics['f1']) . "\n";

    echo "----------------------------------\n";
}

// Save the diagnostic predictions
$outputFile = __DIR__ . '/walk_forward_probabilities.csv';

$outputHandle = fopen($outputFile, 'w');

fputcsv($outputHandle, [
    'date',
    'employee_code',
    'actual_absent',
    'absence_probability'
]);

foreach ($allPredictions as $prediction) {
    fputcsv($outputHandle, [
        $prediction['date'],
        $prediction['employee_code'],
        $prediction['actual'],
        $prediction['probability']
    ]);
}

fclose($outputHandle);

echo "\nProbability predictions saved to:\n";
echo "ml/walk_forward_probabilities.csv\n";

echo "\n";
echo "Threshold analysis completed.\n";

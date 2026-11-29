<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Classifiers\RandomForest;
use Rubix\ML\Classifiers\ClassificationTree;

$csvPath = __DIR__ . '/attendance_training_dataset.csv';

if (!file_exists($csvPath)) {
    exit("Dataset not found. Run prepare_dataset.php first.\n");
}

$file = fopen($csvPath, 'r');

if (!$file) {
    exit("Unable to open dataset.\n");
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

// Sort chronologically.
usort($rows, function ($a, $b) {
    return strcmp($a['attendance_date'], $b['attendance_date']);
});

// Split by unique dates.
$uniqueDates = array_values(array_unique(
    array_column($rows, 'attendance_date')
));

sort($uniqueDates);

$splitIndex = (int)floor(count($uniqueDates) * 0.70);

$trainingDates = array_slice($uniqueDates, 0, $splitIndex);
$testingDates = array_slice($uniqueDates, $splitIndex);

$trainingDateLookup = array_flip($trainingDates);
$testingDateLookup = array_flip($testingDates);

$trainingRows = [];
$testingRows = [];

foreach ($rows as $row) {

    if (isset($trainingDateLookup[$row['attendance_date']])) {
        $trainingRows[] = $row;
    } elseif (isset($testingDateLookup[$row['attendance_date']])) {
        $testingRows[] = $row;
    }
}

// --------------------------------------------------
// CATEGORICAL FEATURES
// --------------------------------------------------

$categoricalFields = [
    'department_id',
    'employment_type',
    'weekday',
    'previous_status'
];

$categoryMaps = [];

foreach ($categoricalFields as $field) {

    $values = [];

    foreach ($trainingRows as $row) {
        $values[] = (string)$row[$field];
    }

    $categoryMaps[$field] = array_values(
        array_unique($values)
    );
}

// --------------------------------------------------
// NUMERICAL FEATURES
// --------------------------------------------------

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
// FEATURE TRANSFORMATION
// --------------------------------------------------

function transformRows(
    $rows,
    $categoryMaps,
    $numericFields
) {
    $samples = [];
    $labels = [];

    foreach ($rows as $row) {

        $sample = [];

        // One-hot encoding for categorical variables.
        foreach ($categoryMaps as $field => $categories) {

            foreach ($categories as $category) {

                $sample[] = (
                    (string)$row[$field] === (string)$category
                ) ? 1 : 0;
            }
        }

        // Numerical variables.
        foreach ($numericFields as $field) {
            $sample[] = (float)$row[$field];
        }

        $samples[] = $sample;

        $labels[] = (int)$row['target_absent'];
    }

    return [$samples, $labels];
}

[$trainSamples, $trainLabels] = transformRows(
    $trainingRows,
    $categoryMaps,
    $numericFields
);

[$testSamples, $testLabels] = transformRows(
    $testingRows,
    $categoryMaps,
    $numericFields
);

// --------------------------------------------------
// DATA SUMMARY
// --------------------------------------------------

$trainAbsent = count(array_filter(
    $trainLabels,
    fn($label) => $label === 1
));

$trainNonAbsent = count(array_filter(
    $trainLabels,
    fn($label) => $label === 0
));

$testAbsent = count(array_filter(
    $testLabels,
    fn($label) => $label === 1
));

$testNonAbsent = count(array_filter(
    $testLabels,
    fn($label) => $label === 0
));

echo "Enhanced Random Forest Training\n";
echo "=============================\n";

echo "Total records: " . count($rows) . "\n";
echo "Training records: " . count($trainSamples) . "\n";
echo "Testing records: " . count($testSamples) . "\n\n";

echo "Training date range: "
    . $trainingDates[0]
    . " to "
    . end($trainingDates)
    . "\n";

echo "Testing date range: "
    . $testingDates[0]
    . " to "
    . end($testingDates)
    . "\n\n";

echo "Training absences: {$trainAbsent}\n";
echo "Training non-absences: {$trainNonAbsent}\n";

echo "Testing absences: {$testAbsent}\n";
echo "Testing non-absences: {$testNonAbsent}\n\n";

if ($trainAbsent === 0 || $trainNonAbsent === 0) {
    exit("Training data must contain both classes.\n");
}

if (empty($testSamples)) {
    exit("Testing data is empty.\n");
}


// --------------------------------------------------
// CONTROLLED RANDOM FOREST EXPERIMENT
// WITHOUT OVERSAMPLING
// --------------------------------------------------

$trainingDataset = new Labeled(
    $trainSamples,
    $trainLabels
);

$testingDataset = new Labeled(
    $testSamples,
    $testLabels
);

$forest = new RandomForest(
    new ClassificationTree(10),
    100,
    0.1,
    false
);

echo "Training the classifier without oversampling...\n";

$forest->train($trainingDataset);

$probabilities = $forest->proba($testingDataset);

echo "Prediction completed.\n\n";

// --------------------------------------------------
// SINGLE PROBABILITY PREDICTION
// --------------------------------------------------

$threshold = 0.50;

$predictions = [];

echo "Probability Diagnostics\n";
echo "=====================\n";

foreach ($probabilities as $i => $probabilityRow) {

    $absenceProbability = (float)($probabilityRow[1] ?? 0);

    $predictions[] = $absenceProbability >= $threshold ? 1 : 0;

    if ((int)$testLabels[$i] === 1) {

        echo "Actual absence record "
            . ($i + 1)
            . " | Absence probability: "
            . round($absenceProbability * 100, 2)
            . "%\n";
    }
}

echo "\nClassification threshold: "
    . ($threshold * 100)
    . "%\n\n";
    
// --------------------------------------------------
// CONFUSION MATRIX
// --------------------------------------------------

$truePositive = 0;
$trueNegative = 0;
$falsePositive = 0;
$falseNegative = 0;

foreach ($testLabels as $i => $actual) {

    $predicted = (int)$predictions[$i];

    if ($actual === 1 && $predicted === 1) {
        $truePositive++;
    } elseif ($actual === 0 && $predicted === 0) {
        $trueNegative++;
    } elseif ($actual === 0 && $predicted === 1) {
        $falsePositive++;
    } elseif ($actual === 1 && $predicted === 0) {
        $falseNegative++;
    }
}

$total = count($testLabels);

$accuracy = $total > 0
    ? ($truePositive + $trueNegative) / $total
    : 0;

$precision = ($truePositive + $falsePositive) > 0
    ? $truePositive / ($truePositive + $falsePositive)
    : 0;

$recall = ($truePositive + $falseNegative) > 0
    ? $truePositive / ($truePositive + $falseNegative)
    : 0;

$f1 = ($precision + $recall) > 0
    ? 2 * ($precision * $recall) / ($precision + $recall)
    : 0;

// --------------------------------------------------
// EVALUATION
// --------------------------------------------------

echo "Evaluation Results\n";
echo "================\n";

echo "True Positive: {$truePositive}\n";
echo "True Negative: {$trueNegative}\n";
echo "False Positive: {$falsePositive}\n";
echo "False Negative: {$falseNegative}\n\n";

echo "Accuracy: " . round($accuracy * 100, 2) . "%\n";
echo "Precision: " . round($precision * 100, 2) . "%\n";
echo "Recall: " . round($recall * 100, 2) . "%\n";
echo "F1-score: " . round($f1 * 100, 2) . "%\n\n";

echo "Enhanced Random Forest evaluation completed.\n";
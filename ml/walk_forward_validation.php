
<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Classifiers\RandomForest;
use Rubix\ML\Classifiers\ClassificationTree;

// --------------------------------------------------
// WALK-FORWARD VALIDATION
// --------------------------------------------------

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

// --------------------------------------------------
// SORT CHRONOLOGICALLY
// --------------------------------------------------

usort($rows, function ($a, $b) {
    return strcmp(
        $a['attendance_date'],
        $b['attendance_date']
    );
});

$uniqueDates = array_values(array_unique(
    array_column($rows, 'attendance_date')
));

sort($uniqueDates);

$dateCount = count($uniqueDates);

if ($dateCount < 10) {
    exit("Insufficient unique dates for walk-forward validation.\n");
}

// --------------------------------------------------
// WALK-FORWARD CONFIGURATION
// --------------------------------------------------

// Use the first 50% of unique dates as initial training.
$initialTrainingDateCount = (int)floor($dateCount * 0.50);

$initialTrainingDates = array_slice(
    $uniqueDates,
    0,
    $initialTrainingDateCount
);

$remainingDates = array_slice(
    $uniqueDates,
    $initialTrainingDateCount
);

// Divide remaining dates into three chronological validation folds.
$validationChunks = array_chunk(
    $remainingDates,
    (int)ceil(count($remainingDates) / 3)
);

// --------------------------------------------------
// FEATURES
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
// FEATURE TRANSFORMATION
// --------------------------------------------------

function buildCategoryMaps($rows, $categoricalFields)
{
    $categoryMaps = [];

    foreach ($categoricalFields as $field) {

        $values = [];

        foreach ($rows as $row) {
            $values[] = (string)$row[$field];
        }

        $categoryMaps[$field] = array_values(
            array_unique($values)
        );
    }

    return $categoryMaps;
}

function transformRows(
    $rows,
    $categoryMaps,
    $numericFields
) {
    $samples = [];
    $labels = [];

    foreach ($rows as $row) {

        $sample = [];

        // One-hot encoding
        foreach ($categoryMaps as $field => $categories) {

            foreach ($categories as $category) {

                $sample[] = (
                    (string)$row[$field] === (string)$category
                ) ? 1 : 0;
            }
        }

        // Numerical features
        foreach ($numericFields as $field) {
            $sample[] = (float)$row[$field];
        }

        $samples[] = $sample;
        $labels[] = (int)$row['target_absent'];
    }

    return [$samples, $labels];
}

// --------------------------------------------------
// METRIC CALCULATION
// --------------------------------------------------

function calculateMetrics($actual, $predicted)
{
    $tp = 0;
    $tn = 0;
    $fp = 0;
    $fn = 0;

    foreach ($actual as $i => $label) {

        $prediction = (int)$predicted[$i];

        if ($label === 1 && $prediction === 1) {
            $tp++;
        } elseif ($label === 0 && $prediction === 0) {
            $tn++;
        } elseif ($label === 0 && $prediction === 1) {
            $fp++;
        } elseif ($label === 1 && $prediction === 0) {
            $fn++;
        }
    }

    $total = count($actual);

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
        ? 2 * ($precision * $recall) /
            ($precision + $recall)
        : 0;

    return [
        'tp' => $tp,
        'tn' => $tn,
        'fp' => $fp,
        'fn' => $fn,
        'accuracy' => $accuracy,
        'precision' => $precision,
        'recall' => $recall,
        'f1' => $f1
    ];
}

// --------------------------------------------------
// DISPLAY CONFIGURATION
// --------------------------------------------------

echo "Walk-Forward Random Forest Validation\n";
echo "===================================\n\n";

echo "Total records: "
    . count($rows)
    . "\n";

echo "Unique dates: "
    . $dateCount
    . "\n";

echo "Initial training dates: "
    . count($initialTrainingDates)
    . "\n";

echo "Initial training range: "
    . $initialTrainingDates[0]
    . " to "
    . end($initialTrainingDates)
    . "\n\n";

// --------------------------------------------------
// WALK-FORWARD FOLDS
// --------------------------------------------------

$allActual = [];
$allPredicted = [];

$currentTrainingDates = $initialTrainingDates;

$foldNumber = 0;

foreach ($validationChunks as $validationDates) {

    if (empty($validationDates)) {
        continue;
    }

    $foldNumber++;

    $trainingDateLookup = array_flip(
        $currentTrainingDates
    );

    $validationDateLookup = array_flip(
        $validationDates
    );

    $foldTrainingRows = [];
    $foldValidationRows = [];

    foreach ($rows as $row) {

        $date = $row['attendance_date'];

        if (isset($trainingDateLookup[$date])) {
            $foldTrainingRows[] = $row;
        }

        if (isset($validationDateLookup[$date])) {
            $foldValidationRows[] = $row;
        }
    }

    // --------------------------------------------------
    // TRAINING AND VALIDATION LABELS
    // --------------------------------------------------

    $foldTrainAbsent = 0;
    $foldTrainNonAbsent = 0;

    foreach ($foldTrainingRows as $row) {

        if ((int)$row['target_absent'] === 1) {
            $foldTrainAbsent++;
        } else {
            $foldTrainNonAbsent++;
        }
    }

    $foldValidationAbsent = 0;
    $foldValidationNonAbsent = 0;

    foreach ($foldValidationRows as $row) {

        if ((int)$row['target_absent'] === 1) {
            $foldValidationAbsent++;
        } else {
            $foldValidationNonAbsent++;
        }
    }

    echo "FOLD {$foldNumber}\n";
    echo "------------------------------\n";

    echo "Training records: "
        . count($foldTrainingRows)
        . "\n";

    echo "Training dates: "
        . $currentTrainingDates[0]
        . " to "
        . end($currentTrainingDates)
        . "\n";

    echo "Training absences: "
        . $foldTrainAbsent
        . "\n";

    echo "Training non-absences: "
        . $foldTrainNonAbsent
        . "\n\n";

    echo "Validation records: "
        . count($foldValidationRows)
        . "\n";

    echo "Validation dates: "
        . $validationDates[0]
        . " to "
        . end($validationDates)
        . "\n";

    echo "Validation absences: "
        . $foldValidationAbsent
        . "\n";

    echo "Validation non-absences: "
        . $foldValidationNonAbsent
        . "\n\n";

    if (
        $foldTrainAbsent === 0 ||
        $foldTrainNonAbsent === 0 ||
        empty($foldValidationRows)
    ) {

        echo "Fold skipped due to insufficient data.\n\n";

        // Add validation dates to future training.
        $currentTrainingDates = array_merge(
            $currentTrainingDates,
            $validationDates
        );

        continue;
    }

    // --------------------------------------------------
    // LEARN CATEGORY MAPS FROM TRAINING ONLY
    // --------------------------------------------------

    $categoryMaps = buildCategoryMaps(
        $foldTrainingRows,
        $categoricalFields
    );

    // --------------------------------------------------
    // TRANSFORM
    // --------------------------------------------------

    [$foldTrainSamples, $foldTrainLabels] = transformRows(
        $foldTrainingRows,
        $categoryMaps,
        $numericFields
    );

    [$foldValidationSamples, $foldValidationLabels] =
        transformRows(
            $foldValidationRows,
            $categoryMaps,
            $numericFields
        );

    // --------------------------------------------------
    // TRAIN RANDOM FOREST
    // --------------------------------------------------

    $trainingDataset = new Labeled(
        $foldTrainSamples,
        $foldTrainLabels
    );

    $validationDataset = new Labeled(
        $foldValidationSamples,
        $foldValidationLabels
    );

    $forest = new RandomForest(
        new ClassificationTree(10),
        100,
        0.1,
        false
    );

    echo "Training fold {$foldNumber}...\n";

    $forest->train($trainingDataset);

    $probabilities = $forest->proba(
        $validationDataset
    );

    // --------------------------------------------------
    // PREDICTIONS
    // --------------------------------------------------

    $threshold = 0.50;

    $foldPredictions = [];

    foreach ($probabilities as $probabilityRow) {

        $absenceProbability = (float)(
            $probabilityRow[1] ?? 0
        );

        $foldPredictions[] =
            $absenceProbability >= $threshold ? 1 : 0;
    }

    // --------------------------------------------------
    // FOLD EVALUATION
    // --------------------------------------------------

    $foldMetrics = calculateMetrics(
        $foldValidationLabels,
        $foldPredictions
    );

    echo "Fold {$foldNumber} Results\n";
    echo "------------------------------\n";

    echo "TP: {$foldMetrics['tp']}\n";
    echo "TN: {$foldMetrics['tn']}\n";
    echo "FP: {$foldMetrics['fp']}\n";
    echo "FN: {$foldMetrics['fn']}\n\n";

    echo "Accuracy: "
        . round($foldMetrics['accuracy'] * 100, 2)
        . "%\n";

    echo "Precision: "
        . round($foldMetrics['precision'] * 100, 2)
        . "%\n";

    echo "Recall: "
        . round($foldMetrics['recall'] * 100, 2)
        . "%\n";

    echo "F1-score: "
        . round($foldMetrics['f1'] * 100, 2)
        . "%\n\n";

    // --------------------------------------------------
    // AGGREGATE PREDICTIONS
    // --------------------------------------------------

    $allActual = array_merge(
        $allActual,
        $foldValidationLabels
    );

    $allPredicted = array_merge(
        $allPredicted,
        $foldPredictions
    );

    // --------------------------------------------------
    // EXPANDING TRAINING WINDOW
    // --------------------------------------------------

    $currentTrainingDates = array_merge(
        $currentTrainingDates,
        $validationDates
    );
}

// --------------------------------------------------
// AGGREGATE WALK-FORWARD RESULTS
// --------------------------------------------------

echo "\n";
echo "AGGREGATED WALK-FORWARD RESULTS\n";
echo "================================\n\n";

if (empty($allActual)) {
    exit("No valid fold predictions were generated.\n");
}

$aggregateMetrics = calculateMetrics(
    $allActual,
    $allPredicted
);

echo "Evaluated records: "
    . count($allActual)
    . "\n";

echo "TP: {$aggregateMetrics['tp']}\n";
echo "TN: {$aggregateMetrics['tn']}\n";
echo "FP: {$aggregateMetrics['fp']}\n";
echo "FN: {$aggregateMetrics['fn']}\n\n";

echo "Accuracy: "
    . round($aggregateMetrics['accuracy'] * 100, 2)
    . "%\n";

echo "Precision: "
    . round($aggregateMetrics['precision'] * 100, 2)
    . "%\n";

echo "Recall: "
    . round($aggregateMetrics['recall'] * 100, 2)
    . "%\n";

echo "F1-score: "
    . round($aggregateMetrics['f1'] * 100, 2)
    . "%\n\n";

echo "Walk-forward validation completed.\n";

?>


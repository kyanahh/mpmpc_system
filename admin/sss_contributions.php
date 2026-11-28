
<?php
require_once '../includes/auth.php';
requireRole(['Administrator']);

$pageTitle = 'SSS Contribution Table';
$currentPage = 'sss_contributions';
$basePath = '../';

$success = $_SESSION['sss_success'] ?? '';
unset($_SESSION['sss_success']);

$error = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================================
   ADD CONTRIBUTION BRACKET
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid security token.';
    } else {

        $effectiveDate = $_POST['effective_date'] ?? '';
        $salaryFrom = $_POST['salary_range_from'] ?? '';
        $salaryTo = $_POST['salary_range_to'] ?? '';
        $msc = $_POST['monthly_salary_credit'] ?? '';

        $regularMSC = $_POST['regular_msc'] ?? '';
        $mpfMSC = $_POST['mpf_msc'] ?? '';

        $employeeRegular = $_POST['employee_regular_share'] ?? '';
        $employerRegular = $_POST['employer_regular_share'] ?? '';

        $employeeMPF = $_POST['employee_mpf_share'] ?? '';
        $employerMPF = $_POST['employer_mpf_share'] ?? '';

        $ecShare = $_POST['employer_ec_share'] ?? '';

        $salaryTo = ($salaryTo === '') ? null : (float)$salaryTo;

        $values = [
            $salaryFrom,
            $msc,
            $regularMSC,
            $mpfMSC,
            $employeeRegular,
            $employerRegular,
            $employeeMPF,
            $employerMPF,
            $ecShare
        ];

        $validNumbers = true;

        foreach ($values as $value) {
            if ($value === '' || !is_numeric($value)) {
                $validNumbers = false;
                break;
            }
        }

        if ($effectiveDate === '' || !$validNumbers) {
            $error = 'Please complete all required fields with valid numbers.';
        } elseif (
            $salaryTo !== null &&
            $salaryTo < (float)$salaryFrom
        ) {
            $error = 'Invalid compensation range.';
        } else {

            $salaryFrom = (float)$salaryFrom;
            $msc = (float)$msc;
            $regularMSC = (float)$regularMSC;
            $mpfMSC = (float)$mpfMSC;
            $employeeRegular = (float)$employeeRegular;
            $employerRegular = (float)$employerRegular;
            $employeeMPF = (float)$employeeMPF;
            $employerMPF = (float)$employerMPF;
            $ecShare = (float)$ecShare;

            $employeeShare = $employeeRegular + $employeeMPF;
            $employerShare = $employerRegular + $employerMPF;

            $stmt = $conn->prepare("
                INSERT INTO sss_contribution_table
                (
                    effective_date,
                    salary_range_from,
                    salary_range_to,
                    monthly_salary_credit,
                    employee_share,
                    employer_share,
                    employer_ec_share,
                    regular_msc,
                    mpf_msc,
                    employee_regular_share,
                    employer_regular_share,
                    employee_mpf_share,
                    employer_mpf_share,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')
            ");

            if ($stmt) {

                $stmt->bind_param(
                    "sdddddddddddd",
                    $effectiveDate,
                    $salaryFrom,
                    $salaryTo,
                    $msc,
                    $employeeShare,
                    $employerShare,
                    $ecShare,
                    $regularMSC,
                    $mpfMSC,
                    $employeeRegular,
                    $employerRegular,
                    $employeeMPF,
                    $employerMPF
                );

                if ($stmt->execute()) {

                    if (function_exists('logActivity')) {
                        logActivity(
                            'CREATE',
                            'SSS Contributions',
                            $stmt->insert_id,
                            'Added SSS contribution bracket.'
                        );
                    }

                    $_SESSION['sss_success'] =
                        'SSS contribution bracket added successfully.';

                    $stmt->close();

                    header('Location: sss_contributions.php');
                    exit;

                } else {
                    $error = 'Database error: ' . $stmt->error;
                }

                $stmt->close();

            } else {
                $error = 'Unable to prepare database query.';
            }
        }
    }
}

/* =========================================================
   TOGGLE CONTRIBUTION STATUS
========================================================= */

if (isset($_GET['toggle']) && isset($_GET['token'])) {

    if (hash_equals($_SESSION['csrf_token'], $_GET['token'])) {

        $contributionId = (int)$_GET['toggle'];

        $stmt = $conn->prepare("
            UPDATE sss_contribution_table
            SET status = CASE
                WHEN status = 'Active' THEN 'Inactive'
                ELSE 'Active'
            END
            WHERE contribution_id = ?
        ");

        if ($stmt) {

            $stmt->bind_param("i", $contributionId);

            if ($stmt->execute()) {

                if (function_exists('logActivity')) {
                    logActivity(
                        'UPDATE',
                        'SSS Contributions',
                        $contributionId,
                        'Changed SSS contribution bracket status.'
                    );
                }

                $_SESSION['sss_success'] =
                    'Contribution bracket status updated.';
            }

            $stmt->close();
        }

        header('Location: sss_contributions.php');
        exit;
    }
}

/* =========================================================
   SEARCH
========================================================= */

$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT *
    FROM sss_contribution_table
";

if ($search !== '') {
    $sql .= "
        WHERE
            CAST(monthly_salary_credit AS CHAR) LIKE ?
            OR CAST(salary_range_from AS CHAR) LIKE ?
            OR CAST(salary_range_to AS CHAR) LIKE ?
            OR CAST(effective_date AS CHAR) LIKE ?
    ";
}

$sql .= "
    ORDER BY effective_date DESC, monthly_salary_credit ASC
";

$stmt = $conn->prepare($sql);

if ($search !== '') {

    $searchParam = '%' . $search . '%';

    $stmt->bind_param(
        "ssss",
        $searchParam,
        $searchParam,
        $searchParam,
        $searchParam
    );
}

$stmt->execute();
$result = $stmt->get_result();

$brackets = [];

while ($row = $result->fetch_assoc()) {
    $brackets[] = $row;
}

$stmt->close();

/* =========================================================
   SUMMARY
========================================================= */

$totalBrackets = count($brackets);
$activeBrackets = 0;
$inactiveBrackets = 0;

foreach ($brackets as $bracket) {

    if ($bracket['status'] === 'Active') {
        $activeBrackets++;
    } else {
        $inactiveBrackets++;
    }
}

include '../includes/header.php';
?>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">

    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid p-3 p-lg-4">

        <!-- HEADER -->

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

            <div>
                <h3 class="fw-bold mb-1">SSS Contribution Table</h3>

                <p class="text-muted mb-0">
                    Manage Regular SS, MPF and employer EC contribution schedules.
                </p>
            </div>

            <div class="d-flex gap-2">

                <a href="statutory_settings.php"
                   class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>
                    Back
                </a>

                <button class="btn btn-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#addBracketModal">

                    <i class="bi bi-plus-circle me-1"></i>
                    Add Bracket

                </button>

            </div>

        </div>

        <!-- ALERTS -->

        <?php if ($success): ?>

            <div class="alert alert-success alert-dismissible fade show">
                <?= htmlspecialchars($success) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"></button>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="alert alert-danger alert-dismissible fade show">
                <?= htmlspecialchars($error) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"></button>
            </div>

        <?php endif; ?>

        <!-- SUMMARY -->

        <div class="row g-3 mb-4">

            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="text-muted small">Total Brackets</div>
                        <h3 class="fw-bold mb-0">
                            <?= $totalBrackets ?>
                        </h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="text-muted small">Active Brackets</div>
                        <h3 class="fw-bold text-success mb-0">
                            <?= $activeBrackets ?>
                        </h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="text-muted small">Inactive Brackets</div>
                        <h3 class="fw-bold text-secondary mb-0">
                            <?= $inactiveBrackets ?>
                        </h3>
                    </div>
                </div>
            </div>

        </div>

        <!-- INFORMATION -->

        <div class="alert alert-info">

            <i class="bi bi-info-circle me-2"></i>

            SSS consists of Regular SS and MPF contributions.
            Employee shares are deducted from payroll, while employer
            shares and EC are employer-paid components.

        </div>

        <!-- SEARCH -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <form method="GET" class="row g-3 align-items-end">

                    <div class="col-md-9">

                        <label class="form-label fw-semibold">
                            Search Contribution Bracket
                        </label>

                        <input type="text"
                               name="search"
                               class="form-control"
                               placeholder="Search MSC, salary range, or effective date..."
                               value="<?= htmlspecialchars($search) ?>">

                    </div>

                    <div class="col-md-3">

                        <button type="submit"
                                class="btn btn-primary w-100">

                            <i class="bi bi-search me-1"></i>
                            Search

                        </button>

                    </div>

                </form>

            </div>

        </div>

        <!-- TABLE -->

        <div class="card border-0 shadow-sm">

            <div class="card-header bg-white py-3">

                <h5 class="fw-semibold mb-0">
                    SSS Salary Credit Schedule
                </h5>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover table-bordered align-middle">

                        <thead class="table-light text-nowrap">

                            <tr>

                                <th>Salary Range</th>
                                <th>MSC</th>
                                <th>Regular MSC</th>
                                <th>MPF MSC</th>

                                <th>EE Regular</th>
                                <th>ER Regular</th>

                                <th>EE MPF</th>
                                <th>ER MPF</th>

                                <th>EC</th>
                                <th>Effective Date</th>
                                <th>Status</th>
                                <th>Action</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($brackets)): ?>

                                <tr>
                                    <td colspan="12"
                                        class="text-center py-5 text-muted">

                                        <i class="bi bi-table fs-1"></i>

                                        <p class="mt-2 mb-0">
                                            No contribution brackets found.
                                        </p>

                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($brackets as $bracket): ?>

                                    <tr>

                                        <td class="text-nowrap">

                                            ₱<?= number_format(
                                                (float)$bracket['salary_range_from'],
                                                2
                                            ) ?>

                                            -

                                            <?php if ($bracket['salary_range_to'] !== null): ?>

                                                ₱<?= number_format(
                                                    (float)$bracket['salary_range_to'],
                                                    2
                                                ) ?>

                                            <?php else: ?>

                                                Above

                                            <?php endif; ?>

                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['monthly_salary_credit'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['regular_msc'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['mpf_msc'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['employee_regular_share'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['employer_regular_share'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['employee_mpf_share'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['employer_mpf_share'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            ₱<?= number_format(
                                                (float)$bracket['employer_ec_share'],
                                                2
                                            ) ?>
                                        </td>

                                        <td class="text-nowrap">
                                            <?= htmlspecialchars(
                                                $bracket['effective_date']
                                            ) ?>
                                        </td>

                                        <td>

                                            <?php if ($bracket['status'] === 'Active'): ?>

                                                <span class="badge bg-success">
                                                    Active
                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-secondary">
                                                    Inactive
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <a href="sss_contributions.php?toggle=<?= (int)$bracket['contribution_id'] ?>&token=<?= urlencode($_SESSION['csrf_token']) ?>"
                                               class="btn btn-sm btn-outline-secondary"
                                               onclick="return confirm('Change the status of this bracket?')"
                                               title="Toggle Status">

                                                <i class="bi bi-arrow-repeat"></i>

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <!-- REMINDER -->

        <div class="alert alert-warning mt-4">

            <i class="bi bi-exclamation-triangle me-2"></i>

            <strong>Reminder:</strong>

            Contribution records are currently maintained as a reference
            schedule. They will only affect payroll once the payroll
            computation engine is integrated and validated.

        </div>

    </div>

</div>

<!-- ADD BRACKET MODAL -->

<div class="modal fade" id="addBracketModal" tabindex="-1">

    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title fw-bold">
                        Add SSS Contribution Bracket
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Compensation Range From
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="salary_range_from"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Compensation Range To
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="salary_range_to"
                                   class="form-control">

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Monthly Salary Credit
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="monthly_salary_credit"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Regular MSC
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="regular_msc"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                MPF MSC
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="mpf_msc"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Employee Regular Share
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="employee_regular_share"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Employer Regular Share
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="employer_regular_share"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Employee MPF Share
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="employee_mpf_share"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Employer MPF Share
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="employer_mpf_share"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Employer EC Share
                            </label>

                            <input type="number"
                                   step="0.01"
                                   name="employer_ec_share"
                                   class="form-control"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Effective Date
                            </label>

                            <input type="date"
                                   name="effective_date"
                                   class="form-control"
                                   required>

                        </div>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-light"
                            data-bs-dismiss="modal">
                        Cancel
                    </button>

                    <button type="submit"
                            class="btn btn-primary">

                        <i class="bi bi-save me-1"></i>
                        Save Bracket

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php include '../includes/footer.php'; ?>

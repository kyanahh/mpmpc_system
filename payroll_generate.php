<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['Administrator', 'Payroll Staff']);

$pageTitle = 'Payroll Generation';
$currentPage = 'payroll_generate';
$basePath = '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$message = '';
$messageType = 'info';

$selectedPeriodId = (int)($_GET['period_id'] ?? $_POST['period_id'] ?? 0);

function pg_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function pg_money($value)
{
    return '₱' . number_format((float)$value, 2);
}

function pg_get_period(mysqli $conn, int $periodId)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM payroll_periods
        WHERE payroll_period_id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $periodId);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $result ?: null;
}

function pg_get_setting(mysqli $conn, string $table, string $date)
{
    $allowedTables = [
        'philhealth_contribution_settings',
        'pagibig_contribution_settings'
    ];

    if (!in_array($table, $allowedTables, true)) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT *
        FROM `$table`
        WHERE status = 'Active'
          AND effective_date <= ?
        ORDER BY effective_date DESC
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('s', $date);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $result ?: null;
}

function pg_get_sss(mysqli $conn, float $salary, string $date)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM sss_contribution_table
        WHERE status = 'Active'
          AND effective_date <= ?
          AND salary_range_from <= ?
          AND (
                salary_range_to IS NULL
                OR salary_range_to >= ?
              )
        ORDER BY effective_date DESC, salary_range_from DESC
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('sdd', $date, $salary, $salary);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $result ?: null;
}

function pg_get_attendance(
    mysqli $conn,
    int $employeeId,
    string $startDate,
    string $endDate
) {
    $stmt = $conn->prepare("
        SELECT

            COUNT(
                CASE
                    WHEN attendance_status IN (
                        'Present',
                        'Late',
                        'Incomplete'
                    )
                    AND total_hours > 0
                    THEN 1
                END
            ) AS days_worked,

            COALESCE(SUM(total_hours), 0) AS hours_worked,

            COALESCE(SUM(overtime_hours), 0) AS overtime_hours,

            COALESCE(SUM(late_minutes), 0) AS late_minutes,

            COALESCE(SUM(undertime_minutes), 0)
                AS undertime_minutes,

            COUNT(
                CASE
                    WHEN attendance_status = 'Absent'
                    THEN 1
                END
            ) AS absent_days

        FROM attendance

        WHERE employee_id = ?
          AND attendance_date BETWEEN ? AND ?
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('iss', $employeeId, $startDate, $endDate);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $result ?: null;
}

function pg_log(mysqli $conn, string $description)
{
    if (function_exists('logActivity')) {
        logActivity(
            $_SESSION['user_id'] ?? null,
            'Create',
            'Payroll',
            null,
            $description
        );
    }
}

/*
========================================================
LOAD PAYROLL PERIODS
========================================================
*/

$periods = [];

$periodResult = $conn->query("
    SELECT *
    FROM payroll_periods
    ORDER BY start_date DESC
");

if ($periodResult) {
    while ($row = $periodResult->fetch_assoc()) {
        $periods[] = $row;
    }
}

$selectedPeriod = $selectedPeriodId > 0
    ? pg_get_period($conn, $selectedPeriodId)
    : null;

/*
========================================================
GENERATE PAYROLL
========================================================
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['generate_payroll'])
) {

    if (
        empty($_POST['csrf_token'])
        || !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {

        $message = 'Invalid security token. Please refresh the page.';
        $messageType = 'danger';

    } else {

        $periodId = (int)($_POST['period_id'] ?? 0);
        $period = pg_get_period($conn, $periodId);

        if (!$period) {

            $message = 'The selected payroll period could not be found.';
            $messageType = 'danger';

        } elseif (
            !in_array(
                $period['payroll_status'],
                ['Draft', 'Processing'],
                true
            )
        ) {

            $message = 'Payroll generation is only allowed for Draft or Processing periods.';
            $messageType = 'danger';

        } else {

            $startDate = $period['start_date'];
            $endDate = $period['end_date'];

            $generatedCount = 0;
            $skippedCount = 0;

            $philhealthSettings = pg_get_setting(
                $conn,
                'philhealth_contribution_settings',
                $endDate
            );

            $pagibigSettings = pg_get_setting(
                $conn,
                'pagibig_contribution_settings',
                $endDate
            );

            $conn->begin_transaction();

            try {

                /*
                LOAD ACTIVE EMPLOYEES
                */

                $employeeResult = $conn->query("
                    SELECT
                        employee_id,
                        employee_code,
                        first_name,
                        middle_name,
                        last_name,
                        suffix,
                        salary_type,
                        basic_salary,
                        status

                    FROM employees

                    WHERE status = 'Active'

                    ORDER BY last_name, first_name
                ");

                if (!$employeeResult) {
                    throw new Exception(
                        'Unable to retrieve employees.'
                    );
                }

                /*
                PAYROLL INSERT
                */

                $insertPayroll = $conn->prepare("
                    INSERT INTO payroll_records (
                        payroll_period_id,
                        employee_id,
                        salary_type,
                        basic_salary,
                        days_worked,
                        hours_worked,
                        overtime_hours,
                        late_minutes,
                        undertime_minutes,
                        gross_pay,
                        total_deductions,
                        net_pay,
                        payroll_status,
                        generated_by,
                        generated_at
                    )

                    VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        'Draft', ?, NOW()
                    )
                ");

                if (!$insertPayroll) {
                    throw new Exception(
                        'Unable to prepare payroll insertion.'
                    );
                }

                /*
                STATUTORY INSERT
                */

                $insertStatutory = $conn->prepare("
                    INSERT INTO payroll_statutory_deductions (
                        payroll_id,
                        employee_id,
                        sss_employee_share,
                        sss_employer_share,
                        sss_employer_ec_share,
                        philhealth_employee_share,
                        philhealth_employer_share,
                        pagibig_employee_share,
                        pagibig_employer_share,
                        bir_withholding_tax,
                        total_employee_deductions,
                        total_employer_contributions
                    )

                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                if (!$insertStatutory) {
                    throw new Exception(
                        'Unable to prepare statutory deduction insertion.'
                    );
                }

                /*
                PROCESS EMPLOYEES
                */

                while ($employee = $employeeResult->fetch_assoc()) {

                    $employeeId = (int)$employee['employee_id'];
                    $salaryType = $employee['salary_type'];
                    $basicSalary = (float)$employee['basic_salary'];

                    /*
                    CHECK EXISTING PAYROLL
                    */

                    $check = $conn->prepare("
                        SELECT payroll_id

                        FROM payroll_records

                        WHERE payroll_period_id = ?
                          AND employee_id = ?

                        LIMIT 1
                    ");

                    if (!$check) {
                        throw new Exception(
                            'Unable to check existing payroll.'
                        );
                    }

                    $check->bind_param('ii', $periodId, $employeeId);
                    $check->execute();

                    $existing = $check->get_result()->fetch_assoc();
                    $check->close();

                    if ($existing) {
                        $skippedCount++;
                        continue;
                    }

                    /*
                    ATTENDANCE
                    */

                    $attendance = pg_get_attendance(
                        $conn,
                        $employeeId,
                        $startDate,
                        $endDate
                    );

                    if (!$attendance) {
                        throw new Exception(
                            'Unable to retrieve attendance for '
                            . $employee['employee_code']
                        );
                    }

                    $daysWorked = (float)$attendance['days_worked'];
                    $hoursWorked = (float)$attendance['hours_worked'];
                    $overtimeHours = (float)$attendance['overtime_hours'];
                    $lateMinutes = (int)$attendance['late_minutes'];
                    $undertimeMinutes =
                        (int)$attendance['undertime_minutes'];

                    $absentDays = (float)$attendance['absent_days'];

                    /*
                    BASIC PAY
                    */

                    $basePay = 0;
                    $hourlyRate = 0;
                    $dailyRate = 0;

                    if ($salaryType === 'Monthly') {

                        /*
                        Semi-monthly basic salary.
                        */

                        $basePay = $basicSalary / 2;

                        /*
                        Preliminary hourly rate based on
                        26-day divisor and 8-hour workday.
                        */

                        $dailyRate = $basicSalary / 26;
                        $hourlyRate = $dailyRate / 8;

                    } elseif ($salaryType === 'Daily') {

                        $dailyRate = $basicSalary;
                        $basePay = $dailyRate * $daysWorked;
                        $hourlyRate = $dailyRate / 8;

                    } elseif ($salaryType === 'Hourly') {

                        $hourlyRate = $basicSalary;
                        $basePay = $hourlyRate * $hoursWorked;

                    } else {

                        $skippedCount++;
                        continue;
                    }

                    /*
                    OVERTIME
                    */

                    $overtimePay =
                        $overtimeHours
                        * $hourlyRate
                        * 1.25;

                    /*
                    GROSS PAY
                    */

                    $grossPay = $basePay + $overtimePay;

                    /*
                    ATTENDANCE DEDUCTIONS
                    */

                    $absenceDeduction = 0;

                    if ($salaryType === 'Monthly') {

                        $absenceDeduction =
                            $absentDays
                            * ($basicSalary / 26);
                    }

                    $lateDeduction =
                        ($lateMinutes / 60)
                        * $hourlyRate;

                    $undertimeDeduction =
                        ($undertimeMinutes / 60)
                        * $hourlyRate;

                    /*
                    ========================================================
                    SSS
                    ========================================================
                    */

                    $sssEmployee = 0;
                    $sssEmployer = 0;
                    $sssEC = 0;

                    /*
                    Use monthly salary as the bracket basis
                    for monthly employees.
                    */

                    $sssSalaryBasis = $salaryType === 'Monthly'
                        ? $basicSalary
                        : $grossPay;

                    $sss = pg_get_sss(
                        $conn,
                        $sssSalaryBasis,
                        $endDate
                    );

                    if ($sss) {

                        /*
                        Retrieved values represent monthly contributions.
                        Split into two payroll cutoffs.
                        */

                        $sssEmployee = round(
                            (float)($sss['employee_share'] ?? 0) / 2,
                            2
                        );

                        $sssEmployer = round(
                            (float)($sss['employer_share'] ?? 0) / 2,
                            2
                        );

                        $sssEC = round(
                            (float)($sss['employer_ec_share'] ?? 0) / 2,
                            2
                        );
                    }

                 /*
                ========================================================
                PHILHEALTH
                ========================================================
                */

                $philhealthEmployee = 0;
                $philhealthEmployer = 0;

                if ($philhealthSettings) {

                    $premiumRate = (float)$philhealthSettings['premium_rate'];

                    $employeeRate = (float)$philhealthSettings['employee_share_rate'];

                    $employerRate = (float)$philhealthSettings['employer_share_rate'];

                    /*
                    Monthly employees use monthly salary.
                    Other employees use generated gross pay.
                    */

                    $salaryBase = $salaryType === 'Monthly'
                        ? $basicSalary
                        : $grossPay;

                    /*
                    Apply salary limits.
                    */

                    if (
                        $philhealthSettings['minimum_monthly_salary'] !== null
                    ) {

                        $salaryBase = max(
                            $salaryBase,
                            (float)$philhealthSettings['minimum_monthly_salary']
                        );
                    }

                    if (
                        $philhealthSettings['maximum_monthly_salary'] !== null
                    ) {

                        $salaryBase = min(
                            $salaryBase,
                            (float)$philhealthSettings['maximum_monthly_salary']
                        );
                    }

                    /*
                    Calculate monthly total premium.
                    Rates are stored as percentages.
                    Example: 5.00 means 5%, not 500%.
                    */

                    $philhealthTotal = $salaryBase * ($premiumRate / 100);

                    /*
                    Apply contribution limits.
                    */

                    if (
                        $philhealthSettings['minimum_contribution'] !== null
                    ) {

                        $philhealthTotal = max(
                            $philhealthTotal,
                            (float)$philhealthSettings['minimum_contribution']
                        );
                    }

                    if (
                        $philhealthSettings['maximum_contribution'] !== null
                    ) {

                        $philhealthTotal = min(
                            $philhealthTotal,
                            (float)$philhealthSettings['maximum_contribution']
                        );
                    }

                    /*
                    Calculate the monthly employee and employer shares
                    using their configured percentage rates.
                    */

                    $philhealthEmployeeMonthly = $salaryBase * ($employeeRate / 100);

                    $philhealthEmployerMonthly = $salaryBase * ($employerRate / 100);

                    /*
                    Apply the contribution limits proportionally
                    if the total premium was capped.
                    */

                    if ($premiumRate > 0) {

                        $philhealthEmployeeMonthly =
                            $philhealthTotal * ($employeeRate / $premiumRate);

                        $philhealthEmployerMonthly =
                            $philhealthTotal * ($employerRate / $premiumRate);
                    }

                    /*
                    Split monthly contribution between two payroll periods.
                    */

                    $philhealthEmployee = round(
                        $philhealthEmployeeMonthly / 2,
                        2
                    );

                    $philhealthEmployer = round(
                        $philhealthEmployerMonthly / 2,
                        2
                    );
                }
                    /*
                    PAG-IBIG
                    */

                    $pagibigEmployee = 0;
                    $pagibigEmployer = 0;

                    if ($pagibigSettings) {

                        $threshold =
                            (float)$pagibigSettings[
                                'salary_threshold'
                            ];

                        $employeeBelow =
                            (float)$pagibigSettings[
                                'employee_rate_below_threshold'
                            ];

                        $employeeAbove =
                            (float)$pagibigSettings[
                                'employee_rate_above_threshold'
                            ];

                        $employerRate =
                            (float)$pagibigSettings[
                                'employer_rate'
                            ];

                        $maxFundSalary =
                            (float)$pagibigSettings[
                                'maximum_fund_salary'
                            ];

                        $pagibigBase = $salaryType === 'Monthly'
                            ? $basicSalary
                            : $grossPay;

                        if (
                            $maxFundSalary > 0
                            && $pagibigBase > $maxFundSalary
                        ) {

                            $pagibigBase = $maxFundSalary;
                        }

                        $employeeRate = $pagibigBase <= $threshold
                            ? $employeeBelow
                            : $employeeAbove;

                        /*
                        Split contribution across two cutoffs.
                        */

                        $pagibigEmployee = round(
                            ($pagibigBase * $employeeRate) / 2,
                            2
                        );

                        $pagibigEmployer = round(
                            ($pagibigBase * $employerRate) / 2,
                            2
                        );
                    }

                  /*
                    ========================================================
                    BIR WITHHOLDING TAX
                    ========================================================
                    */

                    $withholdingTax = 0;

                    /*
                    Taxable compensation for this test calculation:
                    Gross pay less mandatory employee contributions.
                    */

                    $taxableCompensation = max(
                        0,
                        $grossPay
                        - $sssEmployee
                        - $philhealthEmployee
                        - $pagibigEmployee
                    );

                    /*
                    Retrieve the applicable Semi-Monthly tax bracket.
                    */

                    $taxStmt = $conn->prepare("
                        SELECT *
                        FROM bir_tax_tables
                        WHERE status = 'Active'
                        AND tax_period = 'Semi-Monthly'
                        AND effective_date <= ?
                        AND compensation_from <= ?
                        AND (
                                compensation_to IS NULL
                                OR compensation_to >= ?
                            )
                        ORDER BY effective_date DESC, compensation_from DESC
                        LIMIT 1
                    ");

                    if ($taxStmt) {

                        $taxStmt->bind_param(
                            'sdd',
                            $endDate,
                            $taxableCompensation,
                            $taxableCompensation
                        );

                        $taxStmt->execute();

                        $taxBracket = $taxStmt
                            ->get_result()
                            ->fetch_assoc();

                        $taxStmt->close();

                        if ($taxBracket) {

                            $baseTax = (float)$taxBracket['base_tax'];

                            $excessRate = (float)$taxBracket['excess_rate'];

                            $excessOver = (float)$taxBracket['excess_over'];

                            /*
                            Compute tax based on the selected bracket.
                            */

                            $excessAmount = max(
                                0,
                                $taxableCompensation - $excessOver
                            );

                            $withholdingTax = round(
                                $baseTax + ($excessAmount * $excessRate),
                                2
                            );
                        }
                    }

                    /*
                    TOTAL EMPLOYEE DEDUCTIONS
                    */

                    $totalEmployeeDeductions =

                        $sssEmployee
                        + $philhealthEmployee
                        + $pagibigEmployee
                        + $withholdingTax
                        + $absenceDeduction
                        + $lateDeduction
                        + $undertimeDeduction;

                    /*
                    TOTAL EMPLOYER CONTRIBUTIONS
                    */

                    $totalEmployerContributions =

                        $sssEmployer
                        + $sssEC
                        + $philhealthEmployer
                        + $pagibigEmployer;

                    /*
                    NET PAY
                    */

                    $netPay = max(
                        0,
                        $grossPay - $totalEmployeeDeductions
                    );

                    /*
                    INSERT PAYROLL RECORD
                    */

                    $generatedBy = (int)(
                        $_SESSION['user_id'] ?? 0
                    );

                    $insertPayroll->bind_param(
                        'iisddddiidddi',
                        $periodId,
                        $employeeId,
                        $salaryType,
                        $basicSalary,
                        $daysWorked,
                        $hoursWorked,
                        $overtimeHours,
                        $lateMinutes,
                        $undertimeMinutes,
                        $grossPay,
                        $totalEmployeeDeductions,
                        $netPay,
                        $generatedBy
                    );

                    if (!$insertPayroll->execute()) {

                        throw new Exception(
                            'Payroll insertion failed: '
                            . $insertPayroll->error
                        );
                    }

                    $payrollId = $insertPayroll->insert_id;

                    /*
                    INSERT STATUTORY RECORD
                    */

                    $insertStatutory->bind_param(
                        'iidddddddddd',
                        $payrollId,
                        $employeeId,
                        $sssEmployee,
                        $sssEmployer,
                        $sssEC,
                        $philhealthEmployee,
                        $philhealthEmployer,
                        $pagibigEmployee,
                        $pagibigEmployer,
                        $withholdingTax,
                        $totalEmployeeDeductions,
                        $totalEmployerContributions
                    );

                    if (!$insertStatutory->execute()) {

                        throw new Exception(
                            'Statutory insertion failed: '
                            . $insertStatutory->error
                        );
                    }

                    $generatedCount++;
                }

                /*
                UPDATE PAYROLL PERIOD STATUS
                */

                $updatePeriod = $conn->prepare("
                    UPDATE payroll_periods
                    SET payroll_status = 'Processing'
                    WHERE payroll_period_id = ?
                ");

                if (!$updatePeriod) {
                    throw new Exception(
                        'Unable to update payroll period.'
                    );
                }

                $updatePeriod->bind_param('i', $periodId);
                $updatePeriod->execute();
                $updatePeriod->close();

                $insertPayroll->close();
                $insertStatutory->close();

                $conn->commit();

                $message =
                    "Payroll generation completed. "
                    . "Generated: {$generatedCount} employee(s). "
                    . "Skipped: {$skippedCount} employee(s).";

                if (!$philhealthSettings) {
                    $message .= ' PhilHealth settings were not found.';
                }

                if (!$pagibigSettings) {
                    $message .= ' Pag-IBIG settings were not found.';
                }

                $message .=
                    ' BIR withholding tax is preliminarily calculated using the configured semi-monthly tax brackets.';
                $messageType = 'success';

                pg_log(
                    $conn,
                    'Generated payroll for '
                    . $period['period_name']
                );

                $selectedPeriodId = $periodId;
                $selectedPeriod = pg_get_period(
                    $conn,
                    $periodId
                );

            } catch (Throwable $e) {

                $conn->rollback();

                $message =
                    'Payroll generation failed: '
                    . $e->getMessage();

                $messageType = 'danger';
            }
        }
    }
}

/*
========================================================
LOAD PAYROLL RECORDS
========================================================
*/

$payrollList = [];

if ($selectedPeriod) {
    $stmt = $conn->prepare("
        SELECT
            pr.*,
            e.employee_code,
            e.first_name,
            e.middle_name,
            e.last_name,
            e.suffix,

            psd.sss_employee_share,
            psd.sss_employer_share,
            psd.sss_employer_ec_share,
            psd.philhealth_employee_share,
            psd.philhealth_employer_share,
            psd.pagibig_employee_share,
            psd.pagibig_employer_share,
            psd.bir_withholding_tax

        FROM payroll_records pr

        INNER JOIN employees e
            ON e.employee_id = pr.employee_id

        LEFT JOIN payroll_statutory_deductions psd
            ON psd.payroll_id = pr.payroll_id

        WHERE pr.payroll_period_id = ?

        ORDER BY e.last_name, e.first_name
    ");

    if ($stmt) {

        $stmt->bind_param('i', $selectedPeriodId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $payrollList[] = $row;
        }

        $stmt->close();
    }
}

/*
========================================================
PREPARE PAYROLL DETAILS FOR MODALS
========================================================
*/

$payrollDetails = [];

if ($selectedPeriod) {

    foreach ($payrollList as $row) {

        $employeeId = (int)$row['employee_id'];

        $attendanceDetails = pg_get_attendance(
            $conn,
            $employeeId,
            $selectedPeriod['start_date'],
            $selectedPeriod['end_date']
        );

        $attendanceDetails = $attendanceDetails ?: [];

        $daysWorked = (float)($row['days_worked'] ?? 0);
        $hoursWorked = (float)($row['hours_worked'] ?? 0);
        $overtimeHours = (float)($row['overtime_hours'] ?? 0);
        $lateMinutes = (float)($row['late_minutes'] ?? 0);
        $undertimeMinutes = (float)($row['undertime_minutes'] ?? 0);

        $absentDays = (float)(
            $attendanceDetails['absent_days'] ?? 0
        );

        $basicSalary = (float)$row['basic_salary'];
        $salaryType = $row['salary_type'];

        $hourlyRate = 0;
        $dailyRate = 0;
        $basePay = 0;

        /*
        BASIC PAY RECONSTRUCTION
        */

        if ($salaryType === 'Monthly') {

            $basePay = $basicSalary / 2;
            $dailyRate = $basicSalary / 26;
            $hourlyRate = $dailyRate / 8;

        } elseif ($salaryType === 'Daily') {

            $dailyRate = $basicSalary;
            $basePay = $dailyRate * $daysWorked;
            $hourlyRate = $dailyRate / 8;

        } elseif ($salaryType === 'Hourly') {

            $hourlyRate = $basicSalary;
            $basePay = $hourlyRate * $hoursWorked;

        }

        /*
        OVERTIME PAY
        */

        $overtimePay =
            $overtimeHours
            * $hourlyRate
            * 1.25;

        /*
        ATTENDANCE DEDUCTIONS
        */

        $absenceDeduction = 0;

        if ($salaryType === 'Monthly') {

            $absenceDeduction =
                $absentDays
                * ($basicSalary / 26);
        }

        $lateDeduction =
            ($lateMinutes / 60)
            * $hourlyRate;

        $undertimeDeduction =
            ($undertimeMinutes / 60)
            * $hourlyRate;

        /*
        STATUTORY CONTRIBUTIONS
        */

        $sssEmployee = (float)(
            $row['sss_employee_share'] ?? 0
        );

        $sssEmployer = (float)(
            $row['sss_employer_share'] ?? 0
        );

        $sssEC = (float)(
            $row['sss_employer_ec_share'] ?? 0
        );

        $philhealthEmployee = (float)(
            $row['philhealth_employee_share'] ?? 0
        );

        $philhealthEmployer = (float)(
            $row['philhealth_employer_share'] ?? 0
        );

        $pagibigEmployee = (float)(
            $row['pagibig_employee_share'] ?? 0
        );

        $pagibigEmployer = (float)(
            $row['pagibig_employer_share'] ?? 0
        );

        $withholdingTax = (float)(
            $row['bir_withholding_tax'] ?? 0
        );

        /*
        STORE DETAILS
        */

        $payrollDetails[$row['payroll_id']] = [

            'days_worked' => $daysWorked,
            'absent_days' => $absentDays,
            'hours_worked' => $hoursWorked,
            'overtime_hours' => $overtimeHours,
            'late_minutes' => $lateMinutes,
            'undertime_minutes' => $undertimeMinutes,

            'base_pay' => $basePay,
            'overtime_pay' => $overtimePay,

            'absence_deduction' => $absenceDeduction,
            'late_deduction' => $lateDeduction,
            'undertime_deduction' => $undertimeDeduction,

            'sss_employee' => $sssEmployee,
            'sss_employer' => $sssEmployer,
            'sss_ec' => $sssEC,

            'philhealth_employee' => $philhealthEmployee,
            'philhealth_employer' => $philhealthEmployer,

            'pagibig_employee' => $pagibigEmployee,
            'pagibig_employer' => $pagibigEmployer,

            'withholding_tax' => $withholdingTax

        ];

    }

}

$totalGross = 0;
$totalDeductions = 0;
$totalNet = 0;

foreach ($payrollList as $row) {

    $totalGross += (float)$row['gross_pay'];

    $totalDeductions +=
        (float)$row['total_deductions'];

    $totalNet += (float)$row['net_pay'];
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="main-content">

<?php include __DIR__ . '/includes/navbar.php'; ?>

<div class="container-fluid py-4">

    <!-- PAGE HEADER -->

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-1">
                <i class="bi bi-calculator text-primary me-2"></i>
                Payroll Generation
            </h2>

            <p class="text-muted mb-0">
                Generate employee payroll based on attendance and configured statutory contributions.
            </p>
        </div>
    </div>

    <!-- MESSAGE -->

    <?php if ($message !== ''): ?>

        <div class="alert alert-<?= pg_e($messageType) ?> alert-dismissible fade show shadow-sm">

            <i class="bi bi-info-circle me-2"></i>

            <?= pg_e($message) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- PERIOD SELECTOR -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-header bg-white border-0 py-3">

            <h5 class="fw-bold mb-0">
                <i class="bi bi-calendar-range text-primary me-2"></i>
                Select Payroll Period
            </h5>

        </div>

        <div class="card-body">

            <form method="GET" action="payroll_generate.php">

                <div class="row g-3 align-items-end">

                    <div class="col-lg-9">

                        <label class="form-label fw-semibold">
                            Payroll Period
                        </label>

                        <select
                            name="period_id"
                            class="form-select"
                            required>

                            <option value="">
                                -- Select Payroll Period --
                            </option>

                            <?php foreach ($periods as $periodOption): ?>

                                <option
                                    value="<?= (int)$periodOption['payroll_period_id'] ?>"
                                    <?= $selectedPeriodId === (int)$periodOption['payroll_period_id'] ? 'selected' : '' ?>>

                                    <?= pg_e($periodOption['period_name']) ?>

                                    (
                                    <?= pg_e(date('M d, Y', strtotime($periodOption['start_date']))) ?>
                                    -
                                    <?= pg_e(date('M d, Y', strtotime($periodOption['end_date']))) ?>
                                    )

                                    | <?= pg_e($periodOption['payroll_status']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-3">

                        <button
                            type="submit"
                            class="btn btn-primary w-100">

                            <i class="bi bi-search me-1"></i>
                            Load Period

                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <?php if ($selectedPeriod): ?>

        <!-- PERIOD SUMMARY -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-body">

                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">

                    <div>

                        <h4 class="fw-bold mb-1">
                            <?= pg_e($selectedPeriod['period_name']) ?>
                        </h4>

                        <small class="text-muted">
                            Selected payroll period
                        </small>

                    </div>

                    <span class="badge bg-<?=
                        $selectedPeriod['payroll_status'] === 'Draft'
                        ? 'warning text-dark'
                        : 'primary'
                    ?> px-3 py-2">

                        <?= pg_e($selectedPeriod['payroll_status']) ?>

                    </span>

                </div>

                <div class="row g-3">

                    <div class="col-md-4">

                        <div class="border rounded-3 p-3 h-100">

                            <div class="text-muted small mb-1">
                                Start Date
                            </div>

                            <h5 class="fw-bold mb-0">

                                <?= pg_e(
                                    date(
                                        'F d, Y',
                                        strtotime($selectedPeriod['start_date'])
                                    )
                                ) ?>

                            </h5>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded-3 p-3 h-100">

                            <div class="text-muted small mb-1">
                                End Date
                            </div>

                            <h5 class="fw-bold mb-0">

                                <?= pg_e(
                                    date(
                                        'F d, Y',
                                        strtotime($selectedPeriod['end_date'])
                                    )
                                ) ?>

                            </h5>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded-3 p-3 h-100">

                            <div class="text-muted small mb-1">
                                Payroll Status
                            </div>

                            <h5 class="fw-bold mb-0">
                                <?= pg_e($selectedPeriod['payroll_status']) ?>
                            </h5>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- GENERATE ACTION -->

        <?php if (
            empty($payrollList)
            && in_array(
                $selectedPeriod['payroll_status'],
                ['Draft', 'Processing'],
                true
            )
        ): ?>

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-body">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

                        <div>

                            <h5 class="fw-bold mb-1">
                                <i class="bi bi-gear text-primary me-2"></i>
                                Generate Payroll
                            </h5>

                            <p class="text-muted mb-0">
                                Generate payroll records for active employees within the selected period.
                            </p>

                        </div>

                        <button
                            type="button"
                            class="btn btn-primary btn-lg"
                            data-bs-toggle="modal"
                            data-bs-target="#generatePayrollModal">

                            <i class="bi bi-calculator me-1"></i>
                            Generate Payroll

                        </button>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <!-- GENERATE PAYROLL CONFIRMATION MODAL -->

        <?php if (
            empty($payrollList)
            && in_array(
                $selectedPeriod['payroll_status'],
                ['Draft', 'Processing'],
                true
            )
        ): ?>

            <div
                class="modal fade"
                id="generatePayrollModal"
                tabindex="-1"
                aria-labelledby="generatePayrollModalLabel"
                aria-hidden="true">

                <div class="modal-dialog modal-dialog-centered">

                    <div class="modal-content border-0 shadow">

                        <!-- MODAL HEADER -->

                        <div class="modal-header">

                            <h5
                                class="modal-title fw-bold"
                                id="generatePayrollModalLabel">

                                <i class="bi bi-calculator text-primary me-2"></i>
                                Confirm Payroll Generation

                            </h5>

                            <button
                                type="button"
                                class="btn-close"
                                data-bs-dismiss="modal"
                                aria-label="Close">
                            </button>

                        </div>

                        <!-- MODAL BODY -->

                        <div class="modal-body">

                            <div class="text-center mb-3">

                                <i class="bi bi-exclamation-circle text-primary display-4"></i>

                            </div>

                            <p class="text-center mb-3">

                                Are you sure you want to generate payroll for the selected payroll period?

                            </p>

                            <div class="alert alert-light border">

                                <div class="fw-semibold mb-1">
                                    <?= pg_e($selectedPeriod['period_name']) ?>
                                </div>

                                <div class="small text-muted">

                                    <?= pg_e(
                                        date(
                                            'F d, Y',
                                            strtotime($selectedPeriod['start_date'])
                                        )
                                    ) ?>

                                    -

                                    <?= pg_e(
                                        date(
                                            'F d, Y',
                                            strtotime($selectedPeriod['end_date'])
                                        )
                                    ) ?>

                                </div>

                            </div>

                            <p class="text-muted small mb-0">

                                Payroll records will be generated for active employees
                                based on their attendance records and payroll computations.

                            </p>

                        </div>

                        <!-- MODAL FOOTER -->

                        <div class="modal-footer">

                            <button
                                type="button"
                                class="btn btn-secondary"
                                data-bs-dismiss="modal">

                                <i class="bi bi-x-circle me-1"></i>
                                Cancel

                            </button>

                            <form
                                method="POST"
                                action="payroll_generate.php">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= pg_e($csrfToken) ?>">

                                <input
                                    type="hidden"
                                    name="period_id"
                                    value="<?= (int)$selectedPeriodId ?>">

                                <button
                                    type="submit"
                                    name="generate_payroll"
                                    value="1"
                                    class="btn btn-primary">

                                    <i class="bi bi-calculator me-1"></i>
                                    Confirm & Generate

                                </button>

                            </form>

                        </div>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <!-- SUMMARY CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-md-4">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <div class="small text-muted">
                            Employees Generated
                        </div>

                        <h3 class="fw-bold mb-0">
                            <?= count($payrollList) ?>
                        </h3>

                        <i class="bi bi-people text-primary fs-4"></i>

                    </div>

                </div>

            </div>

            <div class="col-md-4">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <div class="small text-muted">
                            Total Gross Pay
                        </div>

                        <h3 class="fw-bold text-success mb-0">
                            <?= pg_money($totalGross) ?>
                        </h3>

                    </div>

                </div>

            </div>

            <div class="col-md-4">

                <div class="card border-0 shadow-sm h-100">

                    <div class="card-body">

                        <div class="small text-muted">
                            Total Net Pay
                        </div>

                        <h3 class="fw-bold text-primary mb-0">
                            <?= pg_money($totalNet) ?>
                        </h3>

                    </div>

                </div>

            </div>

        </div>

        <!-- PAYROLL RECORDS -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <h5 class="fw-bold mb-0">

                    <i class="bi bi-table text-primary me-2"></i>
                    Generated Payroll Records

                </h5>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Employee Code</th>
                                <th>Employee</th>
                                <th>Salary Type</th>
                                <th>Basic Salary</th>
                                <th>Days</th>
                                <th>Hours</th>
                                <th>Gross Pay</th>
                                <th>Deductions</th>
                                <th>Net Pay</th>
                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($payrollList)): ?>

                                <tr>

                                    <td colspan="10" class="text-center py-5">

                                        <i class="bi bi-inbox fs-1 text-muted"></i>

                                        <p class="text-muted mt-2 mb-0">

                                            No payroll records generated for this period.

                                        </p>

                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($payrollList as $row): ?>

                                    <tr>

                                        <td>

                                            <span class="fw-semibold">

                                                <?= pg_e($row['employee_code']) ?>

                                            </span>

                                        </td>

                                        <td>

                                            <button
                                                type="button"
                                                class="btn btn-link text-decoration-none fw-semibold p-0 text-start"
                                                data-bs-toggle="modal"
                                                data-bs-target="#payrollDetailsModal<?= (int)$row['payroll_id'] ?>">

                                                <?= pg_e(
                                                    trim(
                                                        $row['first_name']
                                                        . ' '
                                                        . ($row['middle_name'] ?? '')
                                                        . ' '
                                                        . $row['last_name']
                                                        . ' '
                                                        . ($row['suffix'] ?? '')
                                                    )
                                                ) ?>

                                                <i class="bi bi-eye ms-1 small text-muted"></i>

                                            </button>

                                        </td>

                                        <td>
                                            <?= pg_e($row['salary_type']) ?>
                                        </td>

                                        <td>
                                            <?= pg_money($row['basic_salary']) ?>
                                        </td>

                                        <td>

                                            <?= number_format(
                                                (float)$row['days_worked'],
                                                2
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= number_format(
                                                (float)$row['hours_worked'],
                                                2
                                            ) ?>

                                        </td>

                                        <td class="fw-semibold text-success">

                                            <?= pg_money($row['gross_pay']) ?>

                                        </td>

                                        <td>

                                            <?= pg_money(
                                                $row['total_deductions']
                                            ) ?>

                                        </td>

                                        <td class="fw-semibold text-primary">

                                            <?= pg_money($row['net_pay']) ?>

                                        </td>

                                        <td>

                                            <span class="badge bg-secondary">

                                                <?= pg_e($row['payroll_status']) ?>

                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                        <?php if (!empty($payrollList)): ?>

                            <tfoot class="table-light">

                                <tr class="fw-bold">

                                    <td colspan="6" class="text-end">
                                        TOTAL
                                    </td>

                                    <td class="text-success">
                                        <?= pg_money($totalGross) ?>
                                    </td>

                                    <td>
                                        <?= pg_money($totalDeductions) ?>
                                    </td>

                                    <td class="text-primary">
                                        <?= pg_money($totalNet) ?>
                                    </td>

                                    <td></td>

                                </tr>

                            </tfoot>

                        <?php endif; ?>

                    </table>

                </div>

                <!-- EMPLOYEE PAYROLL DETAILS MODALS -->

                <?php foreach ($payrollList as $row): ?>

                    <?php

                        $payrollId = (int)$row['payroll_id'];
                        $details = $payrollDetails[$payrollId];

                        $employeeName = trim(
                            $row['first_name']
                            . ' '
                            . ($row['middle_name'] ?? '')
                            . ' '
                            . $row['last_name']
                            . ' '
                            . ($row['suffix'] ?? '')
                        );

                    ?>

                    <div
                        class="modal fade"
                        id="payrollDetailsModal<?= $payrollId ?>"
                        tabindex="-1"
                        aria-labelledby="payrollDetailsModalLabel<?= $payrollId ?>"
                        aria-hidden="true">

                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">

                            <div class="modal-content border-0 shadow">

                                <!-- HEADER -->

                                <div class="modal-header">

                                    <div>

                                        <h5
                                            class="modal-title fw-bold"
                                            id="payrollDetailsModalLabel<?= $payrollId ?>">

                                            <i class="bi bi-receipt text-primary me-2"></i>
                                            Payroll Details

                                        </h5>

                                        <small class="text-muted">
                                            Payroll computation breakdown
                                        </small>

                                    </div>

                                    <button
                                        type="button"
                                        class="btn-close"
                                        data-bs-dismiss="modal"
                                        aria-label="Close">
                                    </button>

                                </div>

                                <!-- BODY -->

                                <div class="modal-body">

                                    <!-- EMPLOYEE INFORMATION -->

                                    <div class="card border-0 bg-light mb-4">

                                        <div class="card-body">

                                            <div class="row g-3">

                                                <div class="col-md-6">

                                                    <small class="text-muted">
                                                        Employee Name
                                                    </small>

                                                    <div class="fw-bold">
                                                        <?= pg_e($employeeName) ?>
                                                    </div>

                                                </div>

                                                <div class="col-md-6">

                                                    <small class="text-muted">
                                                        Employee Code
                                                    </small>

                                                    <div class="fw-bold">
                                                        <?= pg_e($row['employee_code']) ?>
                                                    </div>

                                                </div>

                                                <div class="col-md-6">

                                                    <small class="text-muted">
                                                        Payroll Period
                                                    </small>

                                                    <div class="fw-semibold">

                                                        <?= pg_e($selectedPeriod['period_name']) ?>

                                                    </div>

                                                </div>

                                                <div class="col-md-6">

                                                    <small class="text-muted">
                                                        Salary Type
                                                    </small>

                                                    <div class="fw-semibold">
                                                        <?= pg_e($row['salary_type']) ?>
                                                    </div>

                                                </div>

                                            </div>

                                        </div>

                                    </div>

                                    <!-- ATTENDANCE SUMMARY -->

                                    <h6 class="fw-bold mb-3">

                                        <i class="bi bi-calendar-check text-primary me-2"></i>
                                        Attendance Summary

                                    </h6>

                                    <div class="row g-3 mb-4">

                                        <div class="col-md-4">

                                            <div class="border rounded-3 p-3 h-100">

                                                <small class="text-muted">
                                                    Days Worked
                                                </small>

                                                <h5 class="fw-bold mb-0">

                                                    <?= number_format(
                                                        $details['days_worked'],
                                                        2
                                                    ) ?>

                                                </h5>

                                            </div>

                                        </div>

                                        <div class="col-md-4">

                                            <div class="border rounded-3 p-3 h-100">

                                                <small class="text-muted">
                                                    Absent Days
                                                </small>

                                                <h5 class="fw-bold text-danger mb-0">

                                                    <?= number_format(
                                                        $details['absent_days'],
                                                        2
                                                    ) ?>

                                                </h5>

                                            </div>

                                        </div>

                                        <div class="col-md-4">

                                            <div class="border rounded-3 p-3 h-100">

                                                <small class="text-muted">
                                                    Total Hours
                                                </small>

                                                <h5 class="fw-bold mb-0">

                                                    <?= number_format(
                                                        $details['hours_worked'],
                                                        2
                                                    ) ?>

                                                    <small class="text-muted">
                                                        hrs
                                                    </small>

                                                </h5>

                                            </div>

                                        </div>

                                        <div class="col-md-4">

                                            <div class="border rounded-3 p-3 h-100">

                                                <small class="text-muted">
                                                    Overtime Hours
                                                </small>

                                                <h5 class="fw-bold text-success mb-0">

                                                    <?= number_format(
                                                        $details['overtime_hours'],
                                                        2
                                                    ) ?>

                                                    <small class="text-muted">
                                                        hrs
                                                    </small>

                                                </h5>

                                            </div>

                                        </div>

                                        <div class="col-md-4">

                                            <div class="border rounded-3 p-3 h-100">

                                                <small class="text-muted">
                                                    Late
                                                </small>

                                                <h5 class="fw-bold text-danger mb-0">

                                                    <?= number_format(
                                                        $details['late_minutes']
                                                    ) ?>

                                                    <small class="text-muted">
                                                        minutes
                                                    </small>

                                                </h5>

                                            </div>

                                        </div>

                                        <div class="col-md-4">

                                            <div class="border rounded-3 p-3 h-100">

                                                <small class="text-muted">
                                                    Undertime
                                                </small>

                                                <h5 class="fw-bold text-danger mb-0">

                                                    <?= number_format(
                                                        $details['undertime_minutes']
                                                    ) ?>

                                                    <small class="text-muted">
                                                        minutes
                                                    </small>

                                                </h5>

                                            </div>

                                        </div>

                                    </div>

                                    <!-- EARNINGS -->

                                    <h6 class="fw-bold mb-3">

                                        <i class="bi bi-wallet2 text-success me-2"></i>
                                        Earnings

                                    </h6>

                                    <div class="table-responsive mb-4">

                                        <table class="table table-sm align-middle">

                                            <tbody>

                                                <tr>

                                                    <td>
                                                        Basic Pay
                                                    </td>

                                                    <td class="text-end fw-semibold">

                                                        <?= pg_money(
                                                            $details['base_pay']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>

                                                        Overtime Pay

                                                        <small class="text-muted">
                                                            (1.25 multiplier)
                                                        </small>

                                                    </td>

                                                    <td class="text-end fw-semibold text-success">

                                                        <?= pg_money(
                                                            $details['overtime_pay']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr class="table-success">

                                                    <td class="fw-bold">
                                                        Gross Pay
                                                    </td>

                                                    <td class="text-end fw-bold">

                                                        <?= pg_money(
                                                            $row['gross_pay']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                            </tbody>

                                        </table>

                                    </div>

                                    <!-- DEDUCTIONS -->

                                    <h6 class="fw-bold mb-3">

                                        <i class="bi bi-dash-circle text-danger me-2"></i>
                                        Employee Deductions

                                    </h6>

                                    <div class="table-responsive mb-4">

                                        <table class="table table-sm align-middle">

                                            <tbody>

                                                <tr>

                                                    <td>
                                                        Absence Deduction
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['absence_deduction']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        Late Deduction
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['late_deduction']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        Undertime Deduction
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['undertime_deduction']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        SSS Employee Share
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['sss_employee']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        PhilHealth Employee Share
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['philhealth_employee']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        Pag-IBIG Employee Share
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['pagibig_employee']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        BIR Withholding Tax
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['withholding_tax']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr class="table-danger">

                                                    <td class="fw-bold">
                                                        Total Deductions
                                                    </td>

                                                    <td class="text-end fw-bold">

                                                        <?= pg_money(
                                                            $row['total_deductions']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                            </tbody>

                                        </table>

                                    </div>

                                    <!-- EMPLOYER CONTRIBUTIONS -->

                                    <h6 class="fw-bold mb-3">

                                        <i class="bi bi-building text-primary me-2"></i>
                                        Employer Contributions

                                    </h6>

                                    <div class="table-responsive mb-4">

                                        <table class="table table-sm align-middle">

                                            <tbody>

                                                <tr>

                                                    <td>
                                                        SSS Employer Share
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['sss_employer']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        SSS Employer EC
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['sss_ec']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        PhilHealth Employer Share
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['philhealth_employer']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                                <tr>

                                                    <td>
                                                        Pag-IBIG Employer Share
                                                    </td>

                                                    <td class="text-end">

                                                        <?= pg_money(
                                                            $details['pagibig_employer']
                                                        ) ?>

                                                    </td>

                                                </tr>

                                            </tbody>

                                        </table>

                                    </div>

                                    <!-- NET PAY -->

                                    <div class="card border-primary mb-3">

                                        <div class="card-body">

                                            <div class="row g-3">

                                                <div class="col-md-6">

                                                    <small class="text-muted">
                                                        Gross Pay
                                                    </small>

                                                    <h5 class="fw-bold mb-0">

                                                        <?= pg_money(
                                                            $row['gross_pay']
                                                        ) ?>

                                                    </h5>

                                                </div>

                                                <div class="col-md-6">

                                                    <small class="text-muted">
                                                        Total Deductions
                                                    </small>

                                                    <h5 class="fw-bold text-danger mb-0">

                                                        <?= pg_money(
                                                            $row['total_deductions']
                                                        ) ?>

                                                    </h5>

                                                </div>

                                            </div>

                                            <hr>

                                            <div class="d-flex justify-content-between align-items-center">

                                                <div>

                                                    <small class="text-muted">
                                                        NET PAY
                                                    </small>

                                                    <h3 class="fw-bold text-primary mb-0">

                                                        <?= pg_money(
                                                            $row['net_pay']
                                                        ) ?>

                                                    </h3>

                                                </div>

                                                <i class="bi bi-wallet-fill text-primary fs-1"></i>

                                            </div>

                                        </div>

                                    </div>

                                    <!-- NOTE -->

                                    <div class="alert alert-warning mb-0">

                                        <small>

                                            <i class="bi bi-info-circle me-2"></i>

                                            This breakdown reflects the preliminary
                                            payroll computation currently implemented
                                            in the system. BIR withholding tax is not
                                            automatically computed.

                                        </small>

                                    </div>

                                </div>

                                <!-- FOOTER -->

                                <div class="modal-footer">

                                    <button
                                        type="button"
                                        class="btn btn-secondary"
                                        data-bs-dismiss="modal">

                                        <i class="bi bi-x-circle me-1"></i>
                                        Close

                                    </button>

                                </div>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

        <!-- COMPUTATION NOTES -->

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white py-3">

                <h5 class="fw-bold mb-0">

                    <i class="bi bi-info-circle text-primary me-2"></i>
                    Payroll Computation Notes

                </h5>

            </div>

            <div class="card-body">

                <ul class="mb-0">

                    <li>
                        Attendance records are retrieved using the selected payroll period's start and end dates.
                    </li>

                    <li>
                        Existing payroll records are not duplicated.
                    </li>

                    <li>
                        Monthly employees receive half of their monthly basic salary for the semi-monthly cutoff before applicable attendance deductions.
                    </li>

                    <li>
                        Daily employees are computed using recorded qualifying attendance days.
                    </li>

                    <li>
                        Hourly employees are computed using recorded attendance hours.
                    </li>

                    <li>
                        Overtime currently uses the preliminary 1.25 multiplier.
                    </li>

                    <li>
                        Monthly absence deductions use the preliminary monthly salary divided by 26.
                    </li>

                    <li>
                        Late and undertime deductions are calculated using the preliminary hourly rate.
                    </li>

                    <li>
                        SSS contributions are retrieved using the configured salary contribution table.
                    </li>

                    <li>
                        PhilHealth and Pag-IBIG contributions depend on configured contribution settings.
                    </li>

                    <li>
                        Employer contributions are stored separately from employee deductions.
                    </li>

                    <li>
                        BIR withholding tax is preliminarily calculated using the configured semi-monthly tax brackets based on taxable compensation, less applicable employee mandatory contributions.
                    </li>

                    <li>
                        Generated payroll records are initially saved as Draft.
                    </li>

                </ul>

            </div>

        </div>

    <?php endif; ?>

</div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
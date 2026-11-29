<?php

/* =====================================================
   PAYROLL STAFF ACCESS
===================================================== */

require_once 'includes/auth.php';

/* =====================================================
   PAGE SETTINGS
===================================================== */

$pageTitle = 'Employees';
$currentPage = 'employees_payroll';

/* =====================================================
   SEARCH
===================================================== */

$search = trim($_GET['search'] ?? '');

/* =====================================================
   FETCH EMPLOYEES
===================================================== */

$sql = "
    SELECT
        e.employee_id,
        e.employee_code,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.department_id,
        e.position,
        e.employment_type,
        e.hire_date,
        e.salary_type,
        e.basic_salary,
        e.status,
        d.department_name
    FROM employees e
    LEFT JOIN departments d
        ON e.department_id = d.department_id
";

$params = [];
$types = '';

if ($search !== '') {

    $sql .= "
        WHERE
            e.employee_code LIKE ?
            OR e.first_name LIKE ?
            OR e.middle_name LIKE ?
            OR e.last_name LIKE ?
            OR e.position LIKE ?
            OR d.department_name LIKE ?
    ";

    $searchTerm = '%' . $search . '%';

    $params = [
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm
    ];

    $types = 'ssssss';
}

$sql .= "
    ORDER BY
        e.last_name ASC,
        e.first_name ASC
";

/* =====================================================
   EXECUTE QUERY
===================================================== */

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database query failed.");
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$totalEmployees = $result->num_rows;

/* =====================================================
   HELPER
===================================================== */

if (!function_exists('payrollEmployeeEscape')) {

    function payrollEmployeeEscape($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }

}

/* =====================================================
   REUSABLE LAYOUT HEADER
===================================================== */

require_once 'includes/layout_header.php';

?>

<!-- =====================================================
     PAGE HEADER
===================================================== -->

<div class="d-flex flex-wrap justify-content-between
            align-items-center mb-4">

    <div>

        <h4 class="fw-bold mb-1">
            Employees
        </h4>

        <p class="text-muted mb-0">

            Employee information required for payroll
            operations.

        </p>

    </div>

</div>


<!-- =====================================================
     EMPLOYEE SUMMARY
===================================================== -->

<div class="row g-3 mb-4">

    <div class="col-sm-6 col-xl-3">

        <div class="card stat-card shadow-sm">

            <div class="card-body">

                <div class="d-flex
                            justify-content-between
                            align-items-center">

                    <div>

                        <p class="text-muted mb-1">
                            Employees Listed
                        </p>

                        <h3 class="fw-bold mb-0">

                            <?= number_format($totalEmployees) ?>

                        </h3>

                    </div>

                    <div class="text-primary fs-3">

                        <i class="bi bi-people"></i>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     EMPLOYEE DIRECTORY
===================================================== -->

<div class="card border-0 shadow-sm mb-4">

    <!-- CARD HEADER -->

    <div class="card-header bg-white py-3">

        <div class="d-flex flex-wrap
                    justify-content-between
                    align-items-center gap-3">

            <div>

                <h5 class="fw-bold mb-1">

                    <i class="bi bi-people
                               text-primary me-2"></i>

                    Employee Directory

                </h5>

                <small class="text-muted">

                    Employee information available
                    for payroll processing.

                </small>

            </div>


            <!-- SEARCH -->

            <form method="GET"
                  class="d-flex gap-2"
                  style="max-width: 400px; width: 100%;">

                <input
                    type="text"
                    name="search"
                    class="form-control"
                    placeholder="Search employees..."
                    value="<?= payrollEmployeeEscape($search) ?>"
                >

                <button
                    type="submit"
                    class="btn btn-primary"
                    title="Search"
                >

                    <i class="bi bi-search"></i>

                </button>

                <?php if ($search !== ''): ?>

                    <a
                        href="employees.php"
                        class="btn btn-outline-secondary"
                        title="Clear search"
                    >

                        <i class="bi bi-x-lg"></i>

                    </a>

                <?php endif; ?>

            </form>

        </div>

    </div>


    <!-- CARD BODY -->

    <div class="card-body p-0">

        <div class="table-responsive">

            <table class="table table-hover
                          align-middle mb-0">

                <thead class="table-light">

                    <tr>

                        <th class="px-3">
                            Employee
                        </th>

                        <th>
                            Department
                        </th>

                        <th>
                            Position
                        </th>

                        <th>
                            Employment Type
                        </th>

                        <th>
                            Salary Type
                        </th>

                        <th>
                            Basic Salary
                        </th>

                        <th>
                            Status
                        </th>

                    </tr>

                </thead>


                <tbody>

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($employee = $result->fetch_assoc()): ?>

                        <?php

                        $fullName = trim(
                            $employee['first_name'] . ' ' .
                            ($employee['middle_name'] ?? '') . ' ' .
                            $employee['last_name']
                        );

                        $status = $employee['status'] ?? '';

                        $statusClass = 'bg-secondary';

                        if ($status === 'Active') {
                            $statusClass = 'bg-success';
                        } elseif ($status === 'Inactive') {
                            $statusClass = 'bg-secondary';
                        } elseif ($status === 'Terminated') {
                            $statusClass = 'bg-danger';
                        }

                        $initials = '';

                        $initials .=
                            strtoupper(
                                substr(
                                    $employee['first_name'],
                                    0,
                                    1
                                )
                            );

                        $initials .=
                            strtoupper(
                                substr(
                                    $employee['last_name'],
                                    0,
                                    1
                                )
                            );

                        ?>

                        <tr>

                            <!-- EMPLOYEE -->

                            <td class="px-3">

                                <div class="d-flex
                                            align-items-center
                                            gap-3">

                                    <div
                                        class="rounded-circle
                                               bg-primary-subtle
                                               text-primary
                                               d-flex
                                               align-items-center
                                               justify-content-center
                                               fw-bold"

                                        style="
                                            width: 42px;
                                            height: 42px;
                                            min-width: 42px;
                                        "
                                    >

                                        <?= payrollEmployeeEscape($initials) ?>

                                    </div>

                                    <div>

                                        <div class="fw-semibold">

                                            <?= payrollEmployeeEscape($fullName) ?>

                                        </div>

                                        <small class="text-muted">

                                            <?= payrollEmployeeEscape(
                                                $employee['employee_code']
                                            ) ?>

                                        </small>

                                    </div>

                                </div>

                            </td>


                            <!-- DEPARTMENT -->

                            <td>

                                <?= payrollEmployeeEscape(
                                    $employee['department_name']
                                    ?? 'Unassigned'
                                ) ?>

                            </td>


                            <!-- POSITION -->

                            <td>

                                <?= payrollEmployeeEscape(
                                    $employee['position']
                                ) ?>

                            </td>


                            <!-- EMPLOYMENT TYPE -->

                            <td>

                                <?= payrollEmployeeEscape(
                                    $employee['employment_type']
                                ) ?>

                            </td>


                            <!-- SALARY TYPE -->

                            <td>

                                <?= payrollEmployeeEscape(
                                    $employee['salary_type']
                                ) ?>

                            </td>


                            <!-- BASIC SALARY -->

                            <td class="fw-semibold">

                                ₱<?= number_format(
                                    (float)$employee['basic_salary'],
                                    2
                                ) ?>

                            </td>


                            <!-- STATUS -->

                            <td>

                                <span class="badge
                                             <?= $statusClass ?>">

                                    <?= payrollEmployeeEscape($status) ?>

                                </span>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="7"
                            class="text-center py-5">

                            <i class="bi bi-search
                                       fs-1 text-muted"></i>

                            <p class="text-muted
                                      mt-3 mb-0">

                                No employee records found.

                            </p>

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- CARD FOOTER -->

    <div class="card-footer bg-white py-3">

        <small class="text-muted">

            <?= number_format($totalEmployees) ?>
            employee record(s) displayed.

        </small>

    </div>

</div>


<?php

/* =====================================================
   REUSABLE LAYOUT FOOTER
===================================================== */

require_once 'includes/layout_footer.php';

$stmt->close();

?>
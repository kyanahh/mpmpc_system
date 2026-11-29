
<?php

$pageTitle = $pageTitle ?? 'Dashboard';
$basePath = $basePath ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | MPMPC</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link
        href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>assets/css/style.css"
        rel="stylesheet"
    >

    <?php if (!empty($payrollStaffLayout)): ?>

        <link
            href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>payroll_staff/assets/css/payroll_staff.css"
            rel="stylesheet"
        >

    <?php endif; ?>

</head>

<body>

<div class="app-wrapper">

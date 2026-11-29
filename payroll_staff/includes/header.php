
<?php

$pageTitle = $pageTitle ?? 'Payroll Staff';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | MPMPC Payroll Staff</title>

    <!-- Bootstrap CSS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    >

    <!-- Bootstrap Icons -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <!-- Payroll Staff Dedicated CSS -->
    <link
        rel="stylesheet"
        href="/mpmpc_system/assets/css/payroll_staff.css?v=4"
    >

</head>

<body>

<div class="app-wrapper">


<nav class="navbar bg-white border-bottom px-3 px-lg-4">

    <div class="d-flex align-items-center">

        <button
            class="btn btn-light border-0 me-3 d-lg-none"
            id="sidebarToggle"
            type="button"
        >
            <i class="bi bi-list fs-4"></i>
        </button>

        <h5 class="mb-0 fw-semibold">
            <?= htmlspecialchars($pageTitle ?? 'Dashboard') ?>
        </h5>

    </div>

    <div class="dropdown">

        <button
            class="btn btn-light dropdown-toggle"
            data-bs-toggle="dropdown"
            type="button"
        >

            <i class="bi bi-person-circle me-2"></i>

            <?= htmlspecialchars($_SESSION['full_name']) ?>

        </button>

        <ul class="dropdown-menu dropdown-menu-end">

            <li>
                <span class="dropdown-item-text small text-muted">
                    <?= htmlspecialchars($_SESSION['role']) ?>
                </span>
            </li>

            <li>
                <hr class="dropdown-divider">
            </li>

            <li>

                <a
                    class="dropdown-item text-danger"
                    href="<?= $basePath ?>logout.php"
                >
                    <i class="bi bi-box-arrow-right me-2"></i>
                    Logout
                </a>

            </li>

        </ul>

    </div>

</nav>

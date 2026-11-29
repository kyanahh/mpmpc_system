
<?php
// employee/includes/layout_footer.php
?>

        </div><!-- employee-content -->

        <footer class="text-center py-4 px-3">
            <small class="text-muted">
                &copy; <?= date('Y') ?> MPMPC HR Management System.
                Employee Portal.
            </small>
        </footer>

    </main>
</div><!-- employee-layout -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('employeeSidebar');
    const overlay = document.getElementById('employeeOverlay');
    const toggle = document.getElementById('employeeMenuToggle');

    function openSidebar() {
        sidebar.classList.add('show');
        overlay.classList.add('show');
    }

    function closeSidebar() {
        sidebar.classList.remove('show');
        overlay.classList.remove('show');
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            if (sidebar.classList.contains('show')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });
    }

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }
});
</script>

</body>
</html>

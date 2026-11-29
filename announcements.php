
<?php

// announcements.php
require_once 'config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

$currentPage = 'announcements';
$pageTitle = 'Announcements';

$admin_id = (int)$_SESSION['user_id'];

function adminAnnouncementEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/*
========================================================
HANDLE ANNOUNCEMENT ACTIONS
========================================================
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    /*
    CREATE ANNOUNCEMENT
    */
    if ($action === 'create') {

        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $category = trim($_POST['category'] ?? 'General');
        $status = $_POST['status'] ?? 'Draft';
        $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;

        if (!in_array($status, ['Draft', 'Published', 'Archived'])) {
            $status = 'Draft';
        }

        if ($title !== '' && $content !== '') {

            $publish_date = ($status === 'Published')
                ? date('Y-m-d H:i:s')
                : date('Y-m-d H:i:s');

            $stmt = $conn->prepare("
                INSERT INTO announcements
                (
                    title,
                    content,
                    category,
                    posted_by,
                    is_pinned,
                    status,
                    publish_date
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "sssiiss",
                $title,
                $content,
                $category,
                $admin_id,
                $is_pinned,
                $status,
                $publish_date
            );

            $stmt->execute();
            $stmt->close();

            $_SESSION['announcement_message'] =
                'Announcement created successfully.';

            $_SESSION['announcement_message_type'] = 'success';

        } else {

            $_SESSION['announcement_message'] =
                'Title and content are required.';

            $_SESSION['announcement_message_type'] = 'danger';
        }

        header("Location: announcements.php");
        exit;
    }

    /*
    EDIT ANNOUNCEMENT
    */
    if ($action === 'edit') {

        $announcement_id = (int)($_POST['announcement_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $category = trim($_POST['category'] ?? 'General');
        $status = $_POST['status'] ?? 'Draft';
        $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;

        if (!in_array($status, ['Draft', 'Published', 'Archived'])) {
            $status = 'Draft';
        }

        if ($announcement_id > 0 && $title !== '' && $content !== '') {

            $stmt = $conn->prepare("
                UPDATE announcements
                SET
                    title = ?,
                    content = ?,
                    category = ?,
                    is_pinned = ?,
                    status = ?
                WHERE announcement_id = ?
            ");

            $stmt->bind_param(
                "sssisi",
                $title,
                $content,
                $category,
                $is_pinned,
                $status,
                $announcement_id
            );

            $stmt->execute();
            $stmt->close();

            $_SESSION['announcement_message'] =
                'Announcement updated successfully.';

            $_SESSION['announcement_message_type'] = 'success';

        } else {

            $_SESSION['announcement_message'] =
                'Please complete all required fields.';

            $_SESSION['announcement_message_type'] = 'danger';
        }

        header("Location: announcements.php");
        exit;
    }

    /*
    TOGGLE PIN
    */
    if ($action === 'toggle_pin') {

        $announcement_id = (int)($_POST['announcement_id'] ?? 0);

        $stmt = $conn->prepare("
            UPDATE announcements
            SET is_pinned = IF(is_pinned = 1, 0, 1)
            WHERE announcement_id = ?
        ");

        $stmt->bind_param("i", $announcement_id);
        $stmt->execute();
        $stmt->close();

        $_SESSION['announcement_message'] =
            'Announcement pin status updated.';

        $_SESSION['announcement_message_type'] = 'success';

        header("Location: announcements.php");
        exit;
    }

    /*
    ARCHIVE / UNARCHIVE
    */
    if ($action === 'toggle_archive') {

        $announcement_id = (int)($_POST['announcement_id'] ?? 0);
        $new_status = $_POST['new_status'] ?? 'Archived';

        if (!in_array($new_status, ['Published', 'Archived'])) {
            $new_status = 'Archived';
        }

        $stmt = $conn->prepare("
            UPDATE announcements
            SET status = ?
            WHERE announcement_id = ?
        ");

        $stmt->bind_param("si", $new_status, $announcement_id);
        $stmt->execute();
        $stmt->close();

        $_SESSION['announcement_message'] =
            'Announcement status updated.';

        $_SESSION['announcement_message_type'] = 'success';

        header("Location: announcements.php");
        exit;
    }

    /*
    DELETE ANNOUNCEMENT
    */
    if ($action === 'delete') {

        $announcement_id = (int)($_POST['announcement_id'] ?? 0);

        $stmt = $conn->prepare("
            DELETE FROM announcements
            WHERE announcement_id = ?
        ");

        $stmt->bind_param("i", $announcement_id);
        $stmt->execute();
        $stmt->close();

        $_SESSION['announcement_message'] =
            'Announcement deleted successfully.';

        $_SESSION['announcement_message_type'] = 'success';

        header("Location: announcements.php");
        exit;
    }
}

/*
========================================================
FLASH MESSAGE
========================================================
*/

$message = $_SESSION['announcement_message'] ?? '';
$messageType = $_SESSION['announcement_message_type'] ?? 'success';

unset($_SESSION['announcement_message']);
unset($_SESSION['announcement_message_type']);

/*
========================================================
FILTER
========================================================
*/

$filter = $_GET['status'] ?? 'All';

$allowedFilters = ['All', 'Draft', 'Published', 'Archived'];

if (!in_array($filter, $allowedFilters)) {
    $filter = 'All';
}

/*
========================================================
STATISTICS
========================================================
*/

$totalAnnouncements = 0;
$publishedAnnouncements = 0;
$draftAnnouncements = 0;
$archivedAnnouncements = 0;
$pinnedAnnouncements = 0;

$result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Published') AS published,
        SUM(status = 'Draft') AS drafts,
        SUM(status = 'Archived') AS archived,
        SUM(is_pinned = 1) AS pinned
    FROM announcements
");

if ($result) {
    $stats = $result->fetch_assoc();

    $totalAnnouncements = (int)$stats['total'];
    $publishedAnnouncements = (int)$stats['published'];
    $draftAnnouncements = (int)$stats['drafts'];
    $archivedAnnouncements = (int)$stats['archived'];
    $pinnedAnnouncements = (int)$stats['pinned'];
}

/*
========================================================
FETCH ANNOUNCEMENTS
========================================================
*/

if ($filter === 'All') {

    $query = "
        SELECT *
        FROM announcements
        ORDER BY is_pinned DESC, created_at DESC
    ";

    $result = $conn->query($query);

} else {

    $stmt = $conn->prepare("
        SELECT *
        FROM announcements
        WHERE status = ?
        ORDER BY is_pinned DESC, created_at DESC
    ");

    $stmt->bind_param("s", $filter);
    $stmt->execute();

    $result = $stmt->get_result();
}

$announcements = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $announcements[] = $row;
    }
}

require_once 'includes/header.php';
require_once 'includes/sidebar.php';
?>

<div class="main-content">

    <?php require_once 'includes/navbar.php'; ?>

    <div class="content-area">

<style>
.announcement-admin-page {
    padding-bottom: 25px;
}

.announcement-admin-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.announcement-admin-header h2 {
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.announcement-admin-header p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 0;
}

.announcement-stat-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.announcement-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.announcement-stat-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 18px;
}

.announcement-stat-label {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 6px;
}

.announcement-stat-number {
    font-size: 26px;
    font-weight: 700;
    color: #1e293b;
}

.announcement-management-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.announcement-management-header {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.announcement-management-header h5 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.announcement-management-body {
    padding: 20px;
}

.announcement-admin-item {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 15px;
    transition: .2s;
}

.announcement-admin-item:last-child {
    margin-bottom: 0;
}

.announcement-admin-item:hover {
    border-color: #cbd5e1;
    box-shadow: 0 3px 8px rgba(0,0,0,.03);
}

.announcement-item-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
}

.announcement-item-title {
    font-size: 16px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 8px;
}

.announcement-item-meta {
    font-size: 12px;
    color: #64748b;
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.announcement-item-content {
    font-size: 13px;
    color: #475569;
    line-height: 1.7;
    margin-top: 15px;
    white-space: pre-wrap;
    word-break: break-word;
}

.announcement-item-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    margin-top: 18px;
}

.announcement-item-actions form {
    margin: 0;
}

.announcement-filter-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.announcement-filter-tab {
    text-decoration: none;
    color: #64748b;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 8px 13px;
    font-size: 13px;
    font-weight: 500;
}

.announcement-filter-tab.active {
    background: #eff6ff;
    color: #2563eb;
    border-color: #bfdbfe;
}

.announcement-empty {
    text-align: center;
    padding: 60px 20px;
}

.announcement-empty i {
    font-size: 42px;
    color: #cbd5e1;
    margin-bottom: 15px;
}

.announcement-empty h5 {
    font-weight: 700;
    color: #334155;
}

.announcement-empty p {
    font-size: 13px;
    color: #64748b;
}

.announcement-modal-label {
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 7px;
}

.announcement-modal .form-control,
.announcement-modal .form-select {
    border-radius: 9px;
    font-size: 14px;
    padding: 10px 12px;
}

.announcement-modal .form-control:focus,
.announcement-modal .form-select:focus {
    border-color: #93c5fd;
    box-shadow: 0 0 0 .2rem rgba(37,99,235,.1);
}

@media(max-width:768px) {
    .announcement-management-body {
        padding: 15px;
    }

    .announcement-admin-item {
        padding: 15px;
    }
}
</style>

<div class="announcement-admin-page">

    <!-- HEADER -->
    <div class="announcement-admin-header">

        <div>

            <h2>Announcements</h2>

            <p>
                Create and manage announcements for employees.
            </p>

        </div>

        <button
            class="btn btn-primary"
            data-bs-toggle="modal"
            data-bs-target="#announcementModal"
            onclick="prepareCreateAnnouncement()">

            <i class="bi bi-plus-circle me-2"></i>
            Create Announcement

        </button>

    </div>

    <!-- FLASH MESSAGE -->
    <?php if (!empty($message)): ?>

        <div class="alert alert-<?= adminAnnouncementEscape($messageType) ?> alert-dismissible fade show">

            <i class="bi bi-check-circle me-2"></i>

            <?= adminAnnouncementEscape($message) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- STATISTICS -->
    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-3">

            <div class="announcement-stat-card">

                <div class="announcement-stat-top">

                    <div class="announcement-stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-megaphone"></i>
                    </div>

                </div>

                <div class="announcement-stat-label">
                    Total Announcements
                </div>

                <div class="announcement-stat-number">
                    <?= $totalAnnouncements ?>
                </div>

            </div>

        </div>

        <div class="col-md-6 col-xl-3">

            <div class="announcement-stat-card">

                <div class="announcement-stat-top">

                    <div class="announcement-stat-icon bg-success-subtle text-success">
                        <i class="bi bi-send"></i>
                    </div>

                </div>

                <div class="announcement-stat-label">
                    Published
                </div>

                <div class="announcement-stat-number">
                    <?= $publishedAnnouncements ?>
                </div>

            </div>

        </div>

        <div class="col-md-6 col-xl-3">

            <div class="announcement-stat-card">

                <div class="announcement-stat-top">

                    <div class="announcement-stat-icon bg-warning-subtle text-warning">
                        <i class="bi bi-file-earmark"></i>
                    </div>

                </div>

                <div class="announcement-stat-label">
                    Drafts
                </div>

                <div class="announcement-stat-number">
                    <?= $draftAnnouncements ?>
                </div>

            </div>

        </div>

        <div class="col-md-6 col-xl-3">

            <div class="announcement-stat-card">

                <div class="announcement-stat-top">

                    <div class="announcement-stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-pin-angle"></i>
                    </div>

                </div>

                <div class="announcement-stat-label">
                    Pinned
                </div>

                <div class="announcement-stat-number">
                    <?= $pinnedAnnouncements ?>
                </div>

            </div>

        </div>

    </div>

    <!-- ANNOUNCEMENT MANAGEMENT -->
    <div class="announcement-management-card">

        <div class="announcement-management-header">

            <h5>
                Announcement Records
            </h5>

            <div class="announcement-filter-tabs">

                <?php foreach ($allowedFilters as $statusFilter): ?>

                    <a
                        href="announcements.php?status=<?= urlencode($statusFilter) ?>"
                        class="announcement-filter-tab <?= $filter === $statusFilter ? 'active' : '' ?>">

                        <?= adminAnnouncementEscape($statusFilter) ?>

                    </a>

                <?php endforeach; ?>

            </div>

        </div>

        <div class="announcement-management-body">

            <?php if (empty($announcements)): ?>

                <div class="announcement-empty">

                    <i class="bi bi-megaphone d-block"></i>

                    <h5>No Announcements Found</h5>

                    <p>
                        There are no announcement records under this filter.
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($announcements as $announcement): ?>

                    <div class="announcement-admin-item">

                        <div class="announcement-item-header">

                            <div>

                                <div class="announcement-item-title">

                                    <?php if ($announcement['is_pinned']): ?>

                                        <i class="bi bi-pin-fill text-primary me-1"></i>

                                    <?php endif; ?>

                                    <?= adminAnnouncementEscape($announcement['title']) ?>

                                </div>

                                <div class="announcement-item-meta">

                                    <span>
                                        <i class="bi bi-tag me-1"></i>
                                        <?= adminAnnouncementEscape($announcement['category']) ?>
                                    </span>

                                    <span>
                                        <i class="bi bi-calendar3 me-1"></i>
                                        <?= date(
                                            'M d, Y h:i A',
                                            strtotime($announcement['created_at'])
                                        ) ?>
                                    </span>

                                </div>

                            </div>

                            <div class="d-flex flex-wrap gap-2">

                                <?php if ($announcement['status'] === 'Published'): ?>

                                    <span class="badge bg-success-subtle text-success">
                                        Published
                                    </span>

                                <?php elseif ($announcement['status'] === 'Draft'): ?>

                                    <span class="badge bg-warning-subtle text-warning">
                                        Draft
                                    </span>

                                <?php else: ?>

                                    <span class="badge bg-secondary-subtle text-secondary">
                                        Archived
                                    </span>

                                <?php endif; ?>

                                <?php if ($announcement['is_pinned']): ?>

                                    <span class="badge bg-primary-subtle text-primary">
                                        Pinned
                                    </span>

                                <?php endif; ?>

                            </div>

                        </div>

                        <div class="announcement-item-content">

                            <?= adminAnnouncementEscape(
                                mb_substr($announcement['content'], 0, 350)
                            ) ?>

                            <?php if (mb_strlen($announcement['content']) > 350): ?>
                                ...
                            <?php endif; ?>

                        </div>

                        <div class="announcement-item-actions">

                            <!-- EDIT -->
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-primary"
                                onclick='editAnnouncement(<?= json_encode(
                                    $announcement,
                                    JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP
                                ) ?>)'>

                                <i class="bi bi-pencil me-1"></i>
                                Edit

                            </button>

                            <!-- PIN -->
                            <form method="POST">

                                <input type="hidden" name="action" value="toggle_pin">

                                <input
                                    type="hidden"
                                    name="announcement_id"
                                    value="<?= (int)$announcement['announcement_id'] ?>">

                                <button
                                    type="submit"
                                    class="btn btn-sm btn-outline-secondary">

                                    <i class="bi bi-pin-angle me-1"></i>

                                    <?= $announcement['is_pinned']
                                        ? 'Unpin'
                                        : 'Pin' ?>

                                </button>

                            </form>

                            <!-- ARCHIVE / RESTORE -->
                            <?php if ($announcement['status'] === 'Archived'): ?>

                                <form method="POST">

                                    <input type="hidden" name="action" value="toggle_archive">

                                    <input
                                        type="hidden"
                                        name="announcement_id"
                                        value="<?= (int)$announcement['announcement_id'] ?>">

                                    <input
                                        type="hidden"
                                        name="new_status"
                                        value="Published">

                                    <button
                                        type="submit"
                                        class="btn btn-sm btn-outline-success">

                                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                                        Restore

                                    </button>

                                </form>

                            <?php else: ?>

                                <form method="POST">

                                    <input type="hidden" name="action" value="toggle_archive">

                                    <input
                                        type="hidden"
                                        name="announcement_id"
                                        value="<?= (int)$announcement['announcement_id'] ?>">

                                    <input
                                        type="hidden"
                                        name="new_status"
                                        value="Archived">

                                    <button
                                        type="submit"
                                        class="btn btn-sm btn-outline-warning">

                                        <i class="bi bi-archive me-1"></i>
                                        Archive

                                    </button>

                                </form>

                            <?php endif; ?>

                            <!-- DELETE -->
                            <form
                                method="POST"
                                onsubmit="return confirm('Are you sure you want to permanently delete this announcement?');">

                                <input type="hidden" name="action" value="delete">

                                <input
                                    type="hidden"
                                    name="announcement_id"
                                    value="<?= (int)$announcement['announcement_id'] ?>">

                                <button
                                    type="submit"
                                    class="btn btn-sm btn-outline-danger">

                                    <i class="bi bi-trash me-1"></i>
                                    Delete

                                </button>

                            </form>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

</div>

<!-- CREATE / EDIT MODAL -->
<div
    class="modal fade announcement-modal"
    id="announcementModal"
    tabindex="-1"
    aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content border-0 rounded-4">

            <form method="POST" id="announcementForm">

                <div class="modal-header px-4 py-3">

                    <div>

                        <h5 class="modal-title fw-bold" id="announcementModalTitle">
                            Create Announcement
                        </h5>

                        <small class="text-muted">
                            Manage the announcement details and publication status.
                        </small>

                    </div>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body p-4">

                    <input
                        type="hidden"
                        name="action"
                        id="announcementAction"
                        value="create">

                    <input
                        type="hidden"
                        name="announcement_id"
                        id="announcementId">

                    <!-- TITLE -->
                    <div class="mb-3">

                        <label class="announcement-modal-label">
                            Announcement Title <span class="text-danger">*</span>
                        </label>

                        <input
                            type="text"
                            name="title"
                            id="announcementTitle"
                            class="form-control"
                            maxlength="255"
                            required
                            placeholder="Enter announcement title">

                    </div>

                    <!-- CATEGORY -->
                    <div class="mb-3">

                        <label class="announcement-modal-label">
                            Category
                        </label>

                        <select
                            name="category"
                            id="announcementCategory"
                            class="form-select">

                            <option value="General">General</option>
                            <option value="HR">HR</option>
                            <option value="Payroll">Payroll</option>
                            <option value="Holiday">Holiday</option>
                            <option value="Important">Important</option>
                            <option value="Event">Event</option>
                            <option value="Reminder">Reminder</option>

                        </select>

                    </div>

                    <!-- CONTENT -->
                    <div class="mb-3">

                        <label class="announcement-modal-label">
                            Announcement Content <span class="text-danger">*</span>
                        </label>

                        <textarea
                            name="content"
                            id="announcementContent"
                            class="form-control"
                            rows="7"
                            required
                            placeholder="Write your announcement here..."></textarea>

                    </div>

                    <!-- STATUS -->
                    <div class="mb-3">

                        <label class="announcement-modal-label">
                            Publication Status
                        </label>

                        <select
                            name="status"
                            id="announcementStatus"
                            class="form-select">

                            <option value="Draft">Save as Draft</option>
                            <option value="Published">Publish</option>
                            <option value="Archived">Archive</option>

                        </select>

                    </div>

                    <!-- PIN -->
                    <div class="form-check p-3 border rounded-3">

                        <input
                            class="form-check-input ms-0 me-2"
                            type="checkbox"
                            name="is_pinned"
                            value="1"
                            id="announcementPinned">

                        <label
                            class="form-check-label fw-semibold"
                            for="announcementPinned">

                            <i class="bi bi-pin-angle text-primary me-1"></i>
                            Pin this announcement

                        </label>

                        <div class="small text-muted mt-1">

                            Pinned announcements will appear before other
                            announcements in the Employee Portal.

                        </div>

                    </div>

                </div>

                <div class="modal-footer px-4 py-3">

                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal">

                        Cancel

                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary">

                        <i class="bi bi-check-circle me-2"></i>
                        Save Announcement

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

</div>

</div>

<script>
function prepareCreateAnnouncement() {

    document.getElementById('announcementForm').reset();

    document.getElementById('announcementAction').value = 'create';

    document.getElementById('announcementId').value = '';

    document.getElementById('announcementModalTitle').textContent =
        'Create Announcement';

    document.getElementById('announcementStatus').value = 'Draft';

    document.getElementById('announcementPinned').checked = false;
}

function editAnnouncement(data) {

    document.getElementById('announcementForm').reset();

    document.getElementById('announcementAction').value = 'edit';

    document.getElementById('announcementId').value =
        data.announcement_id;

    document.getElementById('announcementTitle').value =
        data.title || '';

    document.getElementById('announcementContent').value =
        data.content || '';

    document.getElementById('announcementCategory').value =
        data.category || 'General';

    document.getElementById('announcementStatus').value =
        data.status || 'Draft';

    document.getElementById('announcementPinned').checked =
        data.is_pinned == 1;

    document.getElementById('announcementModalTitle').textContent =
        'Edit Announcement';

    const modal = bootstrap.Modal.getOrCreateInstance(
        document.getElementById('announcementModal')
    );

    modal.show();
}
</script>

<?php require_once 'includes/footer.php'; ?>

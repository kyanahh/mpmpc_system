
<?php
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['employee_id'])) {
    header("Location: ../login.php");
    exit;
}

$currentPage = 'announcements';
$pageTitle = 'Announcements';

$search = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? '');

$announcements = [];
$categories = [];

/*
========================================================
FETCH AVAILABLE CATEGORIES
========================================================
*/

$categoryQuery = "
    SELECT DISTINCT category
    FROM announcements
    WHERE status = 'Published'
      AND publish_date <= NOW()
      AND category IS NOT NULL
      AND category <> ''
    ORDER BY category ASC
";

$categoryResult = $conn->query($categoryQuery);

if ($categoryResult) {
    while ($cat = $categoryResult->fetch_assoc()) {
        $categories[] = $cat['category'];
    }
}

/*
========================================================
FETCH PUBLISHED ANNOUNCEMENTS
========================================================
*/

$query = "
    SELECT
        announcement_id,
        title,
        content,
        category,
        posted_by,
        is_pinned,
        status,
        publish_date,
        created_at
    FROM announcements
    WHERE status = 'Published'
      AND publish_date <= NOW()
";

$params = [];
$types = '';

if ($search !== '') {
    $query .= " AND (title LIKE ? OR content LIKE ?)";
    $searchTerm = '%' . $search . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'ss';
}

if ($category !== '') {
    $query .= " AND category = ?";
    $params[] = $category;
    $types .= 's';
}

$query .= "
    ORDER BY is_pinned DESC, publish_date DESC
";

$stmt = $conn->prepare($query);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $announcements[] = $row;
}

$stmt->close();

/*
========================================================
HELPERS
========================================================
*/

function announcementEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function announcementDate($date)
{
    if (!$date) {
        return 'N/A';
    }

    return date('F d, Y', strtotime($date));
}

function announcementDateTime($date)
{
    if (!$date) {
        return 'N/A';
    }

    return date('F d, Y • h:i A', strtotime($date));
}

require_once 'includes/layout_header.php';
?>

<style>
/* ANNOUNCEMENTS PAGE */

.announcement-page {
    width: 100%;
}

.announcement-page-header {
    margin-bottom: 25px;
}

.announcement-page-header h2 {
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 6px;
}

.announcement-page-header p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 0;
}

.announcement-summary-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.announcement-summary-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    margin-bottom: 15px;
}

.announcement-summary-label {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 8px;
}

.announcement-summary-value {
    font-size: 25px;
    font-weight: 700;
}

.announcement-summary-description {
    font-size: 12px;
    color: #64748b;
    margin-top: 5px;
}

.announcement-filter-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
}

.announcement-feed {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.announcement-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 24px;
    box-shadow: 0 2px 5px rgba(0,0,0,.02);
    transition: transform .2s ease, box-shadow .2s ease;
}

.announcement-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,.05);
}

.announcement-card.pinned {
    border-left: 4px solid #2563eb;
}

.announcement-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    margin-bottom: 16px;
}

.announcement-card-title {
    font-size: 17px;
    font-weight: 700;
    line-height: 1.5;
    margin-bottom: 8px;
    color: #1e293b;
}

.announcement-card-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    color: #64748b;
    font-size: 12px;
}

.announcement-card-meta span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.announcement-category-badge {
    display: inline-block;
    background: #eff6ff;
    color: #1d4ed8;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.announcement-pinned-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #fef3c7;
    color: #92400e;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.announcement-content {
    color: #475569;
    font-size: 14px;
    line-height: 1.8;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.announcement-content.collapsed {
    display: -webkit-box;
    -webkit-line-clamp: 5;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.announcement-card-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    border-top: 1px solid #f1f5f9;
    margin-top: 20px;
    padding-top: 15px;
}

.announcement-footer-date {
    color: #64748b;
    font-size: 12px;
}

.announcement-empty {
    text-align: center;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 60px 20px;
}

.announcement-empty-icon {
    font-size: 45px;
    color: #94a3b8;
    margin-bottom: 15px;
}

.announcement-empty h5 {
    font-size: 16px;
    font-weight: 700;
}

.announcement-empty p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 0;
}

.announcement-view-modal-content {
    white-space: pre-line;
    overflow-wrap: anywhere;
    line-height: 1.8;
    color: #475569;
}

@media (max-width: 768px) {
    .announcement-card {
        padding: 18px;
    }

    .announcement-card-header {
        flex-direction: column;
    }

    .announcement-card-title {
        font-size: 16px;
    }

    .announcement-card-footer {
        flex-direction: column;
        align-items: flex-start;
    }
}
</style>

<div class="announcement-page">

    <!-- PAGE HEADER -->
    <div class="announcement-page-header">

        <h2>Announcements</h2>

        <p>
            Stay updated with the latest news, notices, and announcements
            from the cooperative.
        </p>

    </div>

    <!-- SUMMARY -->
    <div class="row g-3 mb-4">

        <div class="col-md-6">

            <div class="announcement-summary-card">

                <div class="announcement-summary-icon bg-primary-subtle text-primary">
                    <i class="bi bi-megaphone"></i>
                </div>

                <div class="announcement-summary-label">
                    Available Announcements
                </div>

                <div class="announcement-summary-value">
                    <?= count($announcements) ?>
                </div>

                <div class="announcement-summary-description">
                    Published announcements
                </div>

            </div>

        </div>

        <div class="col-md-6">

            <div class="announcement-summary-card">

                <div class="announcement-summary-icon bg-warning-subtle text-warning">
                    <i class="bi bi-pin-angle"></i>
                </div>

                <div class="announcement-summary-label">
                    Pinned Announcements
                </div>

                <div class="announcement-summary-value">
                    <?= count(array_filter($announcements, function ($a) {
                        return (int)$a['is_pinned'] === 1;
                    })) ?>
                </div>

                <div class="announcement-summary-description">
                    Important announcements highlighted
                </div>

            </div>

        </div>

    </div>

    <!-- FILTER -->
    <div class="announcement-filter-card">

        <form method="GET" class="row g-3 align-items-end">

            <div class="col-lg-6">

                <label class="form-label fw-semibold">
                    Search Announcements
                </label>

                <div class="input-group">

                    <span class="input-group-text bg-white">
                        <i class="bi bi-search text-muted"></i>
                    </span>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search title or content..."
                        value="<?= announcementEscape($search) ?>">

                </div>

            </div>

            <div class="col-lg-4">

                <label class="form-label fw-semibold">
                    Category
                </label>

                <select name="category" class="form-select">

                    <option value="">All Categories</option>

                    <?php foreach ($categories as $cat): ?>

                        <option
                            value="<?= announcementEscape($cat) ?>"
                            <?= $category === $cat ? 'selected' : '' ?>>

                            <?= announcementEscape($cat) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="col-lg-2">

                <button type="submit" class="btn btn-primary w-100">

                    <i class="bi bi-search me-1"></i>
                    Search

                </button>

            </div>

        </form>

        <?php if ($search !== '' || $category !== ''): ?>

            <div class="mt-3">

                <a href="announcements.php" class="btn btn-sm btn-outline-secondary">

                    <i class="bi bi-x-circle me-1"></i>
                    Clear Filters

                </a>

            </div>

        <?php endif; ?>

    </div>

    <!-- ANNOUNCEMENT FEED -->
    <div class="announcement-feed">

        <?php if (!empty($announcements)): ?>

            <?php foreach ($announcements as $announcement): ?>

                <div class="announcement-card
                    <?= (int)$announcement['is_pinned'] === 1 ? 'pinned' : '' ?>">

                    <!-- CARD HEADER -->
                    <div class="announcement-card-header">

                        <div class="flex-grow-1">

                            <h4 class="announcement-card-title">

                                <?= announcementEscape($announcement['title']) ?>

                            </h4>

                            <div class="announcement-card-meta">

                                <span>
                                    <i class="bi bi-calendar3"></i>

                                    <?= announcementDate(
                                        $announcement['publish_date']
                                    ) ?>
                                </span>

                                <span>
                                    <i class="bi bi-clock"></i>

                                    <?= date(
                                        'h:i A',
                                        strtotime($announcement['publish_date'])
                                    ) ?>
                                </span>

                            </div>

                        </div>

                        <div class="d-flex flex-wrap gap-2">

                            <?php if ((int)$announcement['is_pinned'] === 1): ?>

                                <span class="announcement-pinned-badge">

                                    <i class="bi bi-pin-angle-fill"></i>
                                    Pinned

                                </span>

                            <?php endif; ?>

                            <span class="announcement-category-badge">

                                <?= announcementEscape(
                                    $announcement['category'] ?: 'General'
                                ) ?>

                            </span>

                        </div>

                    </div>

                    <!-- CONTENT -->
                    <div
                        class="announcement-content collapsed"
                        id="announcementContent<?= (int)$announcement['announcement_id'] ?>">

                        <?= announcementEscape($announcement['content']) ?>

                    </div>

                    <!-- FOOTER -->
                    <div class="announcement-card-footer">

                        <div class="announcement-footer-date">

                            <i class="bi bi-megaphone me-1"></i>

                            Published
                            <?= announcementDateTime(
                                $announcement['publish_date']
                            ) ?>

                        </div>

                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary view-announcement-btn"
                            data-title="<?= announcementEscape($announcement['title']) ?>"
                            data-content="<?= announcementEscape($announcement['content']) ?>"
                            data-category="<?= announcementEscape($announcement['category']) ?>"
                            data-date="<?= announcementEscape(
                                announcementDateTime($announcement['publish_date'])
                            ) ?>">

                            <i class="bi bi-eye me-1"></i>
                            Read More

                        </button>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="announcement-empty">

                <div class="announcement-empty-icon">

                    <i class="bi bi-megaphone"></i>

                </div>

                <h5>
                    <?= ($search !== '' || $category !== '')
                        ? 'No Matching Announcements'
                        : 'No Announcements Yet' ?>
                </h5>

                <p>

                    <?= ($search !== '' || $category !== '')
                        ? 'No announcements match your search or selected category.'
                        : 'There are currently no published announcements. Please check again later.' ?>

                </p>

                <?php if ($search !== '' || $category !== ''): ?>

                    <a
                        href="announcements.php"
                        class="btn btn-sm btn-outline-primary mt-3">

                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Reset Search

                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

<!-- READ ANNOUNCEMENT MODAL -->
<div class="modal fade" id="announcementModal" tabindex="-1" aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title fw-bold" id="modalAnnouncementTitle">

                    Announcement

                </h5>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal">

                </button>

            </div>

            <div class="modal-body">

                <div class="d-flex flex-wrap gap-2 mb-3">

                    <span
                        class="announcement-category-badge"
                        id="modalAnnouncementCategory">

                    </span>

                    <span class="text-muted small" id="modalAnnouncementDate">

                    </span>

                </div>

                <div
                    class="announcement-view-modal-content"
                    id="modalAnnouncementContent">

                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-light"
                    data-bs-dismiss="modal">

                    Close

                </button>

            </div>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const announcementModalElement =
        document.getElementById('announcementModal');

    const announcementModal =
        new bootstrap.Modal(announcementModalElement);

    document.querySelectorAll('.view-announcement-btn').forEach(function (button) {

        button.addEventListener('click', function () {

            const title = this.dataset.title || '';
            const content = this.dataset.content || '';
            const category = this.dataset.category || 'General';
            const date = this.dataset.date || '';

            document.getElementById('modalAnnouncementTitle')
                .textContent = title;

            document.getElementById('modalAnnouncementContent')
                .textContent = content;

            document.getElementById('modalAnnouncementCategory')
                .textContent = category;

            document.getElementById('modalAnnouncementDate')
                .textContent = date;

            announcementModal.show();

        });

    });

});
</script>

<?php require_once 'includes/layout_footer.php'; ?>

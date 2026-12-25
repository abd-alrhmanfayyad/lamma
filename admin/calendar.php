<?php
/**
 * @var string $locale
 * @var string $dir
 */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/admin/AdminCalendar.php';
require_once __DIR__ . '/../classes/properties/PropertyAvailability.php';

$lang = array_merge($lang, require __DIR__ . "/../languages/reservations_$locale.php");
$properties = new AdminProperty($pdo);
$calendar = new AdminCalendar($pdo, new PropertyAvailability($pdo));
$clock = Property::bookingClock();
$propertyId = 0;
$property = null;
$error = null;
$firstDay = '';
$lastDay = '';

// The place comes only from the address, for both showing and saving.
if (isset($_GET['property'])) {
    $propertyId = (int) filter_var($_GET['property'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $property = $propertyId ? $properties->findListed($propertyId) : null;
    if (!$property) {
        http_response_code(404);
        showPageError($lang['admin_calendar_missing']);
    }
}

$search = trim((string) filter_input(INPUT_GET, 'search'));
// The database refuses broken text, so treat it as no search.
if (!mb_check_encoding($search, 'UTF-8')) {
    $search = '';
}
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
if (!$property) {
    $found = $properties->getAll($search);
    $results = Property::pageOf($found, (string) $page);
    $page = $results['page'];
    $pageCount = $results['page_count'];
    $closureCounts = $calendar->closureCounts(array_column($results['places'], 'id'), $clock);
}

// The search and the page stay in every link, form and redirect, so "Back to places" returns to the same list.
$listFilters = [];
if ($search !== '') {
    $listFilters['search'] = $search;
}
if ($page > 1) {
    $listFilters['page'] = $page;
}
$placeUrl = static fn (int $id): string => 'calendar.php?' . http_build_query(['property' => $id] + $listFilters + ['lang' => $locale]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $property) {
    $action = formField('action');
    $noticeKey = 'admin_calendar_not_saved';
    if ($action === 'close') {
        $firstDay = formField('first_day');
        $lastDay = formField('last_day');
        $error = $calendar->close($propertyId, $firstDay, $lastDay, $clock);
        $noticeKey = 'admin_calendar_closed';
    } elseif ($action === 'reopen' && $calendar->reopen($propertyId, (int) formField('closure_id'))) {
        $noticeKey = 'admin_calendar_reopened';
    }
    // A refused range shows the form again with the typed dates.
    if (!$error) {
        $_SESSION['admin_calendar_notice'] = $noticeKey;
        header('Location: ' . $placeUrl($propertyId), true, 303);
        exit;
    }
    http_response_code(422);
}

$notice = $_SESSION['admin_calendar_notice'] ?? null;
unset($_SESSION['admin_calendar_notice']);
$closures = $property ? $calendar->closures($propertyId, $clock) : [];
$today = $clock->format('Y-m-d');
$adminEditsPage = true;
$filters = $property ? ['property' => $propertyId] + $listFilters : $listFilters;
$pageTitle = $lang['admin_calendar_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <?php if ($notice): ?>
        <p class="alert notice" role="<?= $notice === 'admin_calendar_not_saved' ? 'alert' : 'status' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p class="alert notice" role="alert"><?= $lang[$error] ?></p>
    <?php endif; ?>

    <?php if (!$property): ?>
        <section class="card admin-form">
            <form method="get" action="calendar.php" role="search">
                <input type="hidden" name="lang" value="<?= $locale ?>">
                <label><?= $lang['admin_calendar_search'] ?>
                    <input class="form-control" type="search" name="search" value="<?= escapeHtml($search) ?>" aria-describedby="search-hint">
                </label>
                <button class="btn btn-primary"><?= $lang['search'] ?></button>
            </form>
            <small id="search-hint"><?= sprintf($lang['admin_calendar_search_hint'], '<bdi>#12</bdi>') ?></small>
        </section>

        <div id="results">
            <p class="d-flex flex-wrap align-items-center gap-3">
                <?php if ($found): ?>
                    <span><?= $lang['admin_calendar_count'] ?>: <bdi><?= count($found) ?></bdi></span>
                <?php elseif ($search !== ''): ?>
                    <span><?= sprintf($lang['admin_calendar_no_match'], '<bdi>' . escapeHtml($search) . '</bdi>') ?></span>
                <?php else: ?>
                    <span><?= $lang['admin_calendar_no_places'] ?></span>
                <?php endif; ?>
                <?php if ($search !== ''): ?>
                    <a class="back d-inline-flex align-items-center" href="calendar.php?lang=<?= $locale ?>"><?= $lang['admin_calendar_clear'] ?></a>
                <?php endif; ?>
            </p>
            <ul class="admin-places">
                <?php foreach ($results['places'] as $listed): ?>
                    <?php $closureCount = $closureCounts[$listed['id']] ?? 0; ?>
                    <li>
                        <a class="card admin-place" href="<?= escapeHtml($placeUrl((int) $listed['id'])) ?>">
                            <?php require __DIR__ . '/../includes/properties/admin-place.php'; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php $pagesFile = 'calendar.php'; ?>
            <?php require __DIR__ . '/../includes/properties/property-pages.php'; ?>
        </div>
    <?php else: ?>
        <a class="back d-inline-flex align-items-center gap-2" href="calendar.php?<?= escapeHtml(http_build_query($listFilters + ['lang' => $locale])) ?>">
            <?php icon($dir === 'rtl' ? 'right' : 'left'); ?> <?= $lang['admin_calendar_back'] ?>
        </a>
        <header class="card admin-place">
            <?php $listed = $property; ?>
            <?php require __DIR__ . '/../includes/properties/admin-place.php'; ?>
        </header>

        <section class="card admin-form">
            <h2><?= $lang['admin_calendar_close_title'] ?></h2>
            <form method="post" action="<?= escapeHtml($placeUrl($propertyId)) ?>">
                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="close">
                <label><?= $lang['admin_calendar_first_day'] ?>
                    <input class="form-control" type="date" name="first_day" min="<?= $today ?>" required value="<?= escapeHtml($firstDay) ?>">
                </label>
                <label><?= $lang['admin_calendar_last_day'] ?>
                    <input class="form-control" type="date" name="last_day" min="<?= $today ?>" required value="<?= escapeHtml($lastDay) ?>">
                </label>
                <button class="btn btn-primary"><?= $lang['admin_calendar_close'] ?></button>
            </form>
        </section>

        <h2><?= $lang['admin_calendar_list_title'] ?></h2>
        <?php if (!$closures): ?>
            <p class="muted"><?= $lang['admin_calendar_empty'] ?></p>
        <?php else: ?>
            <div class="admin-table">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col"><?= $lang['admin_calendar_from'] ?></th>
                            <th scope="col"><?= $lang['admin_calendar_until'] ?></th>
                            <th scope="col"><?= $lang['admin_calendar_reason'] ?></th>
                            <th scope="col"><?= $lang['admin_calendar_actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($closures as $closure): ?>
                            <?php $from = substr($closure['start_datetime'], 0, 16); ?>
                            <tr>
                                <td data-label="<?= escapeHtml($lang['admin_calendar_from']) ?>" class="admin-nowrap"><bdi><?= escapeHtml($from) ?></bdi></td>
                                <td data-label="<?= escapeHtml($lang['admin_calendar_until']) ?>" class="admin-nowrap"><bdi><?= escapeHtml(substr($closure['end_datetime'], 0, 16)) ?></bdi></td>
                                <td data-label="<?= escapeHtml($lang['admin_calendar_reason']) ?>"><bdi><?= escapeHtml($closure['reason'] ?: '—') ?></bdi></td>
                                <td data-label="<?= escapeHtml($lang['admin_calendar_actions']) ?>">
                                    <form method="post" action="<?= escapeHtml($placeUrl($propertyId)) ?>"
                                          data-confirm="<?= escapeHtml(sprintf($lang['admin_calendar_confirm_reopen'], $from)) ?>"
                                          onsubmit="return confirm(this.dataset.confirm)">
                                        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="action" value="reopen">
                                        <input type="hidden" name="closure_id" value="<?= (int) $closure['id'] ?>">
                                        <button class="admin-delete"
                                                aria-label="<?= escapeHtml($lang['admin_calendar_reopen'] . ' ' . $from) ?>"><?= $lang['admin_calendar_reopen'] ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>

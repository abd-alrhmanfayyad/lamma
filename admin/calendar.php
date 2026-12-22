<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/admin/AdminCalendar.php';
require_once __DIR__ . '/../classes/properties/PropertyAvailability.php';

$properties = new AdminProperty($pdo);
$calendar = new AdminCalendar($pdo, new PropertyAvailability($pdo));
$clock = Property::bookingClock();
$propertyId = 0;
$property = null;
$error = null;
$firstDay = '';
$lastDay = '';

// The property comes only from the address, for both showing and saving.
if (isset($_GET['property'])) {
    $propertyId = (int) filter_var($_GET['property'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $property = $propertyId ? $properties->find($propertyId) : null;
    if (!$property) {
        http_response_code(404);
        showPageError($lang['admin_calendar_missing']);
    }
}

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
        header("Location: calendar.php?property=$propertyId&lang=$locale", true, 303);
        exit;
    }
    http_response_code(422);
}

$notice = $_SESSION['admin_calendar_notice'] ?? null;
unset($_SESSION['admin_calendar_notice']);
$choices = $properties->getAll();
$closures = $property ? $calendar->closures($propertyId, $clock) : [];
$today = $clock->format('Y-m-d');
$adminEditsPage = true;
$filters = $property ? ['property' => $propertyId] : [];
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

    <section class="card admin-form">
        <form method="get" action="calendar.php">
            <input type="hidden" name="lang" value="<?= $locale ?>">
            <label><?= $lang['admin_calendar_property'] ?>
                <select class="form-select" name="property" required>
                    <option value=""><?= $lang['admin_calendar_choose'] ?></option>
                    <?php foreach ($choices as $choice): ?>
                        <option value="<?= (int) $choice['id'] ?>" <?= (int) $choice['id'] === $propertyId ? 'selected' : '' ?>>
                            #<?= (int) $choice['id'] ?> <?= escapeHtml($choice["name_$locale"]) ?><?= $choice['is_active'] ? '' : ' (' . $lang['inactive'] . ')' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="btn btn-primary"><?= $lang['admin_calendar_show'] ?></button>
        </form>
    </section>

    <?php if (!$property): ?>
        <p class="muted"><?= $lang['admin_calendar_hint'] ?></p>
    <?php else: ?>
        <h2><bdi><?= escapeHtml($property["name_$locale"]) ?></bdi></h2>
        <section class="card admin-form">
            <form method="post" action="calendar.php?property=<?= $propertyId ?>&amp;lang=<?= $locale ?>">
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
                                    <form method="post" action="calendar.php?property=<?= $propertyId ?>&amp;lang=<?= $locale ?>"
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

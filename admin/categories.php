<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/properties/Category.php';

$categories = new Category($pdo);
$successNotices = ['category_added', 'category_updated', 'category_deleted'];
$error = null;
$textErrors = [];
$id = 0;
$nameAr = '';
$nameEn = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) formField('id');
    if (formField('action') === 'delete') {
        $noticeKey = $categories->delete($id) ?? 'category_deleted';
    } else {
        $nameAr = trim(formField('name_ar'));
        $nameEn = trim(formField('name_en'));
        if ($id === 0) {
            $error = $categories->create($nameAr, $nameEn);
            $noticeKey = 'category_added';
        } else {
            $error = $categories->find($id)
                ? $categories->update($id, $nameAr, $nameEn)
                : 'category_missing';
            $noticeKey = 'category_updated';
        }
    }
    if (!$error) {
        $_SESSION['category_notice'] = $noticeKey;
        header("Location: categories.php?lang=$locale", true, 303);
        exit;
    }
    if ($error === 'category_wrong_language') {
        // The messages are shown beside the two fields.
        $textErrors = $categories->languageErrors($nameAr, $nameEn, $id);
        $error = null;
    }
    http_response_code(422);
} else {
    // ?edit=ID fills the form. An unknown ID leaves the empty add form.
    $category = $categories->find((int) ($_GET['edit'] ?? 0));
    if ($category) {
        $id = (int) $category['id'];
        $nameAr = $category['name_ar'];
        $nameEn = $category['name_en'];
    }
}

$saved = $categories->find($id);
$notice = $_SESSION['category_notice'] ?? null;
unset($_SESSION['category_notice']);
$rows = $categories->getAllWithUsage();
$adminEditsPage = true;
$filters = $id ? ['edit' => $id] : [];
$pageTitle = $lang['category_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <?php if ($notice): ?>
        <p class="alert notice" role="<?= in_array($notice, $successNotices, true) ? 'status' : 'alert' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p class="alert notice" role="alert"><?= $lang[$error] ?></p>
    <?php endif; ?>

    <section class="card admin-form">
        <h2><?= $lang[$id ? 'category_edit_title' : 'category_add_title'] ?></h2>
        <form method="post" action="categories.php?lang=<?= $locale ?>">
            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $id ?>">
            <?php foreach (['name_ar' => $nameAr, 'name_en' => $nameEn] as $key => $name): ?>
                <label><?= $lang['category_' . $key] ?>
                    <input class="form-control" name="<?= $key ?>" dir="<?= $key === 'name_ar' ? 'rtl' : 'ltr' ?>" maxlength="80" required<?php languageAttributes($key, $textErrors, $saved); ?>
                           value="<?= escapeHtml($name) ?>">
                </label>
                <?php languageError($key, $textErrors); ?>
            <?php endforeach; ?>
            <button class="btn btn-primary"><?= $lang[$id ? 'category_save' : 'category_add'] ?></button>
            <?php if ($id): ?>
                <a class="edit-link" href="categories.php?lang=<?= $locale ?>"><?= $lang['category_cancel'] ?></a>
            <?php endif; ?>
        </form>
    </section>

    <div class="admin-table">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= $lang['category_name_ar'] ?></th>
                    <th scope="col"><?= $lang['category_name_en'] ?></th>
                    <th scope="col"><?= $lang['category_count'] ?></th>
                    <th scope="col"><?= $lang['category_actions'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td data-label="<?= escapeHtml($lang['category_name_ar']) ?>"><bdi><?= escapeHtml($row['name_ar']) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['category_name_en']) ?>"><bdi><?= escapeHtml($row['name_en']) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['category_count']) ?>"><?= (int) $row['property_count'] ?></td>
                        <td data-label="<?= escapeHtml($lang['category_actions']) ?>">
                            <div>
                                <a class="edit-link" href="categories.php?edit=<?= (int) $row['id'] ?>&amp;lang=<?= $locale ?>"
                                   aria-label="<?= escapeHtml($lang['category_edit'] . ' ' . $row["name_$locale"]) ?>"><?= $lang['category_edit'] ?></a>
                                <?php if ($row['property_count'] > 0): ?>
                                    <span class="muted"><?= $lang['category_used'] ?></span>
                                <?php else: ?>
                                    <form method="post" action="categories.php?lang=<?= $locale ?>"
                                          data-confirm="<?= escapeHtml(sprintf($lang['category_confirm_delete'], $row["name_$locale"])) ?>"
                                          onsubmit="return confirm(this.dataset.confirm)">
                                        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <button class="admin-delete"
                                                aria-label="<?= escapeHtml($lang['category_delete'] . ' ' . $row["name_$locale"]) ?>"><?= $lang['category_delete'] ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
<script src="<?= $hostAsset('assets/js/language-fields.js') ?>"></script>
</body>
</html>

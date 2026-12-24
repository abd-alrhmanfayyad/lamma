<?php
/**
 * @var array $filters
 * @var array $lang
 * @var string $locale
 * @var string $dir
 * @var int $page
 */

if (!isset($pageCount)) {
    http_response_code(404);
    exit;
}
if ($pageCount === 1) return;
$pageUrl = static fn (int $number): string => escapeHtml('index.php?'
    . http_build_query(array_replace($filters, ['page' => $number, 'lang' => $locale])) . '#results');
?>
<nav class="page-links justify-content-center d-flex flex-wrap align-items-center gap-2" aria-label="<?= $lang['properties'] ?>">
    <?php if ($page > 1): ?>
        <a href="<?= $pageUrl($page - 1) ?>"><?php icon($dir === 'rtl' ? 'right' : 'left'); ?> <?= $lang['reservation_previous_page'] ?></a>
    <?php endif; ?>
    <bdi aria-current="page"><?= $page ?> / <?= $pageCount ?></bdi>
    <?php if ($page < $pageCount): ?>
        <a href="<?= $pageUrl($page + 1) ?>"><?= $lang['reservation_next_page'] ?> <?php icon($dir === 'rtl' ? 'left' : 'right'); ?></a>
    <?php endif; ?>
</nav>

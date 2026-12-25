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
// The home page is the default. Another list gives its own file name in $pagesFile and its own name in $pagesLabel.
$pagesFile = $pagesFile ?? 'index.php';
$pagesLabel = $pagesLabel ?? $lang['properties'];
$pageUrl = static fn (int $number): string => escapeHtml($pagesFile . '?'
    . http_build_query(array_replace($filters, ['page' => $number, 'lang' => $locale])) . '#results');
?>
<nav class="page-links justify-content-center d-flex flex-wrap align-items-center gap-2" aria-label="<?= $pagesLabel ?>">
    <?php if ($page > 1): ?>
        <a href="<?= $pageUrl($page - 1) ?>"><?php icon($dir === 'rtl' ? 'right' : 'left'); ?> <?= $lang['reservation_previous_page'] ?></a>
    <?php endif; ?>
    <bdi aria-current="page"><?= $page ?> / <?= $pageCount ?></bdi>
    <?php if ($page < $pageCount): ?>
        <a href="<?= $pageUrl($page + 1) ?>"><?= $lang['reservation_next_page'] ?> <?php icon($dir === 'rtl' ? 'left' : 'right'); ?></a>
    <?php endif; ?>
</nav>

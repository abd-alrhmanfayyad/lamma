<?php
/**
 * @var array $filters
 * @var array $lang
 * @var string $locale
 * @var string $dir
 * @var int $page
 * @var int|null $pageCount The host lists do not know it. They give $hasNext instead.
 */

if (!isset($filters, $page)) {
    http_response_code(404);
    exit;
}
$hasNext = $hasNext ?? $page < $pageCount;
if ($page === 1 && !$hasNext) return;
// The home page is the default. Another list gives its own file name in $pagesFile and its own name in $pagesLabel.
$pagesFile = $pagesFile ?? 'index.php';
$pagesLabel = $pagesLabel ?? $lang['properties'];
// The reservation lists give their own CSS classes. Their links have no arrows and open the top of the page.
$plainLinks = isset($pagesClass);
$pagesClass = $pagesClass ?? 'page-links justify-content-center align-items-center gap-2';
$pageUrl = static fn (int $number): string => escapeHtml($pagesFile . '?'
    . http_build_query(array_replace($filters, ['page' => $number, 'lang' => $locale])) . ($plainLinks ? '' : '#results'));
?>
<nav class="d-flex flex-wrap <?= $pagesClass ?>" aria-label="<?= $pagesLabel ?>">
    <?php if ($page > 1): ?>
        <a href="<?= $pageUrl($page - 1) ?>"><?php if (!$plainLinks) icon($dir === 'rtl' ? 'right' : 'left'); ?> <?= $lang['reservation_previous_page'] ?></a>
    <?php endif; ?>
    <bdi aria-current="page"><?= $page ?><?= isset($pageCount) ? " / $pageCount" : '' ?></bdi>
    <?php if ($hasNext): ?>
        <a href="<?= $pageUrl($page + 1) ?>"><?= $lang['reservation_next_page'] ?> <?php if (!$plainLinks) icon($dir === 'rtl' ? 'left' : 'right'); ?></a>
    <?php endif; ?>
</nav>

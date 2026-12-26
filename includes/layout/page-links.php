<?php
/**
 * @var array $filters
 * @var array $lang
 * @var string $locale
 * @var string $dir
 * @var int $page
 * @var int|null $pageCount The host lists do not know it. They give $hasNext instead.
 * @var array $previousPhotos Only the home page supplies photos.
 * @var array $nextPhotos
 */

if (!isset($filters, $page)) {
    http_response_code(404);
    exit;
}
$hasNext = $hasNext ?? $page < $pageCount;
if ($page === 1 && !$hasNext) return;
$pagesFile = $pagesFile ?? 'index.php';
$pagesLabel = $pagesLabel ?? $lang['properties'];
// Only the home, user and calendar lists have a results anchor.
$anchor = in_array($pagesFile, ['index.php', 'users.php', 'calendar.php'], true) ? '#results' : '';
$pageIcon = match ($pagesFile) {
    'earnings.php' => 'wallet',
    'users.php' => 'people',
    default => 'date',
};

$pageLinks = [];
if ($page > 1) {
    $pageLinks['prev'] = [
        'number' => $page - 1,
        'photos' => $previousPhotos ?? [],
        'label' => $lang['reservation_previous_page'],
        'short' => $lang['page_previous_short'],
        'arrow' => $dir === 'rtl' ? 'right' : 'left',
    ];
}
if ($hasNext) {
    $pageLinks['next'] = [
        'number' => $page + 1,
        'photos' => $nextPhotos ?? [],
        'label' => $lang['reservation_next_page'],
        'short' => $lang['page_next_short'],
        'arrow' => $dir === 'rtl' ? 'left' : 'right',
    ];
}
?>
<nav class="postcards" aria-label="<?= escapeHtml($pagesLabel) ?>">
    <span class="postcard-count" aria-current="page">
        <?= $lang['page_number'] ?> <bdi><?= $page ?></bdi>
        <?php if (isset($pageCount)): ?>
            <?= $lang['page_of'] ?> <bdi><?= $pageCount ?></bdi>
        <?php endif; ?>
    </span>
    <div class="postcard-links">
        <?php foreach ($pageLinks as $rel => $link): ?>
            <?php $query = http_build_query(array_replace($filters, ['page' => $link['number'], 'lang' => $locale])); ?>
            <a href="<?= escapeHtml($pagesFile . '?' . $query . $anchor) ?>" rel="<?= $rel ?>" aria-label="<?= escapeHtml($link['label']) ?>">
                <?php if ($link['photos']): ?>
                    <span class="postcard-photos">
                        <?php foreach ($link['photos'] as $path): ?>
                            <?php if ($path): ?>
                                <img src="<?= escapeHtml($path) ?>" alt="" width="49" height="49" loading="lazy">
                            <?php else: ?>
                                <span><?php icon('host'); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </span>
                <?php else: ?>
                    <span class="postcard-symbol"><?php icon($pageIcon); ?></span>
                <?php endif; ?>
                <span class="postcard-label"><?= $link['label'] ?></span>
                <span class="postcard-short"><?= $link['short'] ?></span>
                <span class="postcard-arrow"><?php icon($link['arrow']); ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</nav>

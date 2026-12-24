<?php
function reviewTime(string $utc): DateTimeImmutable
{
    // Use Amman time for both publication dates and editing deadlines.
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Amman'));
}

function reviewScore(array $summary, array $lang, bool $compact = false): void
{
    $count = (int) ($summary['count'] ?? 0);
    if (!$count) {
        echo '<span class="rv-empty">';
        icon('star');
        echo ($compact ? $lang['rv_new'] : $lang['rv_empty']) . '</span>';
        return;
    }
    $score = number_format($summary['average'], 1);
    ?>
    <span class="rv-score">
        <?php icon('star'); ?>
        <bdi><?= $score ?></bdi>
        <span class="<?= $compact ? 'rv-sr' : '' ?>"><?= $lang['rv_total'] ?></span>
        <bdi>(<?= $count ?>)</bdi>
    </span>
    <?php
}

function reviewStars(int $stars, array $lang): void
{
    ?>
    <span class="rv-stars" role="img" aria-label="<?= sprintf($lang['rv_out'], $stars) ?>">
        <?php for ($n = 1; $n <= 5; $n++): ?>
            <span class="<?= $n <= $stars ? 'rv-filled' : '' ?>"><?php icon('star'); ?></span>
        <?php endfor; ?>
    </span>
    <?php
}

function reviewComment(?string $text, array $lang): void
{
    if ($text === null || $text === '') return;
    ?>
    <p class="rv-text" dir="auto"><?= escapeHtml($text) ?></p>
<?php /* Short comments with several line breaks may also need an expand button. */ ?>
    <?php if (mb_strlen($text) > 180 || substr_count($text, "\n") > 2): ?>
        <button type="button" class="rv-link" data-expand data-less="<?= $lang['rv_less'] ?>" aria-expanded="false" hidden><?= $lang['rv_read'] ?></button>
    <?php endif;
}

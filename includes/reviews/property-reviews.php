<?php
/**
 * @var array $lang
 * @var string|null $previousReviewsUrl
 * @var array $propertyReviews
 * @var string|null $moreReviewsUrl
 */
if (!isset($reviewSummary)) return; ?>
<section class="rv-section" id="reviews" aria-labelledby="rv-title" tabindex="-1">
    <h2 id="rv-title"><?= $lang['rv_title'] ?></h2>
    <?php if (!$reviewSummary['count']): ?>
        <?php reviewScore([], $lang); ?>
    <?php else: ?>
        <div class="rv-summary d-grid align-items-center">
<?php /* Keep one decimal in the score and round only the stars. */ ?>
            <div>
                <strong><?= number_format($reviewSummary['average'], 1) ?></strong>
                <?php reviewStars((int) round($reviewSummary['average']), $lang); ?>
                <div><?= $lang['rv_total'] ?> <bdi>(<?= (int) $reviewSummary['count'] ?>)</bdi></div>
            </div>
<?php /* Scale every bar against the total number of reviews. */ ?>
            <div class="rv-bars">
                <?php foreach ([5, 4, 3, 2, 1] as $level): ?>
                    <?php $votes = (int) $reviewSummary['distribution'][$level]; ?>
                    <div>
                        <span><?= $level ?> <?php icon('star'); ?></span>
                        <progress aria-label="<?= sprintf($lang['rv_out'], $level) ?>" value="<?= $votes ?>" max="<?= (int) $reviewSummary['count'] ?>"></progress>
                        <bdi><?= $votes ?></bdi>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($previousReviewsUrl): ?>
            <a class="rv-link" href="<?= escapeHtml($previousReviewsUrl) ?>"><?= $lang['rv_prev'] ?></a>
        <?php endif; ?>
        <div data-review-list>
            <?php foreach ($propertyReviews as $item): ?>
                <?php $published = reviewTime($item['created_at']); ?>
                <article class="rv-item" id="review-<?= (int) $item['id'] ?>" tabindex="-1">
                    <div class="rv-heading">
                        <strong><?php icon('check'); ?> <?= $lang['rv_guest'] ?></strong>
                        <small><?= $lang['month_names'][(int) $published->format('n')] ?> <?= $published->format('Y') ?></small>
                    </div>
                    <?php reviewStars((int) $item['stars'], $lang); ?>
                    <?php reviewComment($item['comment'], $lang); ?>
                </article>
            <?php endforeach; ?>
        </div>
        <div role="status" data-load-error="<?= $lang['rv_load_error'] ?>"></div>
        <?php if ($moreReviewsUrl): ?>
            <a class="rv-more" data-more href="<?= escapeHtml($moreReviewsUrl) ?>"><?= $lang['rv_more'] ?></a>
        <?php endif; ?>
    <?php endif; ?>
</section>

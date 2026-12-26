<?php
/**
 * @var array|null $reviewDraft
 * @var array $lang
 * @var DateTimeImmutable $clock
 * @var Closure $listUrl
 * @var string $filter
 * @var int $page
 * @var array $row
 * @var string $locale
 */

if (empty($reviewEntry)) return;
$mine = $reviewEntry['review'];
// Restore a draft only on the reservation it belongs to.
$draft = ($reviewNotice['reservation_id'] ?? 0) == $id ? $reviewDraft : null;
$selected = (int) ($draft['stars'] ?? $mine['stars'] ?? 0);
$comment = $draft['comment'] ?? $mine['comment'] ?? '';
$label = $lang[$mine ? 'rv_edit' : 'rv_create'];
?>
<section class="rv-own" id="review-<?= $id ?>" tabindex="-1">
    <?php if ($mine): ?>
        <div class="rv-heading">
            <strong><?= $lang['rv_own'] ?></strong>
            <?php reviewStars((int) $mine['stars'], $lang); ?>
        </div>
        <?php reviewComment($mine['comment'], $lang); ?>
    <?php else: ?>
        <strong><?= $lang['rv_prompt'] ?></strong>
        <small><?= $lang['rv_help'] ?></small>
    <?php endif; ?>
    <?php if (!$mine || $reviewEntry['editable']): ?>
<?php /* The 24-hour editing window starts when the review was first posted. */ ?>
        <?php $deadline = $mine ? reviewTime($mine['created_at'])->add(new DateInterval('PT24H')) : null; ?>
        <?php if ($deadline): ?>
            <small><?= sprintf($lang['rv_until'], '<bdi>' . $deadline->format('d/m/Y H:i') . '</bdi>') ?></small>
        <?php endif; ?>
        <button type="button" class="btn btn-primary rv-primary" data-open-review
            <?php if ($deadline): ?>data-edit-seconds="<?= max(0, $deadline->getTimestamp() - $clock->getTimestamp()) ?>"<?php endif; ?>>
            <?php if (!$mine) icon('star'); ?> <?= $label ?>
        </button>
        <dialog class="rv-dialog" aria-labelledby="rv-title-<?= $id ?>" <?= $draft ? 'data-draft' : '' ?>>
<?php /* Return to this review on the same filtered page after submission. */ ?>
            <form action="<?= escapeHtml($listUrl($filter, $page)) ?>#review-<?= $id ?>" method="post"
                data-discard="<?= $lang['rv_discard'] ?>" data-busy="<?= $lang['rv_busy'] ?>" data-failed="<?= $lang['review_failed'] ?>"
                data-missing="<?= $lang['review_invalid_stars'] ?>" data-long="<?= $lang['review_invalid_comment'] ?>">
                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                <input type="hidden" name="reservation_id" value="<?= $id ?>">
                <input type="hidden" name="review_action" value="<?= $mine ? 'edit' : 'create' ?>">
                <div class="rv-heading">
                    <h2 id="rv-title-<?= $id ?>"><?= $label ?></h2>
                    <button type="button" data-close aria-label="<?= $lang['rv_cancel'] ?>">×</button>
                </div>
                <div class="rv-place">
                    <img src="<?= escapeHtml($row['image_path'] ?: 'assets/images/lamma.svg') ?>" alt="">
                    <div><strong><?= escapeHtml($row["name_$locale"]) ?></strong><small><?= escapeHtml($row["city_$locale"]) ?></small></div>
                </div>
                <fieldset>
                    <legend><?= $lang['rv_prompt'] ?></legend>
                    <div class="rv-picker">
                        <?php foreach ($lang['rv_scale'] as $value => $description): ?>
                            <label>
                                <input type="radio" name="stars" value="<?= $value ?>" required <?= $selected === $value ? 'checked' : '' ?>
                                    aria-describedby="rv-stars-error-<?= $id ?>" aria-label="<?= sprintf($lang['rv_out'], $value) ?> — <?= $description ?>" data-label="<?= $description ?>">
                                <?php icon('star'); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <output aria-live="polite"><?= $lang['rv_scale'][$selected] ?? '' ?></output>
                    <div class="rv-error" id="rv-stars-error-<?= $id ?>" role="alert" data-stars-error></div>
                </fieldset>
                <label for="rv-comment-<?= $id ?>"><?= $lang['rv_comment'] ?></label>
                <textarea id="rv-comment-<?= $id ?>" name="comment" dir="auto" rows="3" placeholder="<?= $lang['rv_hint'] ?>"
                    aria-describedby="rv-note-<?= $id ?> rv-error-<?= $id ?>"><?= "\n" . escapeHtml($comment) ?></textarea>
                <small class="rv-counter"><bdi><span><?= mb_strlen($comment) ?></span> / 1000</bdi></small>
                <small id="rv-note-<?= $id ?>"><?= $lang['rv_privacy'] ?></small>
                <div class="rv-error" id="rv-error-<?= $id ?>" role="alert" data-error></div>
                <button type="submit" class="btn btn-primary rv-primary w-100"><?= $lang[$mine ? 'rv_save' : 'rv_submit'] ?></button>
                <button type="button" class="w-100" data-close><?= $lang['rv_cancel'] ?></button>
            </form>
        </dialog>
    <?php endif; ?>
</section>

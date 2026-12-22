<?php
/** @var array $lang */
// Skip the jump link when the page has no review section.
if (!isset($reviewSummary)) return; ?>
<a class="rv-jump" href="#reviews"><?php reviewScore($reviewSummary, $lang); ?></a>

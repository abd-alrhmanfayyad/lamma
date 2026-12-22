<?php
/**
 * @var string $pageTitle
 * @var array $authQuery
 * @var array $lang
 * @var string $authSuffix
 */

if (!isset($isRegister)) {
    http_response_code(404);
    exit;
}
?>
<h1><?= escapeHtml($pageTitle) ?></h1>
<?php if (activeFavoriteIntent($authQuery) !== null): ?>
    <p class="favorite-intent"><?= escapeHtml($lang[$isRegister ? 'favorite_register' : 'favorite_login']) ?></p>
<?php endif; ?>

<?php if ($error !== null): ?>
    <?php
    // Match the error to the field the user needs to fix.
    $invalidField = match ($error) {
        'bad_name' => 'name',
        'bad_email', 'existing' => 'email',
        'bad_password' => 'password',
        'mismatch' => 'confirm',
        default => '',
    };
    ?>
    <p role="alert" data-error-field="<?= $invalidField ?>"><?= escapeHtml($lang[$error]) ?></p>
<?php endif; ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">

    <?php if ($isRegister): ?>
        <label class="d-block fw-bold" for="name"><?= escapeHtml($lang['name']) ?></label>
        <input class="form-control" id="name" name="name" autocomplete="name" dir="auto" required
               maxlength="100" value="<?= escapeHtml($name) ?>">
    <?php endif; ?>

    <label class="d-block fw-bold" for="email"><?= escapeHtml($lang['email']) ?></label>
    <input class="form-control" id="email" type="email" name="email" autocomplete="username" dir="ltr"
           maxlength="255" value="<?= escapeHtml($email) ?>" required>

    <?php foreach ($isRegister ? ['password', 'confirm'] : ['password'] as $field): ?>
        <div class="profile-password">
            <label id="<?= $field ?>_label" for="<?= $field ?>"><?= escapeHtml($lang[$field]) ?></label>
            <div class="profile-password-control d-grid">
                <input class="form-control" id="<?= $field ?>" type="password" name="<?= $field ?>" required dir="auto"
                       autocomplete="<?= $isRegister ? 'new-password' : 'current-password' ?>"
                       <?php if ($isRegister): ?>
                           pattern="<?= Auth::NEW_PASSWORD_PATTERN ?>" title="<?= escapeHtml($lang['bad_password']) ?>"
                           <?= $field === 'password' ? 'aria-describedby="hint"' : '' ?>
                       <?php endif; ?>>
                <?php require __DIR__ . '/password-toggle.php'; ?>
            </div>
            <?php if ($isRegister && $field === 'password'): ?>
                <small id="hint"><?= escapeHtml($lang['bad_password']) ?></small>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <button class="btn btn-primary w-100" type="submit"><?= escapeHtml($pageTitle) ?></button>
</form>
<?php /* Keep the return destination when switching between login and registration. */ ?>
<p>
    <?php if ($isRegister): ?>
        <?= escapeHtml($lang['returning']) ?>
        <a href="login.php<?= escapeHtml($authSuffix) ?>"><?= escapeHtml($lang['login']) ?></a>
    <?php else: ?>
        <?= escapeHtml($lang['new_here']) ?>
        <a href="register.php<?= escapeHtml($authSuffix) ?>"><?= escapeHtml($lang['register']) ?></a>
    <?php endif; ?>
</p>
</main>
<script src="<?= $hostAsset('assets/js/profile.js') ?>" defer></script>
</body>
</html>

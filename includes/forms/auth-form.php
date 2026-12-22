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

    <label class="d-block fw-bold" for="password"><?= escapeHtml($lang['password']) ?></label>
    <?php if ($isRegister): ?>
        <input class="form-control" id="password" type="password" name="password" required
               autocomplete="new-password" pattern="<?= Auth::NEW_PASSWORD_PATTERN ?>"
               title="<?= escapeHtml($lang['bad_password']) ?>" aria-describedby="hint">
        <small id="hint"><?= escapeHtml($lang['bad_password']) ?></small>

        <label class="d-block fw-bold" for="confirm"><?= escapeHtml($lang['confirm']) ?></label>
        <input class="form-control" id="confirm" type="password" name="confirm" autocomplete="new-password" required
               pattern="<?= Auth::NEW_PASSWORD_PATTERN ?>" title="<?= escapeHtml($lang['bad_password']) ?>">
    <?php else: ?>
        <input class="form-control" id="password" type="password" name="password" autocomplete="current-password" required>
    <?php endif; ?>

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
</body>
</html>

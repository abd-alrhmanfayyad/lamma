<?php
require_once __DIR__ . '/includes/setup/account.php';

// Keep personal details out of the browser cache.
header('Cache-Control: no-store');
$user = $accountUser;
if ($user === null) {
    header('Location: login.php');
    exit;
}

$error = null;
$profileError = null;
// The profile form starts with the saved values and keeps the typed ones after an error.
$name = $user['name'];
$phone = $user['phone'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && formField('action') === 'profile') {
    $name = trim(formField('name'));
    $phone = trim(formField('phone'));
    $profileError = $auth->updateProfile((int) $user['id'], $name, $phone);
    if ($profileError === null) {
        $_SESSION['profile_saved'] = true;
        header('Location: profile.php', true, 303);
        exit;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = $auth->changePassword(formField('current_password'), formField('new_password'), formField('confirm_password'));
    if ($error === null) {
        $_SESSION['password_changed'] = true;
        header('Location: profile.php#password-change-status', true, 303);
        exit;
    }
    // Another session may have changed the password during this request.
    if ($error === 'password_session_expired') {
        http_response_code(409);
        showPageError($lang[$error]);
    }
}

// Show the success message once, on the first request after the redirect.
$passwordChanged = $_SESSION['password_changed'] ?? false;
unset($_SESSION['password_changed']);
$profileSaved = $_SESSION['profile_saved'] ?? false;
unset($_SESSION['profile_saved']);
// Highlight the field that needs fixing after the server checks the password.
$invalidField = match ($error) {
    'incorrect_current_password' => 'current_password',
    'bad_password', 'same_password' => 'new_password',
    'mismatch' => 'confirm_password',
    default => '',
};
$passwordFields = [
    'current_password' => ['current_password', 'current-password'],
    'new_password' => ['new_password', 'new-password'],
    'confirm_password' => ['confirm', 'new-password'],
];

$pageTitle = $lang['account'];
$isHome = false;
require __DIR__ . '/includes/layout/header.php';
?>
<main class="profile">
    <a class="profile-back" href="index.php"><?= escapeHtml($lang['back']) ?></a>
    <h1><?= escapeHtml($pageTitle) ?></h1>

    <div class="profile-layout d-grid align-items-start">
        <section class="profile-card card" aria-labelledby="profile-identity">
            <div class="profile-identity d-flex align-items-center">
                <span class="avatar d-grid" aria-hidden="true"><?= escapeHtml(mb_substr($user['name'], 0, 1)) ?></span>
                <h2 id="profile-identity"><?= escapeHtml($lang['welcome']) ?> <bdi><?= escapeHtml($user['name']) ?></bdi></h2>
            </div>
            <dl class="profile-details">
                <dt><?= escapeHtml($lang['email']) ?></dt>
                <dd><bdi><?= escapeHtml($user['email']) ?></bdi></dd>
                <?php if (!empty($user['phone'])): ?>
                    <dt><?= escapeHtml($lang['phone']) ?></dt>
                    <dd><bdi dir="ltr"><?= escapeHtml($user['phone']) ?></bdi></dd>
                <?php endif; ?>
            </dl>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                <button type="submit" class="profile-logout"><?= escapeHtml($lang['logout']) ?></button>
            </form>
        </section>

        <section class="profile-card card" aria-labelledby="profile-edit">
            <h2 id="profile-edit"><?= escapeHtml($lang['edit_profile']) ?></h2>
            <?php if ($profileSaved): ?>
                <p class="profile-success d-flex align-items-center gap-2" role="status">
                    <?php icon('check'); ?> <?= escapeHtml($lang['profile_saved']) ?>
                </p>
            <?php endif; ?>
            <?php if ($profileError !== null): ?>
                <p role="alert" data-error-field="<?= $profileError === 'bad_name' ? 'name' : 'phone' ?>"><?= escapeHtml($lang[$profileError]) ?></p>
            <?php endif; ?>

            <form method="post" action="profile.php">
                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="profile">
                <div class="profile-field">
                    <label for="name"><?= escapeHtml($lang['name']) ?></label>
                    <input class="form-control" type="text" id="name" name="name" value="<?= escapeHtml($name) ?>"
                           required maxlength="100" autocomplete="name" dir="auto">
                </div>
                <div class="profile-field">
                    <label for="phone"><?= escapeHtml($lang['phone']) ?></label>
                    <input class="form-control" type="tel" id="phone" name="phone" value="<?= escapeHtml($phone) ?>"
                           maxlength="20" autocomplete="tel" dir="ltr" aria-describedby="phone-hint">
                    <small id="phone-hint"><?= escapeHtml($lang['phone_optional']) ?></small>
                </div>
                <button type="submit" class="profile-submit"><?= escapeHtml($lang['save_profile']) ?></button>
            </form>
        </section>

        <section class="profile-card card" aria-labelledby="password-change">
            <h2 id="password-change"><?= escapeHtml($lang['change_password']) ?></h2>
            <p class="profile-note"><?= escapeHtml($lang['password_session_note']) ?></p>
            <?php if ($passwordChanged): ?>
                <p class="profile-success d-flex align-items-center gap-2" id="password-change-status" role="status" tabindex="-1">
                    <?php icon('check'); ?> <?= escapeHtml($lang['password_changed']) ?>
                </p>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <p role="alert" data-error-field="<?= $invalidField ?>"><?= escapeHtml($lang[$error]) ?></p>
            <?php endif; ?>

            <form method="post" action="profile.php">
                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="password">
                <?php foreach ($passwordFields as $field => [$label, $autocomplete]): ?>
                    <div class="profile-password">
                        <label id="<?= $field ?>_label" for="<?= $field ?>"><?= escapeHtml($lang[$label]) ?></label>
                        <div class="profile-password-control d-grid">
                            <input class="form-control" type="password" id="<?= $field ?>" name="<?= $field ?>" required dir="auto"
                                   autocomplete="<?= $autocomplete ?>"
                                   <?php if ($autocomplete === 'new-password'): ?>
                                       pattern="<?= Auth::NEW_PASSWORD_PATTERN ?>" title="<?= escapeHtml($lang['bad_password']) ?>"
                                   <?php endif; ?>
                                   <?= $field === 'new_password' ? 'aria-describedby="password-hint"' : '' ?>>
                            <button type="button" hidden data-password-toggle
                                    aria-controls="<?= $field ?>" aria-labelledby="<?= $field ?>_visibility <?= $field ?>_label"
                                    data-show="<?= escapeHtml($lang['show_password']) ?>" data-hide="<?= escapeHtml($lang['hide_password']) ?>">
                                <span hidden id="<?= $field ?>_visibility"><?= escapeHtml($lang['show_password']) ?></span>
                                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M2 12Q6 5 12 5T22 12Q18 19 12 19T2 12Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                    <path class="eye-slash" d="M3 3L21 21"/>
                                </svg>
                            </button>
                        </div>
                        <?php if ($field === 'new_password'): ?>
                            <small id="password-hint"><?= escapeHtml($lang['bad_password']) ?></small>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <button type="submit" class="profile-submit"><?= escapeHtml($lang['save_password']) ?></button>
            </form>
        </section>
    </div>
</main>
<script src="<?= $hostAsset('assets/js/profile.js') ?>" defer></script>
</body>
</html>

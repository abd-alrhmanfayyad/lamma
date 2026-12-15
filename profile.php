<?php
require_once __DIR__ . '/includes/account.php';

$user = $auth->currentUser();
if ($user === null) {
    header('Location: login.php');
    exit;
}

$pageTitle = $lang['account'];
require __DIR__ . '/includes/account-header.php';
?>
<h1><?= escapeHtml($lang['welcome']) ?> <bdi><?= escapeHtml($user['name']) ?></bdi></h1>
<p><bdi><?= escapeHtml($user['email']) ?></bdi></p>
<form method="post" action="logout.php">
    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
    <button><?= escapeHtml($lang['logout']) ?></button>
</form>
</main>
</body>
</html>

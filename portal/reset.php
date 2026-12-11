<?php
// Second step of "Forgot your password?": the client opens the emailed link and sets a new password.
require_once __DIR__ . '/lib/resets.php';
portal_session();
portal_no_cache();
header('Referrer-Policy: no-referrer');

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$pdo   = portal_db();
$clientId = reset_find($pdo, $token);

$error = '';
if ($clientId && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (strlen($password) < 10 || strlen($password) > 1024) {
        $error = 'Your new password needs at least 10 characters.';
    } elseif (!hash_equals($password, $confirm)) {
        $error = "The two passwords don't match.";
    } else {
        reset_finish($pdo, $clientId, $password);
        $stmt = $pdo->prepare('SELECT email FROM clients WHERE id = ?');
        $stmt->execute([$clientId]);
        $row = $stmt->fetch();
        if ($row) {
            login_clear_failures($pdo, portal_hash(strtolower($row['email'])));
        }
        flash_set('Your password has been changed. You can sign in with it now.');
        portal_redirect('login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Choose a new password | Sunny Monkeys</title>
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="/assets/images/fav.png?v=2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Barlow:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/portal/assets/portal.css?v=3">
</head>
<body>
    <div class="login-wrap">
        <div class="login-box">
            <div class="login-logo">
                <a href="/"><span class="mark" aria-hidden="true"></span>Sunny Monkeys</a>
            </div>
            <div class="login-card">
                <h2>Choose a new password</h2>
                <?php if (!$clientId): ?>
                    <div class="error-box" role="alert">This link has expired or was already used.</div>
                    <p><a href="/portal/forgot.php">Request a new link</a></p>
                <?php else: ?>
                    <?php if ($error): ?><div class="error-box" role="alert"><?= h($error) ?></div><?php endif; ?>
                    <form method="POST" action="/portal/reset.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="token" value="<?= h($token) ?>">
                        <div class="lf-group">
                            <label for="lf-pass">New password (10 characters or more)</label>
                            <input type="password" id="lf-pass" name="password" required minlength="10" maxlength="1024" autocomplete="new-password" autofocus>
                        </div>
                        <div class="lf-group">
                            <label for="lf-confirm">Type it again</label>
                            <input type="password" id="lf-confirm" name="confirm" required minlength="10" maxlength="1024" autocomplete="new-password">
                        </div>
                        <button type="submit" class="login-btn-main">Save new password</button>
                    </form>
                <?php endif; ?>
                <div class="login-footer"><a href="/portal/login.php">Back to sign in</a></div>
            </div>
            <div class="login-back"><a href="/">Back to Sunny Monkeys</a></div>
        </div>
    </div>
</body>
</html>

<?php
// "Forgot your password?": emails a client a one-time link to set a new password.
// The page says the same thing whether or not the email has an account.
require_once __DIR__ . '/lib/resets.php';
portal_session();
if (!empty($_SESSION['user_id']) || !empty($_SESSION['admin_id'])) {
    portal_redirect(!empty($_SESSION['admin_id']) ? 'admin/index.php' : 'dashboard.php');
}
portal_no_cache();

$error   = '';
$sent    = false;
$pending = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($email === '' || strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter the email address you sign in with.';
    } else {
        $pdo         = portal_db();
        $ipHash      = portal_ip_hash();
        $accountHash = portal_hash('reset|' . strtolower($email));

        if (reset_request_blocked($pdo, $ipHash, $accountHash)) {
            $error = 'Too many requests. Please wait 15 minutes and try again.';
        } else {
            reset_record_request($pdo, $ipHash, $accountHash);
            $stmt = $pdo->prepare('SELECT id, name, email FROM clients WHERE email = ?');
            $stmt->execute([$email]);
            $client = $stmt->fetch();
            if ($client) {
                // The email goes out after the page is sent (see the end of this file), so the
                // response time doesn't show whether the address has an account.
                $pending = ['email' => $client['email'], 'name' => $client['name'], 'token' => reset_create($pdo, (int) $client['id'])];
            }
            $sent = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset your password | Sunny Monkeys</title>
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
                <h2>Reset your password</h2>
                <?php if ($sent): ?>
                    <div class="success" role="status">If that email has a client account, we've sent it a link to choose a new password. The link works for one hour.</div>
                    <p>Nothing in your inbox after a few minutes? Check your spam folder, or email <a href="mailto:contact@sunnymonkeys.com">contact@sunnymonkeys.com</a>.</p>
                <?php else: ?>
                    <p>Enter the email you sign in with and we'll send you a link to choose a new password.</p>
                    <?php if ($error): ?><div class="error-box" role="alert"><?= h($error) ?></div><?php endif; ?>
                    <form method="POST" action="/portal/forgot.php">
                        <?= csrf_field() ?>
                        <div class="lf-group">
                            <label for="lf-email">Email address</label>
                            <input type="email" id="lf-email" name="email" required autofocus autocomplete="username" maxlength="200" placeholder="you@company.com" value="<?= h($_POST['email'] ?? '') ?>">
                        </div>
                        <button type="submit" class="login-btn-main">Send reset link</button>
                    </form>
                <?php endif; ?>
                <div class="login-footer"><a href="/portal/login.php">Back to sign in</a></div>
            </div>
            <div class="login-back"><a href="/">Back to Sunny Monkeys</a></div>
        </div>
    </div>
</body>
</html>
<?php
if ($pending) {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } else {
        flush();
    }
    if (is_file(__DIR__ . '/config/mail.php')) {
        require_once __DIR__ . '/config/mail.php';
    }
    require_once __DIR__ . '/lib/mailer.php';
    $body = "Hi " . $pending['name'] . ",\n\n"
          . "Someone asked to reset the password for your Sunny Monkeys client portal. "
          . "To choose a new password, open this link within the next hour:\n\n"
          . PORTAL_BASE . 'reset.php?token=' . $pending['token'] . "\n\n"
          . "If you didn't ask for this, you can ignore this email and your password stays the same.\n\n"
          . "Sunny Monkeys\ncontact@sunnymonkeys.com";
    $result = sm_send_mail($pending['email'], 'Reset your Sunny Monkeys portal password', $body);
    if ($result !== true) {
        error_log('portal: password reset email not sent: ' . $result);
    }
}

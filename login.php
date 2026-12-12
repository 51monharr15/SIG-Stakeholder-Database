<?php // stakeholders/login.php — choose how to sign in
require 'config.php';
session_start();
require 'includes/helpers.php';

if (!empty($_GET['next'])) $_SESSION['login_next'] = (string)$_GET['next'];
$providers = enabled_providers();
$sent  = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'That doesn\'t look like an email address.';
    } else {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $stmt = $pdo->prepare('SELECT
            (SELECT COUNT(*) FROM email_login_tokens WHERE email = ? AND created_at > NOW() - INTERVAL 1 HOUR),
            (SELECT COUNT(*) FROM email_login_tokens WHERE requested_ip = ? AND created_at > NOW() - INTERVAL 1 HOUR)');
        $stmt->execute([$email, $ip]);
        [$perEmail, $perIp] = $stmt->fetch(PDO::FETCH_NUM);
        if ($perEmail >= 3 || $perIp >= 10) {
            $error = 'Too many sign-in emails in the last hour. Use the most recent one, or try again later.';
        } else {
            $token = random_token();
            $pdo->prepare('INSERT INTO email_login_tokens (token_hash, email, requested_ip, expires_at) VALUES (?,?,?, NOW() + INTERVAL 30 MINUTE)')
                ->execute([hash('sha256', $token), $email, $ip]);
            $link = auth_url('auth_email.php?t=' . $token);
            $text = "Use this link to sign in to the Stroke Ecosystem stakeholder database:\n\n$link\n\n"
                  . "It works once and expires in 30 minutes. If you didn't ask for it, ignore this email.\n";
            if (send_email($email, 'Your sign-in link', $text)) {
                $sent = true;
            } else {
                $error = 'The email couldn\'t be sent. Try again in a minute, or use another way to sign in.';
            }
        }
    }
}

$pageTitle   = 'Sign in';
$breadcrumbs = [['label' => 'Sign in']];
require 'includes/header.php';
?>
<div class="page-header"><h1>Sign in</h1></div>
<?php show_flash(); ?>
<div class="card login-box">
  <div class="card-body">
    <p>Anyone with the site password can read everything. Sign in to edit your own entry, and anything you're an admin of. <a href="help.php#signing-in">How signing in works</a>.</p>
    <?php foreach ($providers as $key => $p): ?>
      <a class="btn btn-ghost" href="auth_start.php?provider=<?= h($key) ?>">Sign in with <?= h($p['label']) ?></a>
    <?php endforeach; ?>
    <?php if ($providers): ?><div class="login-or">or get a link by email</div><?php endif; ?>

    <?php if ($sent): ?>
      <div class="alert alert-success">Check your email for a sign-in link. It works once and lasts 30 minutes.</div>
    <?php else: ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
      <form method="POST">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="email">Email address</label>
          <input type="email" id="email" name="email" class="form-control" required autocomplete="email" placeholder="name@example.org" value="<?= h($_POST['email'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-primary">Email me a sign-in link</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php require 'includes/footer.php'; ?>

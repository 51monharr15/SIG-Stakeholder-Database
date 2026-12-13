<?php // stakeholders/login.php — choose how to sign in
require 'config.php';
require_once __DIR__ . '/includes/session.php';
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
            $keep = (string)($_POST['keep'] ?? '0');
            $link = auth_url('auth_email.php?t=' . $token . (isset(keep_options()[$keep]) && $keep !== '0' ? '&k=' . $keep : ''));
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
<?php if (!empty($_SESSION['timed_out'])): unset($_SESSION['timed_out']); ?>
  <div class="alert alert-info">You were signed out because the page wasn't used for a while. Sign in again to carry on.</div>
<?php endif; ?>
<?php show_flash(); ?>
<div class="alert alert-warning" id="cookie-warning" hidden>Your browser is blocking cookies for this site, so signing in won't work. Allow cookies for stroke.logicalmodel.net, then reload this page. <a href="help.php#cookies">Why we need one cookie</a>.</div>
<div class="card login-box">
  <div class="card-body">
    <p>Anyone with the site password can read everything. Sign in to edit your own entry, and anything you're an admin of. <a href="help.php#signing-in">How signing in works</a>.</p>
    <?php if (feature_setting('agreement') === 'everyone'): ?>
      <p>Signing up means you agree we may email you about genuine things: your entry, the running of this database, and news connected to its purpose. <a href="help.php#privacy">More</a></p>
    <?php endif; ?>
    <label class="checkbox-line">
      <select id="keep-box" class="form-control">
        <?php foreach (keep_options() as $v => $label): ?><option value="<?= h($v) ?>" <?= $v === '0' ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php if ($providers): ?>
      <form method="GET" action="auth_start.php" class="login-providers">
        <input type="hidden" name="keep" value="0" class="keep-field">
        <?php foreach ($providers as $key => $p): ?>
          <button class="btn btn-ghost" name="provider" value="<?= h($key) ?>">Sign in with <?= h($p['label']) ?></button>
        <?php endforeach; ?>
      </form>
      <div class="login-or">or get a link by email</div>
    <?php endif; ?>

    <?php if ($sent): ?>
      <div class="alert alert-success">Check your email for a sign-in link. It works once and lasts 30 minutes.</div>
    <?php else: ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="keep" value="0" class="keep-field">
        <div class="form-group">
          <label for="email">Email address</label>
          <input type="email" id="email" name="email" class="form-control" required autocomplete="email" placeholder="name@uni.edu" value="<?= h($_POST['email'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-primary">Email me a sign-in link</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<script>
(function () {
  if (!navigator.cookieEnabled) document.getElementById('cookie-warning').hidden = false;
  var box = document.getElementById('keep-box');
  box.addEventListener('change', function () {
    document.querySelectorAll('.keep-field').forEach(function (f) { f.value = box.value; });
  });
})();
</script>
<?php require 'includes/footer.php'; ?>

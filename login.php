<?php // stakeholders/login.php — choose how to sign in
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!empty($_GET['next'])) $_SESSION['login_next'] = (string)$_GET['next'];
// Cancel goes back to the page the visitor came from (same site only), else the home page
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $ref = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($ref && ($ref['host'] ?? '') === ($_SERVER['HTTP_HOST'] ?? '') && strpos($ref['path'] ?? '', '/stakeholders/') === 0 && strpos($ref['path'], 'login.php') === false) {
        $_SESSION['login_back'] = $ref['path'] . (isset($ref['query']) ? '?' . $ref['query'] : '');
    }
}
$cancelHref = $_SESSION['login_back'] ?? 'index.php';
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
            $keep = (string)($_POST['keep'] ?? '30');
            $link = auth_url('auth_email.php?t=' . $token . '&k=' . rawurlencode($keep === 'shared' ? 'shared' : (string)keep_minutes($keep)));
            if (send_templated($email, 'sign-in-link', ['link' => $link])) {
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
<?php if (!empty($_GET['next']) && empty($_POST)): ?><div class="alert alert-info">Sign in to make the change you asked for. After signing in, the page behind the button you pressed opens.</div><?php endif; ?>
<div class="alert alert-warning" id="cookie-warning" hidden>Your browser is refusing to let us remember that you're signed in, so signing in won't work. Change your browser's privacy setting to let stroke.logicalmodel.net remember you, then reload this page. <a href="help.php#cookies">Why we need this</a>.</div>
<div class="card login-box">
  <div class="card-body">
    <div class="tight-text"><style>.tight-text p{margin:0 0 .3rem}</style><?= page_text_html('sign-in') ?><?= page_text_html('site-password') ?></div>
    <div class="keep-line" style="margin:.4rem 0;display:flex;flex-wrap:wrap;gap:.2rem 1rem;align-items:baseline">
      <label class="checkbox-line"><input type="checkbox" id="remember-me"> Remember me</label>
      <style>#keep-choices[hidden]{display:none !important}</style><span id="keep-choices" style="display:contents">
        <label class="checkbox-line"><input type="radio" name="keep_choice" value="shared" checked> till I leave the site or up to 5 minutes idle time (strongly suggested on shared computers)</label>
        <label class="checkbox-line"><input type="radio" name="keep_choice" value="10080"> up to 1 week idle</label>
        <label class="checkbox-line"><input type="radio" name="keep_choice" value="43200"> up to 1 month idle</label>
        <label class="checkbox-line"><input type="radio" name="keep_choice" value="525600"> up to 1 year idle</label>
      </span>
    </div>
    <?php if ($providers): ?>
      <form method="GET" action="auth_start.php" class="login-providers">
        <input type="hidden" name="keep" value="shared" class="keep-field">
        <?php foreach ($providers as $key => $p): ?>
          <button class="btn btn-ghost" name="provider" value="<?= h($key) ?>">Sign in with <?= $key === 'orcid' ? 'my ORCID' : h($p['label']) ?></button>
        <?php endforeach; ?>
      </form>
    <?php endif; ?>

    <?php if ($sent): ?>
      <div class="alert alert-success">Check your email for a sign-in link. It works once and lasts 30 minutes.</div><p><a href="<?= h($cancelHref) ?>" class="btn btn-ghost">Cancel</a></p>
    <?php else: ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="keep" value="shared" class="keep-field">
        <div class="form-group">
          <label for="email">or get a link via my email:</label>
          <input type="email" id="email" name="email" class="form-control" required autocomplete="email" placeholder="name@uni.edu" value="<?= h($_POST['email'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-primary">Email me a sign-in link</button> <a href="<?= h($cancelHref) ?>" class="btn btn-ghost">Cancel</a>
      </form>
    <?php endif; ?>
  </div>
</div>
<script>
(function () {
  if (!navigator.cookieEnabled) document.getElementById('cookie-warning').hidden = false;
  var radios = document.querySelectorAll('input[name=keep_choice]');
  var remember = document.getElementById('remember-me'), choices = document.getElementById('keep-choices');
  function sync() {
    var v = 'shared';
    if (remember.checked) radios.forEach(function (r) { if (r.checked) v = r.value; });
    choices.hidden = !remember.checked;
    document.querySelectorAll('.keep-field').forEach(function (f) { f.value = v; });
  }
  remember.addEventListener('change', sync);
  radios.forEach(function (r) { r.addEventListener('change', sync); });
  sync();
})();
</script>
<?php require 'includes/footer.php'; ?>

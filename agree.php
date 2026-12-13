<?php // stakeholders/agree.php — signing up means agreeing we may email you about genuine things
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
if (!$me) redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!empty($_POST['agree'])) {
        $pdo->prepare('UPDATE users SET agreed_at = NOW() WHERE user_id = ?')->execute([(int)$me['user_id']]);
        after_login_redirect();
    }
    $_SESSION = [];
    session_regenerate_id(true);
    set_flash('info', 'You haven\'t signed up, and you\'re signed out. If someone has added you to the database, your entry stays as it is.');
    redirect('login.php');
}

$pageTitle   = 'Signing up';
$breadcrumbs = [['label' => 'Signing up']];
require 'includes/header.php';
?>
<div class="page-header"><h1>One thing before you start</h1></div>
<div class="card login-box"><div class="card-body">
  <p>By signing up, you agree that the Stroke Improvement Group may contact you to keep this database aligned to its purpose: about your entry, how the database is run, and news connected to that purpose, which is stroke research and peer support. We don't sell or pass on your address.</p>
  <p>Once you're signed up, you choose whether other users can message you. They never see your address unless you reply.</p>
  <p>A message sent through the system goes as an email straight to the other person. No copy is kept and nobody else sees its text. Only the fact that a message was sent (from, to and the time) is logged.</p>
  <p>If you'd rather not, nothing else changes: if someone has added you to the database, your entry stays as it is. <a href="help.php#privacy">What we hold and who sees it</a>.</p>
  <form method="POST" class="inline-form"><?= csrf_field() ?><button class="btn btn-primary" name="agree" value="1">I agree, sign me up</button></form>
  <form method="POST" class="inline-form"><?= csrf_field() ?><button class="btn btn-ghost">No thanks, sign me out</button></form>
</div></div>
<?php require 'includes/footer.php'; ?>

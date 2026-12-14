<?php // stakeholders/forget.php — "Remove me from this register" (the right to be forgotten)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$pid   = (int)($_REQUEST['person_id'] ?? 0);
$token = (string)($_REQUEST['t'] ?? '');
$me    = current_user();
$msg   = '';
$error = '';

// The signed-in owner of the entry can do it straight away
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'self') {
    csrf_check();
    if ($me && $pid && (int)$me['person_id'] === $pid) {
        forget_person($pdo, $pid, sender_email($pdo, $me));
        $_SESSION = [];
        session_regenerate_id(true);
        set_flash('success', 'You have been removed from the register. Your entry now reads "' . FORGOTTEN_NAME . '", and your sign-in has been deleted.');
        redirect('login.php');
    }
    redirect('forget.php');
}

// Following the emailed link: one more press, so that mail scanners opening links can't trigger it
if ($token !== '') {
    $st = $pdo->prepare('SELECT * FROM forget_requests WHERE token_hash = ? AND confirmed_at IS NULL AND expires_at > NOW()');
    $st->execute([hash('sha256', $token)]);
    $req = $st->fetch(PDO::FETCH_ASSOC);
    if (!$req) {
        $error = 'That link has expired or has already been used. You can ask again below.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $pdo->prepare('UPDATE forget_requests SET confirmed_at = NOW() WHERE request_id = ?')->execute([(int)$req['request_id']]);
        $email   = (string)$req['email'];
        $entries = entries_for_email($pdo, $email);
        $target  = (int)$req['person_id'];
        if ($target && in_array($target, $entries, true)) {
            forget_person($pdo, $target, $email);
            $msg = 'Done. You have been removed from the register.';
        } elseif (!$target && $entries) {
            foreach ($entries as $e) forget_person($pdo, $e, $email);
            $msg = 'Done. You have been removed from the register.';
        } elseif ($target) {
            todo_add($pdo, 'forget_check', 'Someone confirmed the address ' . $email . ' and asked for an entry to be forgotten, but that address isn\'t on the entry. Check before forgetting it.',
                     null, null, $target, ['email' => $email]);
            $msg = 'Thank you. That address isn\'t on the entry, so an administrator will check and be in touch at ' . $email . '.';
        } else {
            todo_add($pdo, 'forget_none', 'Someone confirmed the address ' . $email . ' and asked to be removed, but no entry has that address.', null, null, null, ['email' => $email]);
            $msg = 'Thank you. We couldn\'t find an entry with that address, so an administrator will check and be in touch at ' . $email . '.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Asking: send a confirmation link to the address given
    csrf_check();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'That doesn\'t look like an email address.';
    } else {
        $t = random_token();
        $pdo->prepare('INSERT INTO forget_requests (token_hash, person_id, email, expires_at) VALUES (?,?,?, NOW() + INTERVAL 7 DAY)')
            ->execute([hash('sha256', $t), $pid ?: null, $email]);
        $text = "Hello,\n\nSomeone asked for the person with this email address to be removed from the stroke stakeholder register run by the " . group_full() . ".\n\n"
              . "If that was you, confirm it here:\n\n{{Confirm my removal|" . auth_url('forget.php?t=' . $t) . "}}\n\n"
              . "The link lasts 7 days. If you didn't ask, ignore this email and nothing will change.\n";
        send_email($email, 'Confirm your removal from the stroke stakeholder register', $text);
        $msg = 'We\'ve emailed a confirmation link to ' . $email . '. Nothing happens until you click it.';
    }
}

$pageTitle   = 'Remove me from this register';
$breadcrumbs = [['label' => 'Remove me from this register']];
require 'includes/header.php';
?>
<div class="page-header"><h1>Remove me from this register</h1></div>
<?php show_flash(); ?>
<div class="card login-box"><div class="card-body">
<?php if ($msg): ?>
  <div class="alert alert-success"><?= h($msg) ?></div>
<?php elseif ($token !== '' && !$error): ?>
  <p>Press the button to confirm. Your entry will read "<?= h(FORGOTTEN_NAME) ?>": your name, contact details, ORCID iD, town, photo, notes and role titles are removed, and any sign-in is deleted. We keep a scrambled form of your email address so you aren't added again.</p>
  <form method="POST"><?= csrf_field() ?><input type="hidden" name="t" value="<?= h($token) ?>">
    <button class="btn btn-primary">Yes, remove me</button></form>
<?php else: ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
  <?php if ($me && $pid && (int)$me['person_id'] === $pid): ?>
    <p>This is your entry. Removing it replaces your name with "<?= h(FORGOTTEN_NAME) ?>", removes your contact details, ORCID iD, town, photo, notes and role titles, and deletes your sign-in.</p>
    <form method="POST" onsubmit="return confirm('Remove yourself from the register? This can\'t be undone.')"><?= csrf_field() ?>
      <input type="hidden" name="person_id" value="<?= $pid ?>"><input type="hidden" name="do" value="self">
      <button class="btn btn-danger btn-danger-solid">Remove me now</button></form>
  <?php else: ?>
    <p>Give your email address. We'll email you a link to confirm it's yours, and nothing happens until you click it.</p>
    <form method="POST"><?= csrf_field() ?>
      <?php if ($pid): ?><input type="hidden" name="person_id" value="<?= $pid ?>"><?php endif; ?>
      <div class="form-group"><label for="email">Your email address</label>
        <input type="email" id="email" name="email" class="form-control" required placeholder="name@uni.edu"></div>
      <button class="btn btn-primary">Email me a confirmation link</button>
    </form>
  <?php endif; ?>
<?php endif; ?>
</div></div>
<?php require 'includes/footer.php'; ?>

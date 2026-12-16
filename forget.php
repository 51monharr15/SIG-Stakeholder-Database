<?php // stakeholders/forget.php — removing a person from the register (the right to be forgotten)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$pid   = (int)($_REQUEST['person_id'] ?? 0);
$token = (string)($_REQUEST['t'] ?? '');
$me    = current_user();
$msg   = '';
$error = '';
$who   = '';   // the name of the person whose entry this page is about, when known
if ($pid && ($pr = person_row($pdo, $pid)) && $pr['full_name'] !== FORGOTTEN_NAME) $who = trim(($pr['title_before'] ? $pr['title_before'] . ' ' : '') . $pr['full_name']);
$whoOr = $who !== '' ? $who : 'the person';

// The signed-in owner of the entry can do it straight away
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'self') {
    csrf_check();
    if ($me && $pid && (int)$me['person_id'] === $pid) {
        forget_person($pdo, $pid, sender_email($pdo, $me));
        $_SESSION = [];
        session_regenerate_id(true);
        set_flash('success', 'The entry for ' . $whoOr . ' now reads "' . FORGOTTEN_NAME . '", and the sign-in for ' . $whoOr . ' has been deleted. You are signed out.');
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
            $nm = ($tr = person_row($pdo, $target)) ? $tr['full_name'] : 'the person';
            forget_person($pdo, $target, $email);
            $msg = 'Done. The entry for ' . $nm . ' now reads "' . FORGOTTEN_NAME . '", and the personal details and sign-in for ' . $nm . ' have been deleted.';
        } elseif (!$target && $entries) {
            $names = [];
            foreach ($entries as $e) { $names[] = ($tr = person_row($pdo, $e)) ? $tr['full_name'] : 'the person'; forget_person($pdo, $e, $email); }
            $msg = 'Done. The entries for ' . implode(' and ', $names) . ' now read "' . FORGOTTEN_NAME . '", and the personal details and sign-ins have been deleted.';
        } elseif ($target && ($orgName = email_matches_linked_organisation($pdo, $target, $email)) !== '') {
            $nm = ($tr = person_row($pdo, $target)) ? $tr['full_name'] : 'the person';
            forget_person($pdo, $target, $email);
            $msg = 'Done. The address ' . $email . ' belongs to the website of ' . $orgName . ', which the entry for ' . $nm . ' is linked to. The entry for ' . $nm . ' now reads "' . FORGOTTEN_NAME . '", and the personal details and sign-in for ' . $nm . ' have been deleted.';
        } elseif ($target) {
            todo_add($pdo, 'forget_check', 'Someone confirmed the address ' . $email . ' and asked for an entry to be forgotten, but that address is not on the entry and is not on the website of any organisation the entry is linked to. Check before forgetting it, for example by emailing that address and asking for the person\'s organisation and role.',
                     null, null, $target, ['email' => $email]);
            $msg = 'Thank you. The address ' . $email . ' is not held on that entry, so an administrator will check and be in touch at ' . $email . '.';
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
        send_templated($email, 'forget-confirm', ['group_full' => group_full(), 'name' => $who !== '' ? $who : 'the person with this email address', 'link' => auth_url('forget.php?t=' . $t)]);
        $msg = 'We have emailed a confirmation link to ' . $email . '. The register stays unchanged until that link is opened and the confirm button on the page it opens is pressed.';
    }
}

$pageTitle   = 'Right to be Forgotten';
$breadcrumbs = [['label' => $pageTitle]];
require 'includes/header.php';
?>
<div class="page-header"><h1><?= h($pageTitle) ?></h1></div>
<?php show_flash(); ?>
<div class="card login-box"><div class="card-body">
<?php if ($msg): ?>
  <div class="alert alert-success"><?= h($msg) ?></div>
<?php elseif ($token !== '' && !$error): ?>
  <p>Press the button to confirm. After you press it, the entry for the person this link was sent for will read "<?= h(FORGOTTEN_NAME) ?>": your name, contact details, ORCID iD, town, photo and notes are removed, and any sign-in is deleted. The posts you held stay listed against their organisations and projects, without your name. We keep a scrambled form of your email address so you aren't added again.</p>
  <form method="POST"><?= csrf_field() ?><input type="hidden" name="t" value="<?= h($token) ?>">
    <button class="btn btn-primary">Confirm: the person this link was sent for exercises the right to be forgotten</button></form>
<?php else: ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
  <?php if ($me && $pid && (int)$me['person_id'] === $pid): ?>
    <p>I am identified by the entry for <?= h($who) ?>, and I am signed in as <?= h($who) ?>. Pressing the button below replaces the name <?= h($who) ?> with "<?= h(FORGOTTEN_NAME) ?>", removes your contact details, ORCID iD, town, photo and notes, and deletes your sign-in. The posts you held stay listed against their organisations and projects, without your name.</p>
    <form method="POST" onsubmit="return confirm('Replace the name <?= h(addslashes($who)) ?> and delete the personal details and sign-in for <?= h(addslashes($who)) ?>? Being forgotten can only be reversed with the assistance of a system admin.')"><?= csrf_field() ?>
      <input type="hidden" name="person_id" value="<?= $pid ?>"><input type="hidden" name="do" value="self">
      <button class="btn btn-danger btn-danger-solid">I exercise my right to be forgotten</button></form>
  <?php else: ?>
    <p><?= $who !== '' ? 'To exercise the right to be forgotten for ' . h($who) . ', nominate an email address.' : 'To exercise the right to be forgotten, nominate an email address.' ?> We will email the nominated address instructions and a link. The register stays unchanged until the link is opened and its confirm button is pressed.</p>
    <form method="POST"><?= csrf_field() ?>
      <?php if ($pid): ?><input type="hidden" name="person_id" value="<?= $pid ?>"><?php endif; ?>
      <div class="form-group"><label for="email">Nominated email address<?= $who !== '' ? ' for ' . h($who) : '' ?></label>
        <input type="email" id="email" name="email" class="form-control" required placeholder="name@uni.edu"></div>
      <button class="btn btn-primary">Email instructions to the nominated address</button>
    </form>
  <?php endif; ?>
<?php endif; ?>
</div></div>
<?php require 'includes/footer.php'; ?>

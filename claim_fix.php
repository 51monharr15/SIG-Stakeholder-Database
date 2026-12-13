<?php // stakeholders/claim_fix.php — "That's me", "My email has changed", "Merge into my entry", "This isn't me"
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$action = (string)($_REQUEST['action'] ?? '');
$pid    = (int)($_REQUEST['person_id'] ?? 0);
$back   = 'person_detail.php?id=' . $pid;
$p      = person_row($pdo, $pid);
if (!$p) redirect('persons.php');
if (!feature('claim_fixes')) {
    set_flash('info', 'That isn\'t available yet.');
    redirect($back);
}
$me = current_user();

if ($action === 'email_changed') {
    if (person_is_claimed($pdo, $pid)) { set_flash('info', 'This entry has already been claimed.'); redirect($back); }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $note  = trim((string)($_POST['note'] ?? ''));
        $ip    = $_SERVER['REMOTE_ADDR'] ?? '';
        $stmt  = $pdo->prepare("SELECT COUNT(*) FROM admin_todos WHERE kind = 'email_changed' AND created_at >= NOW() - INTERVAL 1 DAY AND (person_id = ? OR data_json LIKE ?)");
        $stmt->execute([$pid, '%"ip":' . json_encode($ip) . '%']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'That doesn\'t look like an email address.';
        } elseif ((int)$stmt->fetchColumn() >= 3) {
            $error = 'Several requests have already been made today. Try again tomorrow.';
        } else {
            todo_add($pdo, 'email_changed', 'Someone asked to claim ' . $p['full_name'] . '\'s entry with a different email address, ' . $email . '.',
                     null, null, $pid, ['email' => $email, 'note' => mb_substr($note, 0, 1000), 'ip' => $ip, 'old_email' => $p['email']]);
            set_flash('success', 'Thanks. An admin will check this, then send the claim link to ' . $email . '.');
            redirect($back);
        }
    }
    $pageTitle   = 'My email has changed';
    $breadcrumbs = [['label' => 'People', 'url' => 'persons.php'], ['label' => $p['full_name'], 'url' => $back], ['label' => 'My email has changed']];
    require 'includes/header.php';
    ?>
    <div class="page-header"><h1>My email has changed</h1></div>
    <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
    <div class="card login-box"><div class="card-body">
      <p>The entry for <strong><?= h($p['full_name']) ?></strong> has the address <?= h(mask_email((string)$p['email'])) ?>. If that's out of date, give your current one. An admin checks it, so nobody can take over someone else's entry, then the claim link goes to the address you give.</p>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="email_changed"><input type="hidden" name="person_id" value="<?= $pid ?>">
        <div class="form-group"><label for="email">Your current email address</label>
          <input type="email" id="email" name="email" class="form-control" required placeholder="name@uni.edu" value="<?= h($_POST['email'] ?? '') ?>"></div>
        <div class="form-group"><label for="note">Anything that helps the admin (optional)</label>
          <textarea id="note" name="note" class="form-control" rows="3" placeholder="For example: I moved from one university to another in 2024"><?= h($_POST['note'] ?? '') ?></textarea></div>
        <button class="btn btn-primary">Send to the admins</button> <a href="<?= h($back) ?>" class="btn btn-ghost">Cancel</a>
      </form>
    </div></div>
    <?php
    require 'includes/footer.php';
    exit;
}

// The rest need you signed in, and are buttons (POST)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect($back);
csrf_check();
if (!$me) { set_flash('danger', 'Sign in first.'); redirect('login.php?next=' . urlencode('/stakeholders/' . $back)); }

switch ($action) {
    case 'not_me':
        if (!person_is_claimed($pdo, $pid)) redirect($back);
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE person_id = ?');
        $stmt->execute([$pid]);
        todo_add($pdo, 'not_me', user_label($me) . ' says the entry for ' . $p['full_name'] . ' is them, and they didn\'t claim it.',
                 null, null, $pid, ['claimed_by_user' => (int)$stmt->fetchColumn(), 'reporter_person' => (int)$me['person_id']]);
        set_flash('success', 'Thanks. The admins have been told and will look into it.');
        redirect($back);

    case 'merge_mine':
        if (person_is_claimed($pdo, $pid) || empty($me['person_id']) || !my_emails_on_person($pdo, $pid)) {
            set_flash('danger', 'You can only merge an unclaimed entry that has your email address on it.');
            redirect($back);
        }
        $mine = (int)$me['person_id'];
        try {
            merge_persons($pdo, $mine, $pid, 'claim_fix.php');
        } catch (Throwable $e) {
            error_log('merge_mine: ' . $e->getMessage());
            set_flash('danger', 'The merge didn\'t complete, and nothing was changed.');
            redirect($back);
        }
        todo_add($pdo, 'self_merge', user_label($me) . ' merged the entry "' . $p['full_name'] . '" (' . $pid . '), which had their email address, into their own entry.',
                 null, null, $mine, ['removed' => $p]);
        set_flash('success', 'Merged. Everything from that entry is now part of yours.');
        redirect('person_detail.php?id=' . $mine);

    case 'not_me_email':
        $emails = my_emails_on_person($pdo, $pid);
        if (person_is_claimed($pdo, $pid) || !$emails) redirect($back);
        foreach ($emails as $e) {
            $pdo->prepare('UPDATE persons SET email = NULL WHERE person_id = ? AND LOWER(TRIM(email)) = ?')->execute([$pid, $e]);
            $pdo->prepare('UPDATE person_organisation_roles SET email = NULL WHERE person_id = ? AND LOWER(TRIM(email)) = ?')->execute([$pid, $e]);
            $pdo->prepare('UPDATE person_project_roles SET email = NULL WHERE person_id = ? AND LOWER(TRIM(email)) = ?')->execute([$pid, $e]);
        }
        todo_add($pdo, 'email_not_me', user_label($me) . ' says the entry for ' . $p['full_name'] . ' isn\'t them. Their address (' . implode(', ', $emails) . ') was on it and has been taken off.',
                 null, null, $pid, ['emails' => $emails]);
        set_flash('success', 'Your email address has been taken off that entry. The admins have been told.');
        redirect($back);
}
redirect($back);

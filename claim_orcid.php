<?php // stakeholders/claim_orcid.php — "Claim with my ORCID iD" on an entry that has no email: sign in with ORCID, and the entry is yours
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
csrf_check();
$pid  = (int)($_POST['person_id'] ?? 0);
$back = 'person_detail.php?id=' . $pid;
$st = $pdo->prepare('SELECT person_id, email FROM persons WHERE person_id = ?');
$st->execute([$pid]);
$p = $st->fetch(PDO::FETCH_ASSOC);
if (!$p) redirect('persons.php');
if (person_is_claimed($pdo, $pid)) { set_flash('info', 'This entry has already been claimed.'); redirect($back); }
if (trim((string)$p['email']) !== '') { set_flash('info', 'This entry has an email address on it. Use the claim link sent to that address.'); redirect($back); }

$_SESSION['claim_orcid_person'] = $pid;
$_SESSION['login_next'] = '/stakeholders/' . $back;
redirect('auth_start.php?provider=orcid&keep=shared');

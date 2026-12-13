<?php // stakeholders/start.php — the shortest possible guide for new users
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
$pageTitle   = 'Getting started';
$breadcrumbs = [['label' => 'Getting started']];
require 'includes/header.php';
?>
<div class="page-header"><div><h1>Getting started</h1>
  <div class="subtitle">Five minutes. The full details are in <a href="help.php">How this works</a>.</div></div></div>

<div class="help">
<p>This is a shared map of who's who around the Stroke Improvement Group (SIG): people, organisations and projects, and how they connect.</p>

<h2>1. Look around</h2>
<p>Use the menu at the top: <a href="persons.php">People</a>, <a href="organisations.php">Organisations</a>, <a href="projects.php">Projects</a>, the <a href="map.php">Map</a>. Reading needs nothing more than the site password you were given.</p>

<h2>2. Find yourself</h2>
<p>Go to <a href="persons.php">People</a> and search for your name. You may already be there.</p>

<h2>3. Sign in and claim your entry</h2>
<p>Press <a href="login.php">Sign in</a> at the top right. The easiest way is <strong>Sign in with ORCID</strong> if you have an ORCID iD, otherwise <strong>email me a sign-in link</strong>. No new password to remember.</p>
<p>If your entry has your ORCID iD or email on it, it becomes yours straight away. If not, open your entry and press its <strong>Claim</strong> button. If you're not in the database, you'll be offered <strong>Create my entry</strong>.</p>

<h2>4. Keep your entry up to date</h2>
<p>On your entry, press <strong>Edit</strong>: your town (never your home address), ORCID iD, photo if you want one, and what kind of stakeholder you are. Add yourself to your organisations and projects with the links on your entry.</p>

<h2>5. Get in touch with people</h2>
<p>Most entries have a <strong>Send a message</strong> button. You never see their address, and they see yours only if they reply.</p>

<p>Questions or something wrong? <a href="help.php">How this works</a> has the details, or contact the person who invited you.</p>
<?php if ($me): ?><p class="field-hint">You're signed in as <?= h(user_label($me)) ?>.</p><?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>

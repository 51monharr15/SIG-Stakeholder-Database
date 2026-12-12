<?php // stakeholders/help.php — how the stakeholder database works: access, permissions, structure
require 'config.php';
session_start();
require 'includes/helpers.php';

$me = current_user();
$pageTitle   = 'How this works';
$breadcrumbs = [['label' => 'How this works']];
require 'includes/header.php';
?>
<div class="page-header">
  <div>
    <h1>How this works</h1>
    <div class="subtitle">Who can see and change what, how to sign in, and how the information fits together.</div>
  </div>
</div>

<div class="card help-toc">
  <div class="card-body">
    <strong>On this page</strong>
    <ol>
      <li><a href="#about">What this is</a></li>
      <li><a href="#access">Reading and the site password</a></li>
      <li><a href="#signing-in">Signing in</a></li>
      <li><a href="#invites">Invites and claiming your entry</a></li>
      <li><a href="#permissions">Who can change what</a></li>
      <li><a href="#admins">Admins of organisations and projects</a></li>
      <li><a href="#superadmins">Superadmins</a></li>
      <li><a href="#change-log">Change log</a></li>
      <li><a href="#test-mode">Test mode</a></li>
      <li><a href="#orcid">ORCID</a></li>
      <li><a href="#map">Map, towns and categories</a></li>
      <li><a href="#photos">Photos</a></li>
      <li><a href="#privacy">What we hold, and what we don't</a></li>
      <li><a href="#structure">How the information is structured</a></li>
      <li><a href="#setup">Setting up (for superadmins)</a></li>
    </ol>
  </div>
</div>

<div class="help">

<h2 id="about">1. What this is</h2>
<p>A map of the stroke ecosystem around the Stroke Improvement Group (SIG): the <a href="persons.php">people</a>, <a href="organisations.php">organisations</a>, <a href="projects.php">projects</a>, <a href="frameworks.php">frameworks</a>, <a href="funding_schemes.php">funding schemes</a> and <a href="domains.php">domains</a> involved, and how they connect. The <a href="map.php">map</a> shows where people and organisations are.</p>

<h2 id="access">2. Reading and the site password</h2>
<p>The whole site sits behind one shared password, asked for by your browser. Anyone with that password can <strong>read everything</strong>. Nothing more is needed to look around.</p>

<h2 id="signing-in">3. Signing in</h2>
<p>Signing in is only needed to <strong>change</strong> things. You can sign in with:</p>
<ul>
  <li><strong>An email link.</strong> Type your address on the <a href="login.php">sign-in page</a> and click the link that arrives. It works once and lasts 30 minutes. Nothing to remember.</li>
  <li><strong>ORCID, Google or LinkedIn</strong>, where these buttons appear. You prove who you are on their site; this site never sees your password.</li>
</ul>
<p>You can add more than one way to sign in from <a href="account.php">your account</a>; they all lead to the same account.</p>
<?php if ($me): ?><p class="field-hint">You're signed in as <?= h(user_label($me)) ?>. <a href="account.php">Your account</a>.</p><?php endif; ?>

<h2 id="invites">4. Invites and claiming your entry</h2>
<p>Your sign-in is linked to your own entry (your person record) in one of these ways, checked in this order:</p>
<ol>
  <li><strong>A personal invite link.</strong> Someone who can manage your entry sends you one from your page ("Sign-in" section). The first sign-in through it claims that entry. Links last 30 days and work once.</li>
  <li><strong>Your ORCID iD.</strong> Signing in with ORCID claims the entry that has the same iD.</li>
  <li><strong>Your email address.</strong> If you sign in with an email link, or a Google or LinkedIn account with a confirmed email, and exactly one entry has that address, you claim it.</li>
</ol>
<p>Once an entry is claimed, nobody else can claim it. If none of these match, you can <a href="account.php">create your own entry</a>.</p>

<h2 id="permissions">5. Who can change what</h2>
<div class="table-wrap">
<table class="data-table">
  <thead><tr><th>You are</th><th>You can change</th><th>You can give</th></tr></thead>
  <tbody>
    <tr><td>Anyone with the site password</td><td>Nothing. Read only.</td><td>Nothing</td></tr>
    <tr><td>Signed in</td><td>Your own details: name, contact details, town, photo, ORCID iD, categories, domain tags. You can also create new people, organisations and projects.</td><td>Nothing</td></tr>
    <tr><td>Creator of a person entry</td><td>That person's details, until the person signs in for the first time. After that, the entry is theirs.</td><td>An invite to that person</td></tr>
    <tr><td><a href="#admins">Admin</a> of an organisation or project</td><td>That organisation or project, and its links: who is in it, their role title, years and notes, its funding and domain tags.</td><td>Admin of the same organisation or project; invites to people linked to it</td></tr>
    <tr><td><a href="#superadmins">Superadmin</a></td><td>Everything, including frameworks, funding schemes, the list of domains, and deleting records</td><td>Superadmin, and admin of anything</td></tr>
  </tbody>
</table>
</div>
<p><strong>Example.</strong> Ann is in Project 1 and Project 2. Project 1's admin can change Ann's role on Project 1. They can't change Ann's own details, or her role on Project 2. Ann can change her own details but not her roles; those belong to each project's admins.</p>

<h2 id="admins">6. Admins of organisations and projects</h2>
<ul>
  <li>Each <a href="organisations.php">organisation</a> and <a href="projects.php">project</a> page has an <strong>Admins</strong> section at the bottom.</li>
  <li>Any admin can add or remove admins there. Only people who have signed in at least once can be added; to bring someone in, invite them first from their page.</li>
  <li>Whoever creates an organisation or project becomes its first admin.</li>
  <li><a href="account.php">Your account</a> lists everything you're admin of.</li>
</ul>

<h2 id="superadmins">7. Superadmins</h2>
<p>Superadmins can change everything and make other people superadmin, on the <a href="admins.php">Admins page</a>. There can be any number of them. The last one can't be removed, so the system can never be locked.</p>

<h2 id="change-log">8. Change log</h2>
<p>Every saved change is recorded: who made it, when, on which page, and the record as it was before and after. Granting and removing admin rights is recorded too. Superadmins can see recent changes on the <a href="admins.php">Admins page</a>. The before-and-after copies mean any change can be put back.</p>

<h2 id="test-mode">9. Test mode</h2>
<p>While sign-in is being introduced, the site can run in test mode. Nothing is refused: anyone with the site password can still edit, as before. Pages you wouldn't be allowed to change show a blue banner saying so, and the change log marks those edits as "would be refused". When test mode is switched off, the rules in <a href="#permissions">section 5</a> apply.</p>
<p>Right now, sign-in checks are <strong><?= auth_enforced() ? 'on' : 'in test mode' ?></strong>.</p>

<h2 id="orcid">10. ORCID</h2>
<ul>
  <li>Each person can have an ORCID iD, the researcher identifier. It's checked as you type, including its check digit, and no two people can share one.</li>
  <li>Their page then shows their public ORCID record: name, employment, education and recent works. It's <strong>read live from ORCID each time the page opens</strong>. Nothing from ORCID is stored here.</li>
  <li>This uses ORCID's free public interface without registration. Registering (see <a href="#setup">setting up</a>) adds "Sign in with ORCID", which proves an iD really belongs to the person.</li>
</ul>

<h2 id="map">11. Map, towns and categories</h2>
<ul>
  <li><strong>Town.</strong> People and organisations each have a town. You only type the town; when you save, it's looked up once on OpenStreetMap and its map position stored, so the <a href="map.php">map</a> doesn't look it up every time.</li>
  <li><strong>Where a person appears.</strong> At their own town if they have one; otherwise at the town of their first organisation that has one; otherwise not on the map.</li>
  <li><strong id="map-categories">Categories</strong> (Stroke survivor, Researcher, Clinician, Charity) colour the pins and filter the <a href="persons.php">people list</a> and the map. A person can have several; the first in the list sets the pin colour.</li>
  <li><strong>Organisations</strong> show as dark squares. Their towns were first filled in as suggestions from head-office locations; correct any that are wrong.</li>
  <li><strong>Filters</strong> on the map: project, organisation and category. "Show everything" clears them.</li>
</ul>

<h2 id="photos">12. Photos</h2>
<p>A photo can be added on a person's edit page, <strong>only with that person's agreement</strong>. JPEG, PNG or WebP, under 5 MB. It shows on their page and their map pin. Without a photo, their initials are shown. Photos aren't taken from the web.</p>

<h2 id="privacy">13. What we hold, and what we don't</h2>
<ul>
  <li><strong>Town, never home address,</strong> for the map.</li>
  <li><strong>Photos</strong> only with agreement.</li>
  <li><strong>ORCID records</strong> are read live and not stored.</li>
  <li><strong>Sign-ins:</strong> which providers you use and your email address. Passwords are never seen or stored; email links are stored only as scrambled codes.</li>
  <li><strong>The data itself is never put in GitHub.</strong> Only the code and the table structure are.</li>
</ul>

<h2 id="structure">14. How the information is structured</h2>
<p>Main records, and the link tables that connect them:</p>
<div class="table-wrap">
<table class="data-table">
  <thead><tr><th>Table</th><th>Holds</th><th>Connects to</th></tr></thead>
  <tbody>
    <tr><td><code>persons</code></td><td>People: name, contact details, town and map position, ORCID iD, photo</td><td>organisations and projects through roles; categories; domains</td></tr>
    <tr><td><code>organisations</code></td><td>Organisations: type, country, town and map position</td><td>people through roles; lead of projects; owner of frameworks; funder of schemes</td></tr>
    <tr><td><code>projects</code></td><td>Projects: acronym, type, years</td><td>people through roles; lead organisation; funding</td></tr>
    <tr><td><code>frameworks</code></td><td>Frameworks, optionally owned by an organisation</td><td>organisations; domains</td></tr>
    <tr><td><code>funding_schemes</code></td><td>Funding schemes, each from a funder organisation</td><td>organisations; projects through funding</td></tr>
    <tr><td><code>domains</code></td><td>Areas of interest used as tags</td><td>anything, through domain tags</td></tr>
    <tr><td><code>person_organisation_roles</code></td><td>A person's role at an organisation: title, years, notes</td><td>persons ↔ organisations</td></tr>
    <tr><td><code>person_project_roles</code></td><td>A person's role on a project</td><td>persons ↔ projects</td></tr>
    <tr><td><code>project_funding</code></td><td>Funding a project receives from a scheme</td><td>projects ↔ funding_schemes</td></tr>
    <tr><td><code>entity_domains</code></td><td>Domain tags on people, organisations, projects and frameworks</td><td>domains ↔ anything</td></tr>
    <tr><td><code>person_categories</code>, <code>person_category_links</code></td><td>The category list with pin colours, and which people are in which</td><td>persons ↔ categories</td></tr>
  </tbody>
</table>
</div>
<p>Sign-in and permissions:</p>
<div class="table-wrap">
<table class="data-table">
  <thead><tr><th>Table</th><th>Holds</th></tr></thead>
  <tbody>
    <tr><td><code>users</code></td><td>One per person who signs in, linked to their own entry; superadmin flag</td></tr>
    <tr><td><code>user_logins</code></td><td>Each way a user signs in (ORCID, Google, LinkedIn, email)</td></tr>
    <tr><td><code>user_invites</code></td><td>Personal invite links (stored scrambled)</td></tr>
    <tr><td><code>email_login_tokens</code></td><td>One-use email sign-in links (stored scrambled)</td></tr>
    <tr><td><code>user_org_admins</code>, <code>user_project_admins</code></td><td>Who is admin of which organisation or project. One table per kind, so deleting an organisation or project removes its admin rights with it.</td></tr>
    <tr><td><code>edit_log</code></td><td>The <a href="#change-log">change log</a></td></tr>
  </tbody>
</table>
</div>

<h2 id="setup">15. Setting up (for superadmins)</h2>
<ul>
  <li><strong>Code</strong> is in the GitHub repo <code>51monharr15/SIG-Stakeholder-Database</code>, and live in <code>stroke/stakeholders</code> on the server. Database changes are in <code>db/migrations</code>.</li>
  <li><strong>Settings</strong> are in <code>auth_config.php</code> on the server, never in GitHub: test mode on or off, and the ORCID, Google and LinkedIn credentials. Each sign-in button appears once its credentials are filled in.</li>
  <li><strong>Registering a provider:</strong> ORCID (free public API credentials, from ORCID's developer tools), Google (an OAuth client in Google Cloud) and LinkedIn (an app linked to a LinkedIn Company Page). The address to give each one is <code><?= h(auth_url('auth_callback.php')) ?></code>.</li>
  <li><strong>Email</strong> is sent using the mail settings of the SIG email utility on the same server.</li>
</ul>

</div>
<?php require 'includes/footer.php'; ?>

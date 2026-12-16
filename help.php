<?php // stakeholders/help.php — how the stakeholder database works: access, permissions, structure
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$me = current_user();
$pageTitle   = 'User Guide';
$breadcrumbs = [['label' => 'User Guide']];
require 'includes/header.php';
?>
<div class="page-header">
  <div>
    <h1>User Guide</h1>
    <div class="subtitle">Who can see and change what, how to sign in, and how the information fits together. Administrators: see Appendix A.</div>
  </div>
</div>

<div class="card help-toc">
  <div class="card-body">
    <strong>On this page</strong>
    <ol>
      <li><a href="#about">What this is</a></li>
      <li><a href="#access">Reading and the site password</a></li>
      <li><a href="#signing-in">Signing in</a></li>
      <li><a href="#signing-up">Signing up</a></li>
      <li><a href="#claiming">Claiming your entry</a></li>
      <li><a href="#permissions">Who can change what</a></li>
      <li><a href="#contact-details">Who sees contact details</a></li>
      <li><a href="#messaging">Messaging other users</a></li>
      <li><a href="#orcid">ORCID</a></li>
      <li><a href="#map">Map, towns and categories</a></li>
      <li><a href="#photos">Photos</a></li>
      <li><a href="#cookies">Remembering you're signed in</a></li>
      <li><a href="#privacy">What we hold, and what we don't</a></li>
      <li><a href="#rtbf">Right to be Forgotten</a></li>
      <li><a href="#structure">How the information is structured</a></li>
    </ol>
    <strong>Appendix A. <a href="#appendix-admin">Administrator guide</a></strong>
    <ol style="list-style:none;padding-left:1rem" class="toc-admin">
      <li><a href="#admins">A1. Admins of organisations and projects</a></li>
      <li><a href="#superadmins">A2. System admins</a></li>
      <li><a href="#todo">A3. The to-do list</a></li>
      <li><a href="#merging">A4. Duplicate entries</a></li>
      <li><a href="#change-log">A5. Change log</a></li>
      <li><a href="#rtbf-admin">A6. Right to be Forgotten requests</a></li>
      <li><a href="#setup">A7. Setting up (for system admins)</a></li>
    </ol>
  </div>
</div>

<div class="help">
<p><strong>New here?</strong> <a href="start.php">Getting started</a> is the five-minute version.</p>

<h2 id="about">1. What this is</h2>
<p>The Stroke Stakeholder Ecosystem Database is a joint venture between the Stroke Improvement Group (SIG) and the International Stroke Recovery and Rehabilitation Alliance (ISRRA). It aims to be a comprehensive list of the <a href="organisations.php">organisations</a>, <a href="projects.php">projects</a>, <a href="frameworks.php">frameworks</a> and funders (<a href="funding_schemes.php">funding schemes</a>) in the stroke world, and of the <a href="persons.php">people</a> connected with them, with the <a href="domains.php">topics</a> they cover and how they all connect. The <a href="map.php">map</a> shows where people and organisations are.</p>
<p>The code is free to reuse under the GNU AGPL (Affero General Public Licence), with one extra condition: copies must keep a visible "Based on the SIG Stakeholder Database" link back to <a href="https://github.com/51monharr15/SIG-Stakeholder-Database">the original</a>. The data is not included and is never put in GitHub.</p>

<p id="names"><strong>Names.</strong> Each person's full name is kept exactly as they write it, with a preferred name if they have one, for example Fred. Lists are in alphabetical order by "sort as", which is filled in automatically and can be corrected on the entry: "Frederike van Wijck" sorts as "Wijck, Frederike van", and "Zhang Wei", family name first, stays "Zhang Wei".</p>

<h2 id="access">2. Reading and the site password</h2>
<p>The whole site sits behind one shared password, asked for on a page of ours before anything else. Anyone with that password can <strong>read everything</strong>. Nothing more is needed to look around.</p>
<?= page_text_html('site-password') ?>
<p>The password is there for privacy: the database names stroke survivors and carers, who are private people. Search engines are told not to list any of it.</p>
<?php if (feature_setting('password_skip') !== 'off'): ?><p>People who have claimed their own entry can skip the password: they just sign in.<?= feature_setting('password_skip') === 'everyone' ? '' : ' (Being tried out by system admins first.)' ?></p><?php endif; ?>

<h2 id="signing-in">3. Signing in</h2>
<p>Signing in is only needed to <strong>change</strong> things. You can sign in with:</p>
<ul>
  <li><strong>An email link.</strong> Type your address on the <a href="login.php">sign-in page</a> and click the link that arrives. It works once and lasts 30 minutes. Nothing to remember.</li>
  <li><strong>ORCID or LinkedIn</strong> (and Google, once it's set up). You prove who you are on their site; this site never sees your password.</li>
</ul>
<p>You can add more than one way to sign in from <a href="account.php">your account</a>; they all lead to the same account.</p>
<p>When you sign in, you choose how many minutes without use before you're signed out: 30 unless you change it, 0 for until you sign out, and k for thousands (10k is about a week, 500k about a year). Tick "Shared computer" and it's 5 minutes.</p>
<?php if ($me): ?><p class="field-hint">You're signed in as <?= h(user_label($me)) ?>. <a href="account.php">Your account</a>.</p><?php endif; ?>

<h2 id="signing-up">4. Signing up</h2>
<p>The first time you sign in, you agree that the Stroke Improvement Group may contact you to keep this database aligned to its purpose: about your entry, how the database is run, and news connected to that purpose, which is stroke research and peer support. If you don't agree, you're not signed up and you're signed out. That's all: if someone has added you to the database, your entry stays as it is.</p>
<p>Once signed up, you choose whether other users can <a href="#messaging">message</a> you.</p>

<h2 id="claiming">5. <span id="invites"></span>Claiming your entry</h2>
<p>If you're already in the database, your entry becomes yours to look after in one of these ways:</p>
<ul>
  <li><strong>Signing in with ORCID</strong> claims the entry that has your ORCID iD.</li>
  <li><strong>Signing in with your email</strong> claims the entry that has that address, either as its main email or on one of its roles. If your address is on several entries, you pick which one is you.</li>
  <li><strong>The Claim button</strong> on an entry's Sign-in line. If the entry has an email, the button sends a claim link to it (shown as something like <code>s•••••@uni.edu</code>). If there's no email, it asks where to send the link: type an address you can open. Open the link and sign in any way you like. An entry claimed this way is on probation for 72 hours, during which you cannot add other people, organisations or projects. Beside it, <strong>Claim with my ORCID iD</strong> signs you in with ORCID and confirms the claim at once, with no wait, and your ORCID iD is saved on the entry. The same button works when someone else presses it for you; the link still goes to the entry's email.</li>
  <li><strong>"My email has changed"</strong>, beside the Claim button, if the address on your entry is out of date. You give your current address, an admin checks it, and the claim link goes there. The check stops anyone taking over someone else's entry. If the admin turns the request down, you're told by email at the address you gave.</li>
</ul>
<p>Once you have your entry, any other entry with your email on it offers <strong>Merge into my entry</strong> (everything on it moves into yours, and it's removed) or <strong>This isn't me</strong> (your address is taken off it, and the entry stays; if nothing else is on it, the admins can delete it). Either way the admins are told on the <a href="#todo">to-do list</a>.</p>
<p>If an entry is you but someone else has claimed it, press <strong>That's me, I didn't claim this</strong> on it. The admins look into it.</p>
<p>If you sign in and no entry matches, you're offered a search to find yourself, or <strong>Create my entry</strong>, filled in with your name and ORCID iD if you signed in with ORCID.</p>
<p>Once an entry is claimed, nobody else can claim it. System admins see every claim, and how it was made, on the <a href="admins.php">Admins page</a>.</p>

<h2 id="permissions">6. Who can change what</h2>
<div class="table-wrap">
<table class="data-table">
  <thead><tr><th>You are</th><th>You can change</th><th>You can give</th></tr></thead>
  <tbody>
    <tr><td>Anyone with the site password</td><td>Nothing. Read only.</td><td>Nothing</td></tr>
    <tr><td>Signed in</td><td>Your own details: name, contact details, town, photo, ORCID iD, categories, domain tags. Your own roles: you can add yourself to a project or organisation, change your role, or remove yourself. You can also add other people, organisations and projects once your login is 72 hours old (adding yourself is always allowed), and <a href="#messaging">message</a> other users.</td><td>Nothing</td></tr>
    <tr><td>Creator of a person entry</td><td>That person's details, until the person claims the entry. After that, the entry is theirs.</td><td>A claim link to that person</td></tr>
    <tr><td>Creator of an organisation or project</td><td>That organisation or project, until it has an admin. After that it belongs to its admins.</td><td>Proposals of who should be its admin</td></tr>
    <tr><td><a href="#admins">Admin</a> of an organisation or project</td><td>That organisation or project, and its links: who is in it, their role title, years and notes, its funding and domain tags.</td><td>Admin of the same organisation or project</td></tr>
    <tr><td><a href="#superadmins">System admin</a></td><td>Everything, including frameworks, funding schemes, the list of domains and categories, and deleting records</td><td>System admin, and admin of anything</td></tr>
  </tbody>
</table>
</div>
<p><strong>Example.</strong> Ann is in Project 1 and Project 2. Project 1's admin can change Ann's role on Project 1, but not Ann's own details or her role on Project 2. Ann can change her own details and her own roles. If she adds herself to Project 3, the connection shows straight away, and Project 3's admins get a to-do item to check it.</p>

<p id="adding"><strong>Adding a person, organisation or project.</strong> Every Add button starts the same way: you type the name, and entries already in the database that could be the same are listed. You open one of them if it is the one you mean. Only if it is not there do you carry on to the form. You must be signed in, with a login at least 72 hours old and not on probation. The person who adds an organisation or project is not made its admin. You can propose people as admin, yourself included. Each person you propose is asked to accept once they have claimed their own entry, on their <a href="account.php">account page</a>, and becomes admin only by accepting. Until an admin is in place, the person who added the record can edit and delete it. After that, only its admins and system admins can.</p>

<h2 id="contact-details">7. Who sees contact details</h2>
<p>A person's email, phone and address are shown only to: the person themselves, the record's creator until the person claims it, admins of any organisation or project they're linked to, and system admins. Everyone else sees that contact details are recorded, but not what they are.</p>
<p>A role can carry its own email, for example a work address for one organisation. That email is shown only to the person and that organisation's or project's admins.</p>

<h2 id="messaging">8. Messaging other users</h2>
<p><strong>Messaging only works for people we have an email address for.</strong> Many entries don't have one yet, so they can't be messaged. They become reachable when an email is added to their entry or one of their roles, or when they claim their entry.</p>
<ul>
  <li><strong>Who can send:</strong> anyone signed in. Use "Send a message" on a person's page.</li>
  <li><strong>Where it goes:</strong> you choose the person's main address or the address on a role you share, by label (for example "Via Project X"). You never see the address.</li>
  <li><strong>Replies</strong> go straight to you: the message is sent with your email as its reply address. The recipient doesn't reveal their address unless they reply.</li>
  <li><strong>Admins</strong> of an organisation or project can message everyone linked to it, from its page. Each person gets their own copy.</li>
  <li><strong>Limits:</strong> <?= (int)auth_config()['messages']['per_user_per_day'] ?> messages a day per person, <?= (int)auth_config()['messages']['admin_group_per_day'] ?> group messages a day per admin, and one message a day to the same person.</li>
  <li><strong>Opting out:</strong> anyone can turn messages from other users off on <a href="account.php#messages">their account</a>, or with the link at the foot of every message, which works without signing in.</li>
  <li><strong>Privacy:</strong> a message sent through the system goes as an email straight to the other person. No copy is kept and nobody else sees its text. Only the fact that a message was sent (from, to and the time) is logged, and system admins can see that log.</li>
</ul>

<h2 id="orcid">9. ORCID</h2>
<ul>
  <li>ORCID (Open Researcher and Contributor ID) is the researchers' identifier. Each person can have an ORCID iD. It's checked as you type, including its check digit, and no two people can share one.</li>
  <li>Their page then shows their public ORCID record: name, employment, education and recent works. It's <strong>read live from ORCID each time the page opens</strong>. Nothing from ORCID is stored here.</li>
  <li><strong>Sign in with ORCID</strong> proves an iD really belongs to the person, and claims the entry that has it.</li>
</ul>

<h2 id="map">10. Map, towns and categories</h2>
<p><strong>Town.</strong> People and organisations each have a town. When you save, it's looked up once on OpenStreetMap and its map position stored, so the <a href="map.php">map</a> doesn't look it up every time. If several places share the name, for example Dalkeith in Scotland and in Western Australia, you're asked which one.</p>
<p><strong>Where a person appears.</strong> At their own town if they have one; otherwise at the town of their first organisation that has one; otherwise at the town of the lead organisation of their first project that has one; otherwise not on the map.</p>
<p id="map-categories"><strong>Categories</strong> (for example Stroke survivor, Researcher, Clinician) colour the pins and filter the <a href="persons.php">people list</a> and the map. A person can have several; the first in the list sets the pin colour. <strong>Stroke survivor</strong> is only ever set by the person themselves: nobody else can tick it, and ticking it is their agreement to us holding it. System admins add, rename, recolour and reorder categories on the <a href="categories.php">Categories page</a>.</p>
<p><strong>Organisations</strong> show as dark squares.</p>
<p><strong>Filters</strong> on the map: tick any projects, organisations and categories. Ticks within one filter mean "any of these"; ticks across filters must all match. "Show everything" clears them.</p>

<h2 id="photos">11. Photos</h2>
<p>A photo can be added on a person's edit page, <strong>only with that person's agreement</strong>. JPEG, PNG or WebP, under 5 MB. It shows on their page and their map pin. Without a photo, their initials are shown. Photos aren't taken from the web.</p>

<h2 id="cookies">12. Remembering you're signed in</h2>
<p>We only remember that you're signed in for as long as you told us we could, and that is stored in a first party session cookie only. This cookie can only be read by this site and cannot be read by any other site. It is the only cookie we use. We do not use any cookies for tracking, advertising or any other purpose, and the cookie is deleted as soon as you sign out.</p>
<p>If your browser refuses it, you can still read everything, but you can't sign in. The sign-in page tells you if that's happening.</p>

<p id="removal"><strong>Being removed.</strong> Every entry has a "Right to be Forgotten for (the person's name)" link, and anyone can ask from the <a href="forget.php">removal page</a>. We email a confirmation link to the address you give; once you click it, if that address is on your entry, your entry is forgotten straight away. Otherwise an administrator checks first. A forgotten entry reads "Role holder has exercised their right to be forgotten": name, contact details, ORCID iD, town, photo and notes are removed, any sign-in is deleted, and earlier copies in our records are cleared. A post, such as a head of department, belongs to its organisation, so it stays listed without your name. We keep only a scrambled form of your email address (and ORCID iD), so you aren't added again.</p>

<h2 id="privacy">13. What we hold, and what we don't</h2>
<p>This register lists people professionally or otherwise involved in stroke. Some entries were started from publicly available sources, for example university staff pages and published papers. Being listed has no effect on you beyond appearing in this who's who. If you'd rather not be listed, <a href="forget.php">ask to be removed</a>, though you may then miss opportunities that come from being in it. The register is run by Simon Harris as the Stroke Improvement Group.</p>
<ul>
  <li><strong>For the map, a town,</strong> never a home address.</li>
  <li><strong>Contact details:</strong> email, phone and postal address where they've been given, shown only to the people listed in <a href="#contact-details">who sees contact details</a>.</li>
  <li><strong>Photos</strong> only with agreement.</li>
  <li><strong>ORCID records</strong> are read live and not stored.</li>
  <li><strong>Messages:</strong> who messaged whom and when, never the text.</li>
  <li><strong>Sign-ins:</strong> which services you use, your email address, and when you agreed to be emailed. Passwords are never seen or stored; email links are stored only as scrambled codes.</li>
  <li><strong>The data itself is never put in GitHub.</strong> Only the code and the table structure are.</li>
</ul>

<h3 id="dpia">Our data protection assessment</h3>
<p><strong>Our approach.</strong> We are not trying to stretch any definition to our advantage. This register is for public good, and data protection rules exist to stop untrustworthy operators, so we aim to be an example of good practice.</p>
<p><strong>What it covers.</strong> The register lists people, organisations, projects and funding in the stroke world, to help research and peer support. Most people's entries started from public information found online, such as institution staff pages and published papers. Each person's page says how their entry started.</p>
<p><strong>What we hold.</strong> Name, title, roles, country and town. Email, phone and address only where found or given, and shown only to the people listed in <a href="#contact-details">who sees contact details</a>. ORCID iD, and a photo only with agreement. Nothing about health, ethnicity, politics or religion.</p>
<p><strong>Lawful basis.</strong> Legitimate interests: we repeat what institutions and publications have already made public, and being listed has no other effect on the person.</p>
<p><strong>Telling people.</strong> The details did not come from the people themselves, so we say where they came from: on each person's page and here. Where we hold an email address, we are adding a message at onboarding that tells the person they are listed, where the details came from, and how to correct or remove the entry.</p>
<p><strong>Free text.</strong> The notes fields are free text and may mention people in ways we have not spotted. We are good people doing good work and do not check every word every day. If something is wrong, or you would rather it was not there, tell us and we will fix it.</p>
<p><strong>Your control.</strong> You can correct your entry at any time, turn messages off, or ask to be forgotten. Being forgotten is automatic once you confirm through a link emailed to the address on your entry.</p>
<p><strong>Keeping.</strong> Entries stay until the person asks to be removed. Nightly backups are kept for 12 months and then deleted, so removed details age out of them. Backups are used only if the register has to be restored, and are not looked at for any other purpose. This assessment is reviewed when the register starts holding a new kind of information.</p>

<h2 id="rtbf">14. Right to be Forgotten</h2>
<ul>
  <li><strong>Who:</strong> anyone, for any entry that is about them. Use "Right to be Forgotten for (name)" at the foot of the entry.</li>
  <li><strong>If you have claimed the entry:</strong> sign in and press "I exercise my right to be forgotten". It is done at once.</li>
  <li><strong>If nobody has claimed the entry:</strong> nominate an email address and we send instructions to it. If that address is held on the entry, or belongs to the website of an organisation the entry is linked to, confirming the link does it at once. Otherwise an administrator checks first, and may ask a question only that person could answer.</li>
  <li><strong>What it does:</strong> the name and personal details are deleted and the entry reads "Role holder has exercised their right to be forgotten". A post, such as a head of department, belongs to its organisation, so it stays listed without a name. A scrambled form of the email address and ORCID iD is kept so the person is not added again. Being forgotten can only be reversed with the assistance of a system admin.</li>
</ul>
<h2 id="structure">15. How the information is structured</h2>
<p>Main records, and the link tables that connect them:</p>
<div class="table-wrap">
<table class="data-table">
  <thead><tr><th>Table</th><th>Holds</th><th>Connects to</th></tr></thead>
  <tbody>
    <tr><td><code>persons</code></td><td>People: name as written, preferred name, "sort as", contact details, town and map position, ORCID iD, photo</td><td>organisations and projects through roles; categories; domains</td></tr>
    <tr><td><code>organisations</code></td><td>Organisations: type, country, town and map position</td><td>people through roles; lead of projects; owner of frameworks; funder of schemes</td></tr>
    <tr><td><code>projects</code></td><td>Projects: acronym, type, years</td><td>people through roles; lead organisation; funding</td></tr>
    <tr><td><code>frameworks</code></td><td>Frameworks, optionally owned by an organisation, with a web address</td><td>organisations; domains</td></tr>
    <tr><td><code>funding_schemes</code></td><td>Funding schemes, each from a funder organisation</td><td>organisations; projects through funding</td></tr>
    <tr><td><code>domains</code></td><td>Areas of interest used as tags</td><td>anything, through domain tags</td></tr>
    <tr><td><code>person_organisation_roles</code></td><td>A person's role at an organisation: title, years, notes, and an optional email for that role</td><td>persons ↔ organisations</td></tr>
    <tr><td><code>person_project_roles</code></td><td>A person's role on a project, with an optional email for that role</td><td>persons ↔ projects</td></tr>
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
    <tr><td><code>users</code></td><td>One per person who signs in, linked to their own entry; system admin flag</td></tr>
    <tr><td><code>user_logins</code></td><td>Each way a user signs in (ORCID, Google, LinkedIn, email)</td></tr>
    <tr><td><code>user_invites</code></td><td>Claim links sent by the Claim button (stored scrambled), with the address each went to</td></tr>
    <tr><td><code>person_claims</code></td><td>Who claimed which entry, when and how</td></tr>
    <tr><td><code>message_log</code></td><td>Who messaged whom and when (never the text)</td></tr>
    <tr><td><code>email_login_tokens</code></td><td>One-use email sign-in links (stored scrambled)</td></tr>
    <tr><td><code>user_org_admins</code>, <code>user_project_admins</code></td><td>Who is admin of which organisation or project. One table per kind, so deleting an organisation or project removes its admin rights with it.</td></tr>
    <tr><td><code>edit_log</code></td><td>The <a href="#change-log">change log</a></td></tr>
    <tr><td><code>admin_todos</code></td><td>The <a href="#todo">to-do list</a>: each item says whether it's for an organisation's admins, a project's admins, or system admins</td></tr>
    <tr><td><code>app_settings</code></td><td>The <a href="#release-switches">release switches</a></td></tr>
  </tbody>
</table>
</div>


<h1 id="appendix-admin" style="margin-top:2rem">Appendix A. Administrator guide</h1>
<p>For admins of organisations and projects, and for system admins.</p>
<h2 id="admins">A1. Admins of organisations and projects</h2>
<ul>
  <li>Each <a href="organisations.php">organisation</a> and <a href="projects.php">project</a> page has an <strong>Admins</strong> line.</li>
  <li>Any admin, or a system admin, can add or remove admins there. Only people who have signed in at least once can be added directly.</li>
  <li>Whoever adds an organisation or project is recorded as its creator and is not made admin. Records with no creator show "system".</li>
  <li>The creator, or an admin, can <strong>propose</strong> anyone in the database as admin, with no email or claimed entry needed. Each proposal shows on the Admins line as "Proposed, waiting for them to accept". It is not on the to-do list, because an admin has nothing to do. The proposed person accepts or declines it on their account page after claiming their own entry, and becomes admin by accepting. Whoever made the proposal, or a system admin, can withdraw it with the × beside the name. Proposing yourself counts as accepting. Until any admin is in place, the creator can edit and delete the record.</li>
  <li>A system admin can also assign an admin directly. Both routes end with the record having an assigned admin.</li>
  <li>One person can be admin of any number of organisations and projects. <a href="account.php">Your account</a> lists them.</li>
</ul>

<h2 id="superadmins">A2. System admins</h2>
<p>System admins can change everything and make other people system admin, on the <a href="admins.php">Admins page</a>. There can be any number of them. The last one can't be removed, so the system can never be locked.</p>
<?php if (feature_list()): ?><p id="release-switches"><strong>Release switches.</strong> New features start as experimental. On the Admins page, each is "enabled for" None, System admins, Admins (admins of any organisation or project), Testers (admins, plus people a system admin ticks as testers) or All, so it can be tried on the real system before everyone gets it. Once a feature is declared live, it becomes an ordinary part of the database and leaves the list.</p><?php endif; ?>

<h2 id="todo">A3. The to-do list</h2>
<p>Things that need an admin to look at them go on one list: claims with a changed email, "That's me, I didn't claim this", entries merged or marked "This isn't me", and people who added themselves to a project or organisation. When new items are waiting, a <strong>To-do</strong> count shows beside your name.</p>
<p>Any item can be marked <strong>I'm looking into it</strong>: it stays on the list as In progress, showing who took it and when, and anyone who can see it can add to its note, take it over, or close it. Each item has links to message the people involved. Closed items move to <strong>Done recently</strong>, ten at a time, with their notes.</p>
<p>Items about a project or organisation go to its admins. Everything else goes to system admins, who see the whole list. Nobody is emailed about them.</p>

<h2 id="merging">A4. Duplicate entries</h2>
<p>Some people are in the database twice. If your email is on both, claim one and press <strong>Merge into my entry</strong> on the other. Otherwise a system admin uses <a href="duplicates.php">Possible duplicates</a>, which lists each person who has more than one entry. One button clears everything that needs no decision: it merges the extra entries into the one kept, one at a time, so an entry that becomes redundant once another is merged is simply deleted. Anything that clashes is left for you, with a button to decide it. Either way, it works field by field. Where both entries say the same, one copy is kept. Where one has something and the other is blank, it is copied across, unless the blank entry belongs to someone who has signed in, who may have cleared it on purpose, in which case you are asked. Where they say different things, such as two job titles or one role marked current and the other past, you choose: the first, the second, or in most fields something you type. Notes are joined. Roles, categories, topic tags, sources and any sign-in move to the kept entry. If every field matches, the second entry is simply deleted. Entries with different ORCID iDs are different people and are never offered for merging. Organisations are merged the same way: the people linked to them, the projects they lead, the frameworks they own and the schemes they fund move to the entry kept. The change log keeps a copy of both as they were.</p>

<h2 id="change-log">A5. Change log</h2>
<p>Every saved change is recorded: who made it, when, on which page, and the record as it was before and after. Granting and removing admin rights is recorded too. System admins can see recent changes on the <a href="admins.php">Admins page</a>. The before-and-after copies mean any change can be put back.</p>

<h2 id="rtbf-admin">A6. Right to be Forgotten requests</h2>
<p>A request from a signed in owner of an entry, or from an address held on the entry, is carried out without any action by an administrator. A request that nominates some other address is checked by the app first:</p>
<ol>
  <li><strong>Test 1, organisation website:</strong> the nominated address is on the website domain of an organisation the entry is linked to (for example a university address for a university post). Free mail addresses such as Gmail never pass this test. If it passes, the entry is forgotten at once.</li>
  <li><strong>Test 2, ORCID iD:</strong> a person who signs in with the ORCID iD held on the entry claims the entry, so their request is then immediate.</li>
  <li><strong>Neither passes:</strong> the request appears on the <a href="todo.php">to-do list</a> with "Forget this entry" and "Turn down". Before pressing "Forget this entry", email the nominated address and ask a question only the person could answer, such as their organisation and role. Forget the entry only if the answer matches.</li>
</ol>
<p>Nothing is removed for someone with no connection to the entry. At most they create a to-do item. Every data load also checks the scrambled list of forgotten people before adding anyone.</p>
<h2 id="setup">A7. Setting up (for system admins)</h2>
<ul>
  <li><strong>Code</strong> is in the GitHub repo <code>51monharr15/SIG-Stakeholder-Database</code>, and live in <code>stroke/stakeholders</code> on the server. Database changes are in <code>db/migrations</code>.</li>
  <li><strong>Settings</strong> are in <code>auth_config.php</code> on the server, never in GitHub: the ORCID, Google and LinkedIn credentials, and the message limits (<code>messages</code>: <code>per_user_per_day</code> and <code>admin_group_per_day</code>). Each sign-in button appears once its credentials are filled in.</li>
  <?php if (feature_list()): ?><li><strong>Release switches</strong> are on the <a href="admins.php#switches">Admins page</a>.</li><?php endif; ?>
  <li><strong>Sign-in services:</strong> ORCID (public API credentials from ORCID's developer tools) and LinkedIn (an app linked to the Stroke Improvement Group's LinkedIn Company Page) are set up. Google needs an OAuth client in Google Cloud. The address to give each one is <code><?= h(auth_url('auth_callback.php')) ?></code>.</li>
  <li><strong>Email</strong> is sent using the mail settings of the SIG email utility on the same server.</li>
</ul>

</div>
<?php require 'includes/footer.php'; ?>

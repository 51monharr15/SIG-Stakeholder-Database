<?php // stakeholders/includes/header.php
if (!isset($pageTitle)) $pageTitle = 'Stakeholder System';
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">
  
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle) ?> — Stroke Stakeholder Ecosystem</title>
  <?php $appBuild = trim((string)@file_get_contents(dirname(__DIR__) . '/VERSION')) ?: 'dev'; ?>
  <link rel="stylesheet"  href="/stakeholders/css/style.css?v=<?= htmlspecialchars($appBuild) ?>">
  <link rel="icon" type="image/png" href="/stakeholders/favicon.php?s=32&amp;v=<?= htmlspecialchars($appBuild) ?>">
  <link rel="apple-touch-icon" href="/stakeholders/favicon.php?s=180&amp;v=<?= htmlspecialchars($appBuild) ?>">
</head>
<body>
<nav class="site-nav">
  <a href="/stakeholders/index.php" class="nav-brand">&#9673; Stroke Stakeholder Ecosystem</a>
  <a href="/stakeholders/index.php">Home</a>
  <span class="nav-sep">|</span>
  <a href="/stakeholders/persons.php">People</a>
  <a href="/stakeholders/organisations.php">Organisations</a>
  <a href="/stakeholders/projects.php">Projects</a>
  <a href="/stakeholders/roles.php">Roles</a>
  <a href="/stakeholders/frameworks.php">Frameworks</a>
  <a href="/stakeholders/domains.php">Domains</a>
  <a href="/stakeholders/funding_schemes.php">Funding</a>
  <a href="/stakeholders/map.php" title="People and organisations on a map">Map</a>
  <a href="/stakeholders/help.php" title="How this database works">User Guide</a>
  <a href="https://stroke.logicalmodel.net/flarum" target="_blank" title="The stroke community forum, in a new tab">Community</a>
  <span class="nav-user">
    <?php $navUser = function_exists('current_user') ? current_user() : null; ?>
    <?php if ($navUser): ?>
      <a href="/stakeholders/account.php"><?= htmlspecialchars(user_label($navUser)) ?></a>
      <?php $navTodo = (function_exists('todo_open_count') && isset($pdo)) ? todo_open_count($pdo) : 0; ?>
      <?php if ($navTodo > 0): ?><a href="/stakeholders/todo.php" class="nav-badge-link" title="Items waiting for an admin">To-do <span class="nav-badge"><?= $navTodo ?></span></a><?php endif; ?>
      <?php if (is_superadmin($navUser)): ?><a href="/stakeholders/admins.php" title="Tools for system admins">Admins</a><?php endif; ?>
      <a href="/stakeholders/logout.php">Sign out</a>
    <?php else: ?>
      <a href="/stakeholders/login.php">Sign in</a>
    <?php endif; ?>
  </span>
  <?php if (!empty($breadcrumbs)): ?>
  <div class="breadcrumb-in-nav">
    <a href="/stakeholders/index.php">Home</a>
    <?php foreach ($breadcrumbs as $crumb): ?>
      <span class="sep">›</span>
      <?php if (!empty($crumb['url'])): ?>
        <a href="<?= htmlspecialchars($crumb['url']) ?>"><?= htmlspecialchars($crumb['label']) ?></a>
      <?php else: ?>
        <span><?= htmlspecialchars($crumb['label']) ?></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</nav>
<div class="container">



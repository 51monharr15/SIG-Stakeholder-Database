<?php // stakeholders/includes/header.php
if (!isset($pageTitle)) $pageTitle = 'Stakeholder System';
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">
  
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle) ?> — Stroke Ecosystem</title>
  <link rel="stylesheet"  href="/stakeholders/css/style.css">
</head>
<body>
<nav class="site-nav">
  <a href="/stakeholders/index.php" class="nav-brand">&#9673; Stroke Ecosystem</a>
  <a href="/stakeholders/index.php">Home</a>
  <span class="nav-sep">|</span>
  <a href="/stakeholders/persons.php">People</a>
  <a href="/stakeholders/organisations.php">Organisations</a>
  <a href="/stakeholders/projects.php">Projects</a>
  <a href="/stakeholders/frameworks.php">Frameworks</a>
  <a href="/stakeholders/domains.php">Domains</a>
  <a href="/stakeholders/funding_schemes.php">Funding</a>
  <a href="/stakeholders/map.php">Map</a>
  <a href="https://stroke.logicalmodel.net/flarum" target="_blank">&#8599; Community</a>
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



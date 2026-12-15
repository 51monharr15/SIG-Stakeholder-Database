<?php
// stakeholders/organisation_delete.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('organisations.php');
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$org = $id ? get_organisation_by_id($pdo, $id) : null;
if ($org === null) {
    redirect('organisations.php');
}

// Close any open proposals of admins for it (kept in the to-do history as withdrawn)
admin_proposals_withdraw($pdo, 'organisation', $id);

// Remove entity_domains for this organisation (polymorphic table has no FK cascade)
$stmt = $pdo->prepare('DELETE FROM entity_domains WHERE entity_type = ? AND entity_id = ?');
$stmt->execute(['organisation', $id]);

$stmt = $pdo->prepare('DELETE FROM organisations WHERE organisation_id = ?');
$stmt->execute([$id]);

set_flash('success', 'Organisation "' . $org['name'] . '" deleted.');
redirect('organisations.php');

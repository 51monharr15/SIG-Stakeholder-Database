<?php
// stakeholders/project_delete.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('projects.php');
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$project = $id ? get_project_by_id($pdo, $id) : null;
if ($project === null) {
    redirect('projects.php');
}

// Close any open proposals of admins for it (kept in the to-do history as withdrawn)
admin_proposals_withdraw($pdo, 'project', $id);

// Remove entity_domains for this project (polymorphic table has no FK cascade)
$stmt = $pdo->prepare('DELETE FROM entity_domains WHERE entity_type = ? AND entity_id = ?');
$stmt->execute(['project', $id]);

$stmt = $pdo->prepare('DELETE FROM projects WHERE project_id = ?');
$stmt->execute([$id]);

set_flash('success', 'Project "' . $project['name'] . '" deleted.');
redirect('projects.php');

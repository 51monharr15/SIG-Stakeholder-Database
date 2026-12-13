<?php
// stakeholders/person_project_role_delete.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('persons.php');
}

$id        = isset($_POST['id'])        ? (int)$_POST['id']        : 0;
$personid  = isset($_POST['personid'])  ? (int)$_POST['personid']  : 0;
$projectid = isset($_POST['projectid']) ? (int)$_POST['projectid'] : 0;

if (!$id) {
    redirect($personid ? "person_detail.php?id=$personid" : 'persons.php');
}

$stmt = $pdo->prepare('SELECT * FROM person_project_roles WHERE person_project_role_id = ?');
$stmt->execute([$id]);
$role = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$role) {
    redirect($personid ? "person_detail.php?id=$personid" : ($projectid ? "project_detail.php?id=$projectid" : 'persons.php'));
}

$stmt = $pdo->prepare('DELETE FROM person_project_roles WHERE person_project_role_id = ?');
$stmt->execute([$id]);

set_flash('success', 'Role removed.');

$pid  = $personid  ?: (int)($role['person_id'] ?? 0);
$pjid = $projectid ?: (int)($role['project_id'] ?? 0);

if ($pid) {
    redirect('person_detail.php?id=' . $pid);
}
if ($pjid) {
    redirect('project_detail.php?id=' . $pjid);
}
redirect('persons.php');

<?php
// stakeholders/project_funding_delete.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('funding_schemes.php');
}

$id        = isset($_POST['id'])        ? (int)$_POST['id']        : 0;
$projectid = isset($_POST['projectid']) ? (int)$_POST['projectid'] : 0;
$schemeid  = isset($_POST['schemeid'])  ? (int)$_POST['schemeid']  : 0;

if (!$id) {
    if ($schemeid) {
        redirect('funding_scheme_detail.php?id=' . $schemeid);
    }
    if ($projectid) {
        redirect('project_detail.php?id=' . $projectid);
    }
    redirect('funding_schemes.php');
}

$stmt = $pdo->prepare('SELECT * FROM project_funding WHERE project_funding_id = ?');
$stmt->execute([$id]);
$record = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$record) {
    if ($schemeid) {
        redirect('funding_scheme_detail.php?id=' . $schemeid);
    }
    if ($projectid) {
        redirect('project_detail.php?id=' . $projectid);
    }
    redirect('funding_schemes.php');
}

$stmt = $pdo->prepare('DELETE FROM project_funding WHERE project_funding_id = ?');
$stmt->execute([$id]);

set_flash('success', 'Funding record removed.');

if ($schemeid) {
    redirect('funding_scheme_detail.php?id=' . $schemeid);
}
if ($projectid) {
    redirect('project_detail.php?id=' . $projectid);
}
$pid = (int)($record['project_id'] ?? 0);
$sid = (int)($record['funding_scheme_id'] ?? 0);
if ($pid) {
    redirect('project_detail.php?id=' . $pid);
}
if ($sid) {
    redirect('funding_scheme_detail.php?id=' . $sid);
}
redirect('funding_schemes.php');

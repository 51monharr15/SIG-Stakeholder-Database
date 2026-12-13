<?php // stakeholders/person_org_role_delete.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('persons.php');
}

$id       = isset($_POST['id'])       ? (int)$_POST['id']       : 0;
$personid = isset($_POST['personid']) ? (int)$_POST['personid'] : 0;
$orgid    = isset($_POST['orgid'])    ? (int)$_POST['orgid']    : 0;

if (!$id) {
    redirect($personid ? "person_detail.php?id=$personid" : 'persons.php');
}

$stmt = $pdo->prepare('SELECT * FROM person_organisation_roles WHERE person_org_role_id = ?');
$stmt->execute([$id]);
$role = $stmt->fetch();

if (!$role) {
    redirect($orgid ? "organisation_detail.php?id=$orgid" : ($personid ? "person_detail.php?id=$personid" : 'persons.php'));
}

$stmt = $pdo->prepare('DELETE FROM person_organisation_roles WHERE person_org_role_id = ?');
$stmt->execute([$id]);
set_flash('success', 'Role removed.');

// Return to the page we came from: org context → org detail, person context → person detail
if ($orgid) {
    redirect("organisation_detail.php?id=$orgid");
}
if ($personid) {
    redirect("person_detail.php?id=$personid");
}
$oid = $role['organisation_id'];
$pid = $role['person_id'];
redirect($pid ? "person_detail.php?id=$pid" : "organisation_detail.php?id=$oid");

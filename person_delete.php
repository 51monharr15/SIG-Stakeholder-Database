<?php
// stakeholders/person_delete.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('persons.php');
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$person = $id ? get_person_by_id($pdo, $id) : null;
if ($person === null) {
    redirect('persons.php');
}

// Remove entity_domains for this person (polymorphic table has no FK cascade from persons)
$stmt = $pdo->prepare('DELETE FROM entity_domains WHERE entity_type = ? AND entity_id = ?');
$stmt->execute(['person', $id]);

$stmt = $pdo->prepare('DELETE FROM persons WHERE person_id = ?');
$stmt->execute([$id]);

set_flash('success', 'Person "' . $person['full_name'] . '" deleted.');
redirect('persons.php');

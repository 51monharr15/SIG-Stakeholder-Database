<?php // stakeholders/debug.php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require '../config.php';
require '../includes/helpers.php';

echo '<h3>Tables</h3>';
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $t) echo "$t<br>";

echo '<h3>index.php queries</h3>';
try {
    $n = $pdo->query("SELECT COUNT(*) FROM persons")->fetchColumn();
    echo "persons: $n ✓<br>";
} catch(Exception $e) { echo "persons: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT person_id, full_name, country FROM persons ORDER BY person_id DESC LIMIT 3")->fetchAll();
    echo "persons cols: ✓ — " . $rows[0]['full_name'] . "<br>";
} catch(Exception $e) { echo "persons cols: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT organisation_id, name, org_type, country FROM organisations ORDER BY organisation_id DESC LIMIT 3")->fetchAll();
    echo "organisations cols: ✓ — " . $rows[0]['name'] . "<br>";
} catch(Exception $e) { echo "organisations cols: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT d.domain_id, d.name, COUNT(*) AS cnt FROM entity_domains ed JOIN domains d ON ed.domain_id = d.domain_id GROUP BY d.domain_id ORDER BY cnt DESC LIMIT 3")->fetchAll();
    echo "entity_domains join: ✓ — " . $rows[0]['name'] . "<br>";
} catch(Exception $e) { echo "entity_domains join: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT project_id, name, project_type, lead_org_id, start_year, end_year FROM projects LIMIT 3")->fetchAll();
    echo "projects cols: ✓ — " . $rows[0]['name'] . "<br>";
} catch(Exception $e) { echo "projects cols: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT framework_id, name, owner_org_id FROM frameworks LIMIT 3")->fetchAll();
    echo "frameworks cols: ✓ — " . $rows[0]['name'] . "<br>";
} catch(Exception $e) { echo "frameworks cols: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT funding_scheme_id, name, funder_org_id FROM funding_schemes LIMIT 3")->fetchAll();
    echo "funding_schemes cols: ✓ — " . $rows[0]['name'] . "<br>";
} catch(Exception $e) { echo "funding_schemes cols: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT person_org_role_id, person_id, organisation_id, role_title FROM person_organisation_roles LIMIT 3")->fetchAll();
    echo "person_organisation_roles cols: ✓<br>";
} catch(Exception $e) { echo "person_organisation_roles cols: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT person_project_role_id, person_id, project_id, role_title FROM person_project_roles LIMIT 3")->fetchAll();
    echo "person_project_roles cols: ✓<br>";
} catch(Exception $e) { echo "person_project_roles cols: " . $e->getMessage() . "<br>"; }

try {
    $rows = $pdo->query("SELECT project_funding_id, project_id, funding_scheme_id, amount_currency, amount_value FROM project_funding LIMIT 3")->fetchAll();
    echo "project_funding cols: ✓<br>";
} catch(Exception $e) { echo "project_funding cols: " . $e->getMessage() . "<br>"; }

echo '<h3>Done</h3>';

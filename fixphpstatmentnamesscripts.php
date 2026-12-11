<?php // stakeholders/fix3_tablenames.php — RUN ONCE THEN DELETE
// Fixes table names in PHP files to match underscored DB table names

$replacements = [
    // Table names only — in SQL strings
    'FROM funding_schemes'               => 'FROM funding_schemes',
    'JOIN funding_schemes'               => 'JOIN funding_schemes',
    'INTO funding_schemes'               => 'INTO funding_schemes',
    'UPDATE funding_schemes'             => 'UPDATE funding_schemes',
    'TABLE `funding_schemes`'            => 'TABLE `funding_schemes`',
    "FROM `funding_schemes`"             => "FROM `funding_schemes`",

    'FROM entity_domains'                => 'FROM entity_domains',
    'JOIN entity_domains'                => 'JOIN entity_domains',
    'INTO entity_domains'                => 'INTO entity_domains',
    'UPDATE entity_domains'              => 'UPDATE entity_domains',
    "FROM `entity_domains`"              => "FROM `entity_domains`",
    'TABLE `entity_domains`'             => 'TABLE `entity_domains`',

    'FROM entity_sources'                => 'FROM entity_sources',
    'JOIN entity_sources'                => 'JOIN entity_sources',
    'INTO entity_sources'                => 'INTO entity_sources',
    'UPDATE entity_sources'              => 'UPDATE entity_sources',
    "FROM `entity_sources`"              => "FROM `entity_sources`",

    'FROM person_organisation_roles'      => 'FROM person_organisation_roles',
    'JOIN person_organisation_roles'      => 'JOIN person_organisation_roles',
    'INTO person_organisation_roles'      => 'INTO person_organisation_roles',
    'UPDATE person_organisation_roles'    => 'UPDATE person_organisation_roles',
    "FROM `person_organisation_roles`"    => "FROM `person_organisation_roles`",
    'TABLE `person_organisation_roles`'   => 'TABLE `person_organisation_roles`',
    'DELETE FROM person_organisation_roles' => 'DELETE FROM person_organisation_roles',

    'FROM person_project_roles'           => 'FROM person_project_roles',
    'JOIN person_project_roles'           => 'JOIN person_project_roles',
    'INTO person_project_roles'           => 'INTO person_project_roles',
    'UPDATE person_project_roles'         => 'UPDATE person_project_roles',
    "FROM `person_project_roles`"         => "FROM `person_project_roles`",
    'TABLE `person_project_roles`'        => 'TABLE `person_project_roles`',
    'DELETE FROM person_project_roles'    => 'DELETE FROM person_project_roles',

    'FROM project_funding'               => 'FROM project_funding',
    'JOIN project_funding'               => 'JOIN project_funding',
    'INTO project_funding'               => 'INTO project_funding',
    'UPDATE project_funding'             => 'UPDATE project_funding',
    "FROM `project_funding`"             => "FROM `project_funding`",
    'TABLE `project_funding`'            => 'TABLE `project_funding`',
    'DELETE FROM project_funding'        => 'DELETE FROM project_funding',
];

$files = array_merge(
    glob(__DIR__ . '/*.php'),
    glob(__DIR__ . '/includes/*.php')
);

$log = [];
foreach ($files as $filepath) {
    $filename = str_replace(__DIR__ . '/', '', $filepath);
    if (in_array(basename($filename), ['fix3_tablenames.php','fix2_reverse_columns.php','fix_columns.php','debug.php'])) continue;

    $original = file_get_contents($filepath);
    $updated  = $original;

    foreach ($replacements as $from => $to) {
        $updated = str_replace($from, $to, $updated);
    }

    if ($updated !== $original) {
        file_put_contents($filepath, $updated);
        $log[] = "✓ Updated: $filename";
    } else {
        $log[] = "— No changes: $filename";
    }
}

echo '<h2>Table name fix complete</h2>';
echo '<p>Files processed: ' . count($log) . '</p>';
foreach ($log as $line) echo $line . '<br>';
echo '<br><strong style="color:red">DELETE this file — fix3_tablenames.php</strong>';

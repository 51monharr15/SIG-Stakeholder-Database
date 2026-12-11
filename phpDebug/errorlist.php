<?php // stakeholders/debug/errors.php
$log = file_get_contents(__DIR__ . '/../error_log');
$lines = explode("\n", trim($log));
$last30 = array_slice($lines, -30);
echo '<pre>' . htmlspecialchars(implode("\n", $last30)) . '</pre>';

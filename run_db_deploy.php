<?php
/**
 * Run the two DB scripts in order (use from CLI: php run_db_deploy.php).
 * 1. DB_DUPLICATE_ORGANISATION_FIX.sql
 * 2. DB_REPRESENTATION_AMENDMENTS.sql
 */
require __DIR__ . '/config.php';

$scripts = [
    __DIR__ . '/DB_DUPLICATE_ORGANISATION_FIX.sql',
    __DIR__ . '/DB_REPRESENTATION_AMENDMENTS.sql',
];

foreach ($scripts as $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "Missing: $path\n");
        exit(1);
    }
    $sql = file_get_contents($path);
    $name = basename($path);
    echo "Running $name ...\n";
    $lines = explode("\n", $sql);
    $buf = '';
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line) || preg_match('/^\s*$/', $line)) continue;
        $buf .= $line . "\n";
        if (preg_match('/;\s*$/', rtrim($line))) {
            $stmt = trim($buf);
            if ($stmt !== '') {
                try {
                    $pdo->exec($stmt);
                } catch (PDOException $e) {
                    fwrite(STDERR, "Error in $name: " . $e->getMessage() . "\n");
                    exit(1);
                }
            }
            $buf = '';
        }
    }
    if (trim($buf) !== '') {
        fwrite(STDERR, "Warning: $name has trailing SQL without semicolon\n");
    }
    echo "  OK.\n";
}
echo "Deploy complete. Both scripts run successfully.\n";

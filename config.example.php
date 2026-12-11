<?php
// Copy to config.php on the server and fill in. config.php is never committed.
$pdo = new PDO(
    'mysql:host=localhost;dbname=logicalm_stroke_ecosystem;charset=utf8mb4',
    'DB_USER_HERE',
    'DB_PASSWORD_HERE',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

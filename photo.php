<?php // stakeholders/photo.php — serves a person's photo to people allowed to read the site
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$f = basename((string)($_GET['f'] ?? ''));
$path = photo_dir() . '/' . $f;
if (!preg_match('/^person_\d+\.(jpe?g|png|webp)$/i', $f) || !is_file($path)) { http_response_code(404); exit; }
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $types[strtolower(pathinfo($f, PATHINFO_EXTENSION))]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);

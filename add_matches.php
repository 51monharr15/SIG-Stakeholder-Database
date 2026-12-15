<?php // stakeholders/add_matches.php — the matching entries for the search-first Add step (an HTML fragment, signed-in users only)
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

if (!current_user()) { http_response_code(403); exit; }
$kind = (string)($_GET['kind'] ?? '');
if (!in_array($kind, ['person', 'organisation', 'project'], true)) { http_response_code(400); exit; }
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
echo add_matches_html($pdo, $kind, (string)($_GET['q'] ?? ''));

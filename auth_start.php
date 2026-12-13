<?php // stakeholders/auth_start.php — sends the browser to ORCID, Google or LinkedIn
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$key = (string)($_GET['provider'] ?? '');
$providers = enabled_providers();
if (!isset($providers[$key])) {
    set_flash('danger', 'That way of signing in isn\'t set up yet.');
    redirect('login.php');
}
$p = $providers[$key];
$_SESSION['shared_pending'] = !empty($_GET['shared']) ? 1 : 0;
$state = random_token();
$_SESSION['oauth'] = ['state' => $state, 'provider' => $key, 'at' => time()];
$params = [
    'client_id'     => $p['client_id'],
    'response_type' => 'code',
    'scope'         => $p['scope'],
    'redirect_uri'  => auth_url('auth_callback.php'),
    'state'         => $state,
];
header('Location: ' . $p['authorize'] . '?' . http_build_query($params));
exit;

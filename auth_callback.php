<?php // stakeholders/auth_callback.php — ORCID, Google or LinkedIn send the browser back here
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';

$o = $_SESSION['oauth'] ?? null;
unset($_SESSION['oauth']);
$fail = function (string $msg) { set_flash('danger', $msg); redirect('login.php'); };

if (!$o || !hash_equals($o['state'], (string)($_GET['state'] ?? '')) || time() - $o['at'] > 900) {
    $fail('Sign-in didn\'t complete. Please try again.');
}
if (!empty($_GET['error'])) {
    $fail('Sign-in was cancelled.');
}
$providers = enabled_providers();
$key = $o['provider'];
if (!isset($providers[$key])) $fail('That way of signing in isn\'t set up.');
$p = $providers[$key];

$tok = http_post_form($p['token'], [
    'client_id'     => $p['client_id'],
    'client_secret' => $p['client_secret'],
    'grant_type'    => 'authorization_code',
    'code'          => (string)($_GET['code'] ?? ''),
    'redirect_uri'  => auth_url('auth_callback.php'),
]);
if (!$tok || empty($tok['access_token'])) $fail($p['label'] . ' didn\'t confirm the sign-in. Please try again.');

if ($key === 'orcid') {
    // ORCID returns the verified iD and name with the token
    $orcid = (string)($tok['orcid'] ?? '');
    if (!orcid_valid($orcid)) $fail('ORCID didn\'t return an iD.');
    finish_login($pdo, 'orcid', $orcid, null, $tok['name'] ?? null, $orcid);
} else {
    $info = http_get_json($p['userinfo'], ['Authorization: Bearer ' . $tok['access_token']]);
    if (!$info || empty($info['sub'])) $fail($p['label'] . ' didn\'t return your account details.');
    $email = (!empty($info['email']) && !empty($info['email_verified'])) ? $info['email'] : null;
    finish_login($pdo, $key, (string)$info['sub'], $email, $info['name'] ?? null);
}
after_login_redirect();

<?php // stakeholders/includes/sitepass.php — the shared site password, checked here rather than by the web server
//
// Off until auth_config.php has 'site_password' => ['file' => '/path/to/.htpasswd', 'realm' => 'shs'].
// When on, the web server's own password is removed from .htaccess (see .htaccess.php-password) and this asks instead,
// with the same browser prompt. People who have claimed their entry and signed in skip it (release switch "password_skip").

/** Checks a password against one line of an Apache .htpasswd file (apr1, bcrypt, SHA1 or crypt). */
function htpasswd_verify(string $pass, string $hash): bool {
    if (strpos($hash, '$apr1$') === 0) {
        $salt = substr(explode('$', $hash)[2] ?? '', 0, 8);
        return hash_equals($hash, apr1_md5($pass, $salt));
    }
    if (preg_match('/^\$2[aby]\$/', $hash)) return password_verify($pass, $hash);
    if (strpos($hash, '{SHA}') === 0)     return hash_equals($hash, '{SHA}' . base64_encode(sha1($pass, true)));
    return hash_equals($hash, crypt($pass, $hash));
}

/** Apache's "apr1" MD5 password hash. */
function apr1_md5(string $pw, string $salt): string {
    $text = $pw . '$apr1$' . $salt;
    $bin  = md5($pw . $salt . $pw, true);
    for ($i = strlen($pw); $i > 0; $i -= 16) $text .= substr($bin, 0, min(16, $i));
    for ($i = strlen($pw); $i > 0; $i >>= 1) $text .= ($i & 1) ? chr(0) : $pw[0];
    $bin = md5($text, true);
    for ($i = 0; $i < 1000; $i++) {
        $new = ($i & 1) ? $pw : $bin;
        if ($i % 3) $new .= $salt;
        if ($i % 7) $new .= $pw;
        $new .= ($i & 1) ? $bin : $pw;
        $bin = md5($new, true);
    }
    $tmp = '';
    for ($i = 0; $i < 5; $i++) {
        $k = $i + 6; $j = $i + 12;
        if ($j == 16) $j = 5;
        $tmp = $bin[$i] . $bin[$k] . $bin[$j] . $tmp;
    }
    $tmp = chr(0) . chr(0) . $bin[11] . $tmp;
    $tmp = strtr(strrev(substr(base64_encode($tmp), 2)),
        'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/',
        './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz');
    return '$apr1$' . $salt . '$' . $tmp;
}

function site_password_ok(string $file): bool {
    $user = $_SERVER['PHP_AUTH_USER'] ?? null;
    $pass = $_SERVER['PHP_AUTH_PW'] ?? null;
    if ($user === null) {
        $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (stripos($hdr, 'basic ') === 0) {
            $pair = explode(':', (string)base64_decode(substr($hdr, 6)), 2);
            if (count($pair) === 2) [$user, $pass] = $pair;
        }
    }
    if ($user === null || $pass === null || !is_readable($file)) return false;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $parts = explode(':', trim($line), 2);
        if (count($parts) === 2 && hash_equals($parts[0], $user)) return htpasswd_verify($pass, $parts[1]);
    }
    return false;
}

/** Runs on every page. Pages for signing in, claim links and "stop messages" never need the password. */
function site_password_gate(): void {
    $cfg = auth_config()['site_password'] ?? null;
    if (!is_array($cfg) || empty($cfg['file'])) return;
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $public = ['login.php', 'logout.php', 'auth_email.php', 'auth_start.php', 'auth_callback.php', 'invite.php', 'unsubscribe.php', 'agree.php', 'choose_entry.php', 'forget.php'];
    if (in_array($script, $public, true)) return;
    $u = current_user();
    if ($u && !empty($u['person_id']) && feature('password_skip', $u)) return;
    if (site_password_ok($cfg['file'])) return;

    header('WWW-Authenticate: Basic realm="' . addslashes($cfg['realm'] ?? 'shs') . '", charset="UTF-8"');
    header('X-Robots-Tag: noindex, nofollow');
    http_response_code(401);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Site password needed</title>'
       . '<link rel="stylesheet" href="/stakeholders/css/style.css"></head><body><div class="container"><div class="card login-box" style="margin:3rem auto"><div class="card-body">'
       . '<h1>Site password needed</h1><p>This database is private. Reading it needs the site password.</p>'
       . '<p>If you have your own entry here, <a href="/stakeholders/login.php">sign in</a> instead.</p></div></div></div></body></html>';
    exit;
}

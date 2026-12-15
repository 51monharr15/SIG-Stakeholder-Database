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

/** True if the password typed matches any line of the .htpasswd file (the user name no longer matters). */
function site_password_matches(string $file, string $pass): bool {
    if ($pass === '' || !is_readable($file)) return false;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $parts = explode(':', trim($line), 2);
        if (count($parts) === 2 && htpasswd_verify($pass, $parts[1])) return true;
    }
    return false;
}

/** The cookie that says "this browser has been given the site password". It stops working if the password file changes. */
function site_cookie_value(string $file, int $exp): string {
    return $exp . '.' . hash_hmac('sha256', (string)$exp, hash('sha256', (string)@file_get_contents($file)) . '|sig-site');
}

function site_cookie_ok(string $file): bool {
    $c = (string)($_COOKIE['sig_site'] ?? '');
    if (!preg_match('/^(\d+)\.([0-9a-f]{64})$/', $c, $m)) return false;
    return (int)$m[1] > time() && hash_equals(site_cookie_value($file, (int)$m[1]), $c);
}

/** Runs on every page. Pages for signing in, claim links and "stop messages" never need the password. */
function site_password_gate(): void {
    $cfg = auth_config()['site_password'] ?? null;
    if (!is_array($cfg) || empty($cfg['file'])) return;
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $public = ['login.php', 'logout.php', 'auth_email.php', 'auth_start.php', 'auth_callback.php', 'invite.php', 'unsubscribe.php', 'agree.php', 'choose_entry.php', 'forget.php', 'favicon.php'];
    if (in_array($script, $public, true)) return;
    $u = current_user();
    if ($u && !empty($u['person_id']) && feature('password_skip', $u)) return;
    if (site_cookie_ok($cfg['file']) || site_password_ok($cfg['file'])) return;

    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['site_pw_form'])) {
        if (site_password_matches($cfg['file'], (string)($_POST['site_pw'] ?? ''))) {
            $choice = (string)($_POST['site_keep'] ?? 'leave');
            if (empty($_POST['site_remember'])) $choice = 'leave';
            $days   = $choice === 'year' ? 365 : ($choice === 'week' ? 7 : 30);   // "till I leave": a browser-session cookie, limited to 30 days on our side
            $exp    = time() + $days * 86400;
            $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            setcookie('sig_site', site_cookie_value($cfg['file'], $exp), ['expires' => $choice === 'leave' ? 0 : $exp, 'path' => '/stakeholders/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
            header('Location: ' . ($_SERVER['REQUEST_URI'] ?? '/stakeholders/index.php'));
            exit;
        }
        usleep(800000);
        $error = 'That is not the site password. Check it and try again.';
    }

    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    $banner = function_exists('page_text_html') ? page_text_html('site-password') : '';
    $e = fn($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Site password needed</title>'
       . '<link rel="stylesheet" href="/stakeholders/css/style.css"><link rel="icon" type="image/png" href="/stakeholders/favicon.php?s=32"></head><body><div class="container"><div class="card login-box" style="margin:3rem auto"><div class="card-body">'
       . '<h1>Site password needed</h1>'
       . ($banner !== '' ? '<div class="alert alert-info">' . $banner . '</div>' : '')
       . ($error !== '' ? '<div class="alert alert-danger">' . $e($error) . '</div>' : '')
       . '<form method="POST" action="' . $e($_SERVER['REQUEST_URI'] ?? '') . '"><input type="hidden" name="site_pw_form" value="1">'
       . '<div class="form-group"><label for="site_pw">Site password</label><input type="password" id="site_pw" name="site_pw" class="form-control" autocomplete="current-password" autofocus required></div>'
       . '<div class="form-group"><label class="checkbox-line"><input type="checkbox" id="site_remember" name="site_remember" value="1"> Remember me</label>'
       . '<div id="site_keep_box" style="margin:.3rem 0 0 1.4rem">'
       . '<label class="checkbox-line"><input type="radio" name="site_keep" value="leave" checked> Till I leave</label><br>'
       . '<label class="checkbox-line"><input type="radio" name="site_keep" value="week"> One week</label><br>'
       . '<label class="checkbox-line"><input type="radio" name="site_keep" value="year"> One year</label></div></div>'
       . '<button type="submit" class="btn btn-primary">Continue</button></form>'
       . '<p style="margin-top:1rem">Already have a login? <a href="/stakeholders/login.php">Sign in</a>.</p>'
       . '<script>(function(){var c=document.getElementById("site_remember"),b=document.getElementById("site_keep_box");function s(){b.style.display=c.checked?"":"none";}c.addEventListener("change",s);s();})();</script>'
       . '</div></div></div></body></html>';
    exit;
}

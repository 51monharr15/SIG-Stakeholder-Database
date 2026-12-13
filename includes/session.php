<?php // stakeholders/includes/session.php — starts the session with safe cookie settings and sign-in timeouts
//
// The sign-in cookie only works on this site (path /stakeholders/), is never readable by scripts on the page,
// is only sent over https, and isn't sent when another site links or posts here (SameSite=Lax).
// Signed-in sessions end after the time without use chosen at sign-in (30 minutes unless changed; 5 on a shared computer).

if (!function_exists('sig_session_start')) {
    function sig_session_start(): void {
        if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) return;
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        ini_set('session.gc_maxlifetime', '28800');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('sig_stakeholders');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/stakeholders/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        if (!empty($_SESSION['uid']) && empty($_SESSION['remembered'])) {
            $idle    = !empty($_SESSION['shared']) ? 300 : (int)($_SESSION['idle'] ?? 1800);
            $seen    = (int)($_SESSION['seen'] ?? $now);
            if ($idle > 0 && $now - $seen > $idle) {
                $_SESSION = ['timed_out' => 1];
                session_regenerate_id(true);
            } elseif (empty($_SESSION['signed_in_at'])) {
                $_SESSION['signed_in_at'] = $now;
            }
        }
        $_SESSION['seen'] = $now;
    }
}
sig_session_start();

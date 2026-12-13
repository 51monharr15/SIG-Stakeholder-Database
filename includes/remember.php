<?php // stakeholders/includes/remember.php — "Keep me signed in": a second cookie, only if the person chooses it at sign-in

function keep_options(): array {
    return [
        'shared'  => 'Shared computer: sign me out after 5 minutes without use',
        '0'       => 'Sign me out after 30 minutes without use',
        '1'       => 'Keep me signed in for 1 day',
        '30'      => 'Keep me signed in for 30 days',
        '365'     => 'Keep me signed in for 1 year',
        'forever' => 'Keep me signed in until I sign out',
    ];
}

function keep_cookie(string $value, int $expires): void {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie('sig_keep', $value, ['expires' => $expires, 'path' => '/stakeholders/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

/** After signing in: remember this device if the person chose a time. */
function remember_issue(PDO $pdo, int $uid, string $keep): void {
    if (!isset(keep_options()[$keep]) || in_array($keep, ['shared', '0'], true)) return;
    $days  = $keep === 'forever' ? 3650 : (int)$keep;
    $token = random_token();
    try {
        $pdo->prepare('INSERT INTO user_remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? DAY)')
            ->execute([$uid, hash('sha256', $token), $days]);
        keep_cookie($token, time() + $days * 86400);
        $_SESSION['remembered'] = 1;
    } catch (Throwable $e) {
        error_log('remember_issue: ' . $e->getMessage());
    }
}

/** On any page: a remembered device with no current sign-in is signed in again. */
function remember_restore(PDO $pdo): void {
    $token = (string)($_COOKIE['sig_keep'] ?? '');
    if ($token === '' || !empty($_SESSION['uid']) || session_status() !== PHP_SESSION_ACTIVE) return;
    try {
        $stmt = $pdo->prepare('SELECT token_id, user_id FROM user_remember_tokens WHERE token_hash = ? AND expires_at > NOW()');
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return;
    }
    if (!$row) { if (!headers_sent()) keep_cookie('', time() - 3600); return; }
    $pdo->prepare('UPDATE user_remember_tokens SET last_used_at = NOW() WHERE token_id = ?')->execute([(int)$row['token_id']]);
    session_regenerate_id(true);
    unset($_SESSION['timed_out']);
    $_SESSION['uid']          = (int)$row['user_id'];
    $_SESSION['signed_in_at'] = time();
    $_SESSION['seen']         = time();
    $_SESSION['remembered']   = 1;
}

/** Signing out forgets this device. */
function remember_forget(PDO $pdo): void {
    $token = (string)($_COOKIE['sig_keep'] ?? '');
    if ($token !== '') {
        try { $pdo->prepare('DELETE FROM user_remember_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]); } catch (Throwable $e) {}
        keep_cookie('', time() - 3600);
    }
}

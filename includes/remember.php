<?php // stakeholders/includes/remember.php — "Stay signed in for n minutes without use" (0 = until you sign out)

/** Reads what was typed: a number of minutes, optionally with k for thousands (10k ≈ a week). 'shared' = 5 minutes. */
function keep_minutes(string $typed): int {
    $t = strtolower(trim(str_replace([',', ' '], '', $typed)));
    if ($t === 'shared') return 5;
    if ($t === '') return 30;
    if (!preg_match('/^(\d+(?:\.\d+)?)(k?)$/', $t, $m)) return 30;
    $n = (int)round((float)$m[1] * ($m[2] === 'k' ? 1000 : 1));
    return max(0, min($n, 5256000)); // up to about ten years
}

function keep_cookie(string $value, int $expires): void {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie('sig_keep', $value, ['expires' => $expires, 'path' => '/stakeholders/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

function keep_expiry_seconds(int $minutes): int {
    return $minutes === 0 ? 3650 * 86400 : $minutes * 60;
}

/** After signing in: remember this device for the chosen time without use (not on a shared computer). */
function remember_issue(PDO $pdo, int $uid, string $keep): void {
    $_SESSION['idle'] = keep_minutes($keep) * 60;
    if ($keep === 'shared') return;
    $mins  = keep_minutes($keep);
    $token = random_token();
    try {
        $pdo->prepare('INSERT INTO user_remember_tokens (user_id, token_hash, idle_minutes, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? SECOND)')
            ->execute([$uid, hash('sha256', $token), $mins, keep_expiry_seconds($mins)]);
        keep_cookie($token, time() + keep_expiry_seconds($mins));
        $_SESSION['remembered'] = 1;
    } catch (Throwable $e) {
        error_log('remember_issue: ' . $e->getMessage());
    }
}

/** On any page: a remembered device is signed in again if needed, and its time without use starts again. */
function remember_restore(PDO $pdo): void {
    $token = (string)($_COOKIE['sig_keep'] ?? '');
    if ($token === '' || session_status() !== PHP_SESSION_ACTIVE) return;
    try {
        $stmt = $pdo->prepare('SELECT token_id, user_id, idle_minutes FROM user_remember_tokens WHERE token_hash = ? AND expires_at > NOW()');
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return;
    }
    if (!$row) { if (!headers_sent()) keep_cookie('', time() - 3600); return; }
    $secs = keep_expiry_seconds((int)$row['idle_minutes']);
    $pdo->prepare('UPDATE user_remember_tokens SET last_used_at = NOW(), expires_at = NOW() + INTERVAL ? SECOND WHERE token_id = ?')->execute([$secs, (int)$row['token_id']]);
    if (!headers_sent()) keep_cookie($token, time() + $secs);
    if (!empty($_SESSION['uid'])) return;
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

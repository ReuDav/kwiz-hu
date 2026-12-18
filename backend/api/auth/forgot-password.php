<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$body = Request::body();
$email = mb_strtolower(trim((string) ($body['email'] ?? '')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    Response::error('Adj meg egy érvényes e-mail címet.', 422);
}

$ip = client_ip();
RateLimiter::check('forgot_ip', $ip, 5, 900, 900);
RateLimiter::fail('forgot_ip', $ip, 5, 900, 900);

$db = Database::pdo();
$stmt = $db->prepare('SELECT id, email, name FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (is_array($user)) {
    $now = now_utc();
    // Korábbi, még nem használt tokenek érvénytelenítése
    $db->prepare('DELETE FROM password_resets WHERE user_id = ? AND (used_at IS NULL OR expires_at < ?)')
        ->execute([(int) $user['id'], $now]);

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = gmdate('Y-m-d H:i:s', time() + 3600);

    $db->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
        ->execute([(int) $user['id'], $tokenHash, $expiresAt, $now]);

    $link = (string) config('app.frontend_url', 'http://127.0.0.1:5173') . '/reset-password?token=' . $token;
    $name = (string) $user['name'];
    $subject = 'Jelszó-visszaállítás – Kvízpad';
    $message = "Szia {$name}!\n\n"
        . "Jelszó-visszaállítást kértél a Kvízpad fiókodhoz. Kattints az alábbi linkre, és adj meg egy új jelszót:\n\n"
        . $link . "\n\n"
        . "A link 1 óráig érvényes, és csak egyszer használható.\n"
        . "Ha nem te kérted, hagyd figyelmen kívül ezt a levelet; a jelszavad nem változik.\n";

    if (!Mailer::send((string) $user['email'], $name, $subject, $message)) {
        error_log('[Wayground] A jelszó-visszaállító levél küldése nem sikerült: ' . $email);
    }
}

// Mindig ugyanaz a válasz, hogy ne lehessen kitalálni, létezik-e a fiók
Response::ok([
    'message' => 'Ha létezik fiók ezzel az e-mail címmel, elküldtük a visszaállító linket. Nézd meg a postafiókodat.',
]);

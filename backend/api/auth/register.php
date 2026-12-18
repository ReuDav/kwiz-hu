<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$body = Request::body();
$email = mb_strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');
$name = clean_text((string) ($body['name'] ?? ''), 100);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    Response::error('Adj meg egy érvényes e-mail címet.', 422);
}
if (mb_strlen($password) < 8) {
    Response::error('A jelszó legalább 8 karakter legyen.', 422);
}
if (mb_strlen($name) < 2) {
    Response::error('A név legalább 2 karakter legyen.', 422);
}
if (!Profanity::isNameAllowed($name)) {
    Response::error('Ez a név nem használható. Válassz másikat!', 422);
}

$db = Database::pdo();
$stmt = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
if ($stmt->fetchColumn() !== false) {
    Response::error('Ezzel az e-mail címmel már létezik felhasználó.', 409);
}

$stmt = $db->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, ?)');
$stmt->execute([$email, Auth::hashPassword($password), $name, now_utc()]);
$userId = (int) $db->lastInsertId();

Response::ok([
    'token' => Auth::issueToken($userId),
    'user' => ['id' => $userId, 'email' => $email, 'name' => $name],
], 201);

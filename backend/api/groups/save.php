<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();

$id = (int) ($body['id'] ?? 0);
$isUpdate = $id > 0;
$name = clean_text((string) ($body['name'] ?? ''), 120);
if ($name === '') {
    Response::error('Add meg a csoport nevét.', 422);
}

if ($id > 0) {
    $own = $db->prepare('SELECT id FROM participant_groups WHERE id = ? AND user_id = ? LIMIT 1');
    $own->execute([$id, (int) $user['id']]);
    if ($own->fetchColumn() === false) {
        Response::error('A csoport nem található.', 404);
    }
}

$rawMembers = $body['members'] ?? [];
if (!is_array($rawMembers)) {
    Response::error('Hibás taglista.', 422);
}
if (count($rawMembers) > 300) {
    Response::error('Egy csoportba legfeljebb 300 tag kerülhet.', 422);
}

$members = [];
$seen = [];
foreach (array_values($rawMembers) as $i => $m) {
    if (!is_array($m)) {
        continue;
    }
    $mName = clean_text((string) ($m['name'] ?? ''), 100);
    $mEmail = mb_strtolower(trim((string) ($m['email'] ?? '')));
    if ($mName === '' && $mEmail === '') {
        continue;
    }
    $rowNo = $i + 1;
    if ($mName === '') {
        Response::error("Tag #{$rowNo}: add meg a nevet.", 422);
    }
    if ($mEmail === '' || filter_var($mEmail, FILTER_VALIDATE_EMAIL) === false || mb_strlen($mEmail) > 190) {
        Response::error("Tag #{$rowNo}: érvényes e-mail címet adj meg.", 422);
    }
    if (isset($seen[$mEmail])) {
        continue;
    }
    $seen[$mEmail] = true;
    $members[] = ['name' => $mName, 'email' => $mEmail];
}
if ($members === []) {
    Response::error('Adj meg legalább egy tagot (név és e-mail cím).', 422);
}

$now = now_utc();
$db->beginTransaction();
try {
    if ($id > 0) {
        $db->prepare('UPDATE participant_groups SET name = ?, updated_at = ? WHERE id = ? AND user_id = ?')
            ->execute([$name, $now, $id, (int) $user['id']]);
        $db->prepare('DELETE FROM participant_group_members WHERE group_id = ?')->execute([$id]);
    } else {
        $db->prepare('INSERT INTO participant_groups (user_id, name, created_at, updated_at) VALUES (?, ?, ?, ?)')
            ->execute([(int) $user['id'], $name, $now, $now]);
        $id = (int) $db->lastInsertId();
    }
    foreach (array_chunk($members, 100) as $chunk) {
        $rows = [];
        $params = [];
        foreach ($chunk as $m) {
            $rows[] = '(?, ?, ?, ?)';
            $params[] = $id;
            $params[] = $m['name'];
            $params[] = $m['email'];
            $params[] = $now;
        }
        $db->prepare('INSERT INTO participant_group_members (group_id, name, email, created_at) VALUES ' . implode(',', $rows))
            ->execute($params);
    }
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}

Response::ok([
    'group' => [
        'id' => $id,
        'name' => $name,
        'member_count' => count($members),
        'members' => $members,
    ],
], $isUpdate ? 200 : 201);

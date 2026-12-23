<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$user = Auth::requireUser();
$db = Database::pdo();

$stmt = $db->prepare('SELECT id, name, created_at, updated_at FROM participant_groups WHERE user_id = ? ORDER BY name ASC, id ASC');
$stmt->execute([(int) $user['id']]);
$rows = $stmt->fetchAll();

$groups = [];
$byId = [];
foreach ($rows as $row) {
    $gid = (int) $row['id'];
    $groups[$gid] = [
        'id' => $gid,
        'name' => (string) $row['name'],
        'member_count' => 0,
        'members' => [],
        'created_at' => iso_utc((string) $row['created_at']),
        'updated_at' => iso_utc((string) $row['updated_at']),
    ];
    $byId[$gid] = true;
}

if ($groups !== []) {
    $in = implode(',', array_fill(0, count($groups), '?'));
    $mStmt = $db->prepare("SELECT id, group_id, name, email FROM participant_group_members WHERE group_id IN ($in) ORDER BY id ASC");
    $mStmt->execute(array_keys($groups));
    foreach ($mStmt->fetchAll() as $m) {
        $gid = (int) $m['group_id'];
        if (!isset($groups[$gid])) {
            continue;
        }
        $groups[$gid]['members'][] = [
            'id' => (int) $m['id'],
            'name' => (string) $m['name'],
            'email' => (string) $m['email'],
        ];
        $groups[$gid]['member_count']++;
    }
}

Response::ok(['groups' => array_values($groups)]);

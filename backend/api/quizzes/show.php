<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$id = (int) Request::query('id', 0);
if ($id <= 0) {
    Response::error('Hiányzó kvíz azonosító.', 400);
}

$quiz = Quiz::findQuiz(Database::pdo(), $id);
if ($quiz === null) {
    Response::error('A kvíz nem található.', 404);
}

$user = Auth::currentUser();
$isOwner = $user !== null && (int) $user['id'] === (int) $quiz['creator_id'];
if (!$quiz['is_public'] && !$isOwner) {
    Response::error('A kvíz nem található.', 404);
}

if (!$isOwner) {
    // Nyilvános kvíznél a válaszok és a megoldást tartalmazó metaadat rejtve marad
    $quiz['questions'] = array_map(static function (array $q): array {
        unset($q['correct_answers'], $q['explanation']);
        $q['metadata'] = new stdClass();
        return $q;
    }, $quiz['questions']);
}

Response::ok(['quiz' => $quiz]);

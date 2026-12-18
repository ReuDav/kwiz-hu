<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

Request::requireMethod('GET');

$dbOk = false;
try {
    Database::pdo()->query('SELECT 1');
    $dbOk = true;
} catch (Throwable) {
    $dbOk = false;
}

Response::ok([
    'api' => true,
    'database' => $dbOk,
    'time' => iso_utc(now_utc()),
]);

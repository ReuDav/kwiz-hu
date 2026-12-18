<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$user = Auth::requireUser();
Response::ok(['user' => $user]);

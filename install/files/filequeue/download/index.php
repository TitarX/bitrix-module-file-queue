<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use DigitMind\Filequeue\FileQueueTable;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

if (!Loader::includeModule('digitmind.filequeue')) {
    http_response_code(500);
    die('Модуль digitmind.filequeue не установлен.');
}

$fileId = (int)($_GET['id'] ?? 0);

if ($fileId <= 0) {
    http_response_code(400);
    die('Не указан ID файла.');
}

$fileData = FileQueueTable::getById($fileId)->fetch();

if (!$fileData) {
    http_response_code(404);
    die('Файл не найден.');
}

$absolutePath = Application::getDocumentRoot() . '/' . ltrim($fileData['FILE_PATH'], '/');

if (!file_exists($absolutePath)) {
    http_response_code(404);
    die('Файл не найден на диске. Возможно, он был удалён.');
}

// ─── Отдаём файл клиенту ─────────────────────────────────────────────────────
$mimeType = $fileData['MIME_TYPE'] ?: 'application/octet-stream';
$fileName = $fileData['FILE_NAME'] ?: basename($absolutePath);

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="' . addslashes($fileName) . '"');
header('Content-Length: ' . filesize($absolutePath));
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($absolutePath);
die();


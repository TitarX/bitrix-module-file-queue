#!/usr/bin/env php
<?php

/**
 * Повторная постановка файлов в очередь RabbitMQ.
 *
 * Находит файлы со статусом 'pending' и публикует задачи на их обработку.
 *
 * Запуск:
 *   php local/php_interface/cli/filequeue_requeue.php
 *
 * Опции:
 *   --dry-run   только показать список, не отправляя
 *   --id=N      поставить конкретный файл по ID
 */

declare(strict_types=1);

// ─── Bootstrap ───────────────────────────────────────────────────────────────
$docRoot = realpath(__DIR__ . '/../../../');

if (!$docRoot || !file_exists($docRoot . '/bitrix/modules/main/include.php')) {
    fwrite(STDERR, "[ERROR] Не удалось определить DOCUMENT_ROOT.\n");
    exit(1);
}

$_SERVER['DOCUMENT_ROOT'] = $docRoot;
$_SERVER['HTTP_HOST']     = $_SERVER['HTTP_HOST']   ?? 'localhost';
$_SERVER['REMOTE_ADDR']   = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$_SERVER['REQUEST_URI']   = $_SERVER['REQUEST_URI']  ?? '/';
$_SERVER['SERVER_NAME']   = $_SERVER['SERVER_NAME']  ?? 'localhost';

define('NO_KEEP_STATISTIC',     true);
define('NO_AGENT_STATISTIC',    true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_CRONTAB',            true);

require_once $docRoot . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use DigitMind\Filequeue\FileQueueTable;
use DigitMind\Filequeue\FileProcessor;
use DigitMind\Filequeue\RabbitMQService;

if (!Loader::includeModule('digitmind.filequeue')) {
    fwrite(STDERR, "[ERROR] Модуль digitmind.filequeue не установлен.\n");
    exit(1);
}

// ─── Параметры ───────────────────────────────────────────────────────────────
$opts   = getopt('', ['dry-run', 'id:']);
$dryRun = isset($opts['dry-run']);
$onlyId = isset($opts['id']) ? (int)$opts['id'] : 0;

$filter = ['=STATUS' => FileProcessor::STATUS_PENDING];
if ($onlyId > 0) {
    $filter['=ID'] = $onlyId;
}

$result = FileQueueTable::getList([
    'filter' => $filter,
    'select' => ['ID', 'FILE_NAME', 'STATUS', 'CREATED_AT'],
    'order'  => ['ID' => 'ASC'],
]);

$rows = [];
while ($row = $result->fetch()) {
    $rows[] = $row;
}

if (empty($rows)) {
    echo "[INFO] Нет файлов со статусом 'pending'.\n";
    exit(0);
}

echo sprintf("[INFO] Найдено файлов: %d\n", count($rows));

if ($dryRun) {
    echo "[DRY-RUN] Следующие файлы будут поставлены в очередь:\n";
    foreach ($rows as $row) {
        $date = $row['CREATED_AT'] instanceof \Bitrix\Main\Type\DateTime
            ? $row['CREATED_AT']->format('d.m.Y H:i:s')
            : (string)$row['CREATED_AT'];
        echo sprintf("  ID=%-5d  %-40s  %s\n", $row['ID'], $row['FILE_NAME'], $date);
    }
    echo "[DRY-RUN] Запустите без --dry-run для реальной постановки.\n";
    exit(0);
}

$success = 0;
$failed  = 0;

foreach ($rows as $row) {
    $fileId = (int)$row['ID'];
    echo sprintf("[....] ID=%d (%s) ... ", $fileId, $row['FILE_NAME']);

    if (RabbitMQService::publishTask($fileId)) {
        echo "OK\n";
        $success++;
    } else {
        echo 'ОШИБКА: ' . RabbitMQService::$lastError . "\n";
        $failed++;
    }
}

echo sprintf("\n[ИТОГО] Успешно: %d, Ошибок: %d\n", $success, $failed);
exit($failed > 0 ? 1 : 0);


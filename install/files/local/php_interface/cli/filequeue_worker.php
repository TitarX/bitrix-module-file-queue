#!/usr/bin/env php
<?php

/**
 * Воркер очереди файлов (RabbitMQ → FileProcessor).
 *
 * Запуск:
 *   php local/php_interface/cli/filequeue_worker.php
 *
 * Аргументы (необязательно):
 *   --max-messages=N   остановиться после N сообщений
 *   --worker-id=NAME   метка воркера для логирования
 */

declare(strict_types=1);

// ─── Bootstrap Битрикса ───────────────────────────────────────────────────────
$docRoot = realpath(__DIR__ . '/../../../');

if (!$docRoot || !file_exists($docRoot . '/bitrix/modules/main/include.php')) {
    fwrite(STDERR, "[ERROR] Не удалось определить DOCUMENT_ROOT Битрикса.\n");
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
define('BX_CRONTAB_SUPPORT',    true);

require_once $docRoot . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use DigitMind\Filequeue\FileProcessor;
use DigitMind\Filequeue\FileQueueTable;
use DigitMind\Filequeue\RabbitMQService;
use PhpAmqpLib\Message\AMQPMessage;

// ─── Подключаем модуль ────────────────────────────────────────────────────────
if (!Loader::includeModule('digitmind.filequeue')) {
    fwrite(STDERR, "[ERROR] Модуль digitmind.filequeue не установлен.\n");
    exit(1);
}

// ─── Аргументы командной строки ──────────────────────────────────────────────
$opts        = getopt('', ['max-messages:', 'worker-id:']);
$maxMessages = isset($opts['max-messages']) ? (int)$opts['max-messages'] : 0;
$workerId    = $opts['worker-id'] ?? gethostname();

// ─── Счётчики ─────────────────────────────────────────────────────────────────
$processedCount = 0;
$startTime      = time();
$shouldExit     = false;

// ─── Обработчики сигналов (POSIX) ────────────────────────────────────────────
if (extension_loaded('pcntl')) {
    pcntl_async_signals(true);

    $signalHandler = static function (int $signal) use (&$shouldExit, $workerId): void {
        $name = match ($signal) {
            SIGTERM => 'SIGTERM',
            SIGINT  => 'SIGINT',
            default => "SIG{$signal}",
        };
        workerLog("[{$workerId}] Получен сигнал {$name}. Завершение после текущего сообщения...", $workerId);
        $shouldExit = true;
    };

    pcntl_signal(SIGTERM, $signalHandler);
    pcntl_signal(SIGINT,  $signalHandler);
}

// ─── Callback-обработчик сообщения ───────────────────────────────────────────
$messageHandler = static function (AMQPMessage $message)
    use (&$processedCount, &$shouldExit, $maxMessages, $workerId): void
{
    $body   = $message->body;
    $fileId = 0;

    try {
        $data   = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $fileId = (int)($data['file_id'] ?? 0);

        if ($fileId <= 0) {
            throw new \InvalidArgumentException("Некорректный file_id: {$body}");
        }

        workerLog("[{$workerId}] Начало обработки файла ID={$fileId}", $workerId);

        $success = FileProcessor::processFile($fileId);

        if ($success) {
            workerLog("[{$workerId}] ✔ Файл ID={$fileId} обработан успешно.", $workerId);
        } else {
            workerLog("[{$workerId}] ✘ Файл ID={$fileId}: завершён с ошибкой (статус обновлён в БД).", $workerId);
        }

        $message->ack();
        $processedCount++;

    } catch (\Throwable $e) {
        workerLog("[{$workerId}] [EXCEPTION] file_id={$fileId}: " . $e->getMessage(), $workerId, true);

        if ($fileId > 0) {
            FileQueueTable::updateStatus($fileId, FileProcessor::STATUS_ERROR, $e->getMessage());
        }

        $message->nack(false); // не возвращаем в очередь
    }

    if ($maxMessages > 0 && $processedCount >= $maxMessages) {
        $shouldExit = true;
    }

    if ($shouldExit) {
        $message->getChannel()->basic_cancel($message->getConsumerTag());
    }
};

// ─── Запуск потребления ───────────────────────────────────────────────────────
workerLog("[{$workerId}] Воркер запущен. Очередь: " . RabbitMQService::QUEUE_NAME
    . ($maxMessages > 0 ? ", лимит: {$maxMessages}" : ''), $workerId);

try {
    RabbitMQService::consume($messageHandler);
} catch (\Throwable $e) {
    workerLog("[{$workerId}] [FATAL] " . $e->getMessage(), $workerId, true);
    RabbitMQService::close();
    exit(1);
}

RabbitMQService::close();

$elapsed = time() - $startTime;
workerLog("[{$workerId}] Воркер завершён. Обработано: {$processedCount} сообщений. Время: {$elapsed} сек.", $workerId);
exit(0);

// ─── Логирование ─────────────────────────────────────────────────────────────
function workerLog(string $message, string $workerId = '', bool $isError = false): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;

    $isError ? fwrite(STDERR, $line) : fwrite(STDOUT, $line);

    $logFile = Application::getDocumentRoot() . '/upload/digitmind.filequeue/worker_' . date('Y-m-d') . '.log';
    file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}


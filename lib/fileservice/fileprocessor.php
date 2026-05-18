<?php

namespace DigitMind\Filequeue;

/**
 * Логика обработки файлов.
 *
 * Вызывается воркером для каждого сообщения из очереди.
 */
class FileProcessor
{
    public const STATUS_PENDING    = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_DONE       = 'done';
    public const STATUS_ERROR      = 'error';

    /**
     * Основной метод обработки файла.
     *
     * @param int $fileId  ID записи в таблице digitmind_filequeue
     * @return bool        true — обработка завершена успешно
     */
    public static function processFile(int $fileId): bool
    {
        FileQueueTable::updateStatus($fileId, self::STATUS_PROCESSING);

        try {
            $fileData = FileQueueTable::getRowById($fileId);

            if (!$fileData) {
                throw new \RuntimeException("Запись с ID={$fileId} не найдена в БД.");
            }

            $absolutePath = self::getAbsolutePath($fileData['FILE_PATH']);

            if (!file_exists($absolutePath)) {
                throw new \RuntimeException("Файл не найден на диске: {$absolutePath}");
            }

            $result = self::analyze($absolutePath, $fileData);

            FileQueueTable::updateStatus($fileId, self::STATUS_DONE, null, $result);
            self::log("Файл ID={$fileId} успешно обработан.");

            return true;
        } catch (\Throwable $e) {
            FileQueueTable::updateStatus($fileId, self::STATUS_ERROR, $e->getMessage());
            self::log("Ошибка обработки файла ID={$fileId}: " . $e->getMessage(), true);

            return false;
        }
    }

    // -------------------------------------------------------------------------
    // Анализ содержимого файла
    // -------------------------------------------------------------------------

    /**
     * Проводит анализ файла и возвращает строку с результатами.
     * Здесь можно добавить любую бизнес-логику обработки.
     */
    private static function analyze(string $absolutePath, array $fileData): string
    {
        $lines = [];

        $lines[] = 'MD5: ' . md5_file($absolutePath);
        $lines[] = 'Размер: ' . self::formatBytes((int)filesize($absolutePath));

        $mime = (string)($fileData['MIME_TYPE'] ?? '');

        if (str_starts_with($mime, 'text/') || in_array($mime, ['application/json', 'application/xml'], true)) {
            $content   = file_get_contents($absolutePath);
            $lineCount = substr_count($content, "\n") + 1;
            $wordCount = str_word_count(strip_tags($content));
            $lines[]   = "Строк: {$lineCount}, слов: {$wordCount}";
        }

        if (str_starts_with($mime, 'image/')) {
            $imageInfo = @getimagesize($absolutePath);
            if ($imageInfo) {
                $lines[] = "Размеры: {$imageInfo[0]}×{$imageInfo[1]} px";
                $lines[] = 'Тип: ' . $imageInfo['mime'];
            }
        }

        if (in_array($mime, ['application/zip', 'application/x-zip-compressed'], true)) {
            if (extension_loaded('zip')) {
                $zip = new \ZipArchive();
                if ($zip->open($absolutePath) === true) {
                    $lines[] = "Файлов в архиве: {$zip->numFiles}";
                    $zip->close();
                }
            }
        }

        return implode('; ', $lines);
    }

    // -------------------------------------------------------------------------
    // Утилиты
    // -------------------------------------------------------------------------

    public static function getAbsolutePath(string $relPath): string
    {
        return rtrim(\Bitrix\Main\Application::getDocumentRoot(), '/') . '/' . ltrim($relPath, '/');
    }

    private static function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ'];
        $pow   = $bytes > 0 ? (int)floor(log($bytes, 1024)) : 0;
        $pow   = min($pow, count($units) - 1);
        return round($bytes / (1024 ** $pow), $precision) . ' ' . $units[$pow];
    }

    private static function log(string $message, bool $isError = false): void
    {
        $line = '[' . date('Y-m-d H:i:s') . '] ' . ($isError ? '[ERROR] ' : '') . $message . PHP_EOL;

        if (PHP_SAPI === 'cli') {
            $isError ? fwrite(STDERR, $line) : fwrite(STDOUT, $line);
        }

        \Bitrix\Main\Diag\Debug::writeToFile(
            $message,
            'FILE_PROCESSOR',
            '/upload/digitmind.filequeue/processor.log'
        );
    }
}


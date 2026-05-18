<?php

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Application;

Loc::loadMessages(__FILE__);

/**
 * Установщик/деинсталлятор модуля digitmind.filequeue.
 *
 * При установке:
 *   — создаёт таблицу БД
 *   — копирует файлы из install/files/ в корень сайта
 *   — создаёт директорию upload/digitmind.filequeue/
 *
 * При удалении:
 *   — удаляет таблицу БД
 *   — удаляет скопированные файлы
 *   — удаляет директорию upload/digitmind.filequeue/ со всем содержимым
 */
class digitmind_filequeue extends CModule
{
    public $MODULE_ID          = 'digitmind.filequeue';
    public $MODULE_VERSION     = '';
    public $MODULE_VERSION_DATE = '';
    public $MODULE_NAME        = '';
    public $MODULE_DESCRIPTION = '';
    public $PARTNER_NAME       = 'DigitMind';
    public $PARTNER_URI        = 'https://digitmind.org';

    public function __construct()
    {
        $arModuleVersion = [];
        include __DIR__ . '/version.php';

        $this->MODULE_VERSION      = $arModuleVersion['VERSION']      ?? '1.0.0';
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'] ?? '';
        $this->MODULE_NAME         = 'File Queue — загрузка и асинхронная обработка файлов';
        $this->MODULE_DESCRIPTION  = 'Веб-сервис загрузки файлов с асинхронной обработкой через RabbitMQ';
    }

    // -------------------------------------------------------------------------
    // Установка
    // -------------------------------------------------------------------------

    public function DoInstall(): bool
    {
        global $APPLICATION;

        if (!$this->InstallDB()) {
            return false;
        }

        $this->InstallFiles();

        // Создать директорию для загружаемых файлов
        $uploadDir = Application::getDocumentRoot() . '/upload/digitmind.filequeue/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        ModuleManager::registerModule($this->MODULE_ID);

        $APPLICATION->ThrowException('');
        return true;
    }

    /** Создание таблиц БД */
    public function InstallDB(): bool
    {
        global $DB;

        $sqlFile = __DIR__ . '/db/mysql/install.sql';

        if (!file_exists($sqlFile)) {
            return false;
        }

        $DB->RunSQLBatch($sqlFile);
        return true;
    }

    /** Копирование файлов модуля в корень сайта */
    public function InstallFiles(): bool
    {
        CopyDirFiles(
            __DIR__ . '/files',
            Application::getDocumentRoot(),
            true,  // rewrite existing
            true   // recursive
        );
        return true;
    }

    // -------------------------------------------------------------------------
    // Удаление
    // -------------------------------------------------------------------------

    public function DoUninstall(): bool
    {
        global $APPLICATION;

        $this->UnInstallFiles();
        $this->UnInstallDB();

        ModuleManager::unRegisterModule($this->MODULE_ID);

        $APPLICATION->ThrowException('');
        return true;
    }

    /** Удаление таблиц БД */
    public function UnInstallDB(): bool
    {
        global $DB;

        $sqlFile = __DIR__ . '/db/mysql/uninstall.sql';

        if (!file_exists($sqlFile)) {
            return false;
        }

        $DB->RunSQLBatch($sqlFile);
        return true;
    }

    /** Удаление скопированных файлов, загруженных файлов и директорий */
    public function UnInstallFiles(): bool
    {
        $docRoot = Application::getDocumentRoot();

        // Страницы сервиса — рекурсивное удаление
        $this->deleteDir($docRoot . '/filequeue/');

        // CLI-скрипты (init.php не трогаем — он общий для проекта)
        @unlink($docRoot . '/local/php_interface/cli/filequeue_worker.php');
        @unlink($docRoot . '/local/php_interface/cli/filequeue_requeue.php');
        @unlink($docRoot . '/local/php_interface/cli/supervisor.conf');

        // Удалить директорию с загруженными файлами
        $this->deleteDir($docRoot . '/upload/digitmind.filequeue/');

        return true;
    }

    /**
     * Рекурсивно удаляет директорию со всем содержимым.
     * Использует RecursiveIteratorIterator для максимальной надёжности.
     */
    private function deleteDir(string $dir): void
    {
        $dir = rtrim($dir, '/\\');

        if (!is_dir($dir)) {
            return;
        }

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isDir() && !$item->isLink()) {
                    @rmdir($item->getRealPath());
                } else {
                    @unlink($item->getRealPath());
                }
            }
        } catch (\Throwable $e) {
            // Продолжаем удаление даже при ошибке итерации
        }

        @rmdir($dir);
    }
}

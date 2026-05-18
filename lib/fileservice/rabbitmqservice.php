<?php

namespace DigitMind\Filequeue;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Diag\Debug;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Сервис взаимодействия с RabbitMQ.
 *
 * Конфигурация читается в следующем порядке приоритета:
 *   1. .settings.php в корне модуля
 *   2. Настройки модуля в административной панели (Option::get)
 *   3. Значения по умолчанию
 */
class RabbitMQService
{
    /** Имя очереди в RabbitMQ */
    public const QUEUE_NAME = 'digitmind_file_processing';

    /** ID модуля для хранения настроек */
    private const MODULE_ID = 'digitmind.filequeue';

    /** Путь к лог-файлу (относительно DOCUMENT_ROOT) */
    private const LOG_FILE = '/upload/digitmind.filequeue/rabbitmq_errors.log';

    private static ?AMQPStreamConnection $connection = null;
    private static $channel = null;

    /** Последняя ошибка публикации (для отображения в UI) */
    public static string $lastError = '';

    // -------------------------------------------------------------------------
    // Настройки подключения
    // -------------------------------------------------------------------------

    /**
     * Читает параметры подключения.
     * Приоритет: .settings.php модуля → настройки модуля в adminpanel → дефолты.
     */
    private static function getConfig(): array
    {
        // 1. Читаем .settings.php из корня модуля
        $settingsFile = __DIR__ . '/../../.settings.php';
        $cfg = [];
        if (file_exists($settingsFile)) {
            $settings = require $settingsFile;
            $cfg = $settings['rabbitmq'] ?? [];
        }

        // 2. Для каждого параметра: .settings.php → module option → default
        return [
            'host'     => $cfg['host']     ?? Option::get(self::MODULE_ID, 'rabbitmq_host',     'localhost'),
            'port'     => (int)($cfg['port']     ?? Option::get(self::MODULE_ID, 'rabbitmq_port',     '5672')),
            'user'     => $cfg['user']     ?? Option::get(self::MODULE_ID, 'rabbitmq_user',     'guest'),
            'password' => $cfg['password'] ?? Option::get(self::MODULE_ID, 'rabbitmq_password', 'guest'),
            'vhost'    => $cfg['vhost']    ?? Option::get(self::MODULE_ID, 'rabbitmq_vhost',    '/'),
            'timeout'  => (int)($cfg['timeout']  ?? Option::get(self::MODULE_ID, 'rabbitmq_timeout', '10')),
        ];
    }

    // -------------------------------------------------------------------------
    // Управление соединением
    // -------------------------------------------------------------------------

    /** Возвращает (или создаёт) соединение с RabbitMQ. */
    public static function getConnection(): AMQPStreamConnection
    {
        if (self::$connection === null || !self::$connection->isConnected()) {
            $cfg = self::getConfig();

            self::$connection = new AMQPStreamConnection(
                $cfg['host'],
                $cfg['port'],
                $cfg['user'],
                $cfg['password'],
                $cfg['vhost'],
                false,
                'AMQPLAIN',
                null,
                'en_US',
                $cfg['timeout']
            );
        }

        return self::$connection;
    }

    /**
     * Возвращает (или создаёт) канал и объявляет очередь.
     * Очередь durable — сообщения сохраняются при перезапуске брокера.
     */
    public static function getChannel(): \PhpAmqpLib\Channel\AMQPChannel
    {
        if (self::$channel === null) {
            self::$channel = self::getConnection()->channel();

            self::$channel->queue_declare(
                self::QUEUE_NAME,
                false, // passive
                true,  // durable
                false, // exclusive
                false  // auto_delete
            );
        }

        return self::$channel;
    }

    // -------------------------------------------------------------------------
    // Публикация задачи
    // -------------------------------------------------------------------------

    /**
     * Отправляет задачу обработки файла в очередь RabbitMQ.
     *
     * @param int $fileId  ID записи в таблице digitmind_filequeue
     * @return bool        true — задача поставлена успешно
     */
    public static function publishTask(int $fileId): bool
    {
        try {
            $channel = self::getChannel();

            $body = json_encode([
                'file_id'   => $fileId,
                'queued_at' => date('Y-m-d H:i:s'),
            ], JSON_THROW_ON_ERROR);

            $message = new AMQPMessage($body, [
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'content_type'  => 'application/json',
            ]);

            $channel->basic_publish($message, '', self::QUEUE_NAME);

            return true;
        } catch (\Throwable $e) {
            self::$lastError = $e->getMessage();
            self::logError('publishTask', $e);
            return false;
        }
    }

    // -------------------------------------------------------------------------
    // Потребление сообщений (воркер)
    // -------------------------------------------------------------------------

    /**
     * Запускает цикл потребления сообщений из очереди.
     * Один воркер обрабатывает по одному сообщению за раз (QoS prefetch = 1).
     *
     * @param callable $callback  function(AMQPMessage $message): void
     */
    public static function consume(callable $callback): void
    {
        $channel = self::getChannel();

        $channel->basic_qos(null, 1, null);

        $channel->basic_consume(
            self::QUEUE_NAME,
            '',    // consumer_tag
            false, // no_local
            false, // no_ack (ручное подтверждение)
            false, // exclusive
            false, // no_wait
            $callback
        );

        echo "[*] Ожидание сообщений. Для выхода нажмите CTRL+C\n";

        while ($channel->is_consuming()) {
            $channel->wait();
        }
    }

    // -------------------------------------------------------------------------
    // Закрытие ресурсов
    // -------------------------------------------------------------------------

    /** Закрывает канал и соединение. */
    public static function close(): void
    {
        try {
            if (self::$channel !== null) {
                self::$channel->close();
                self::$channel = null;
            }
            if (self::$connection !== null) {
                self::$connection->close();
                self::$connection = null;
            }
        } catch (\Throwable $e) {
            self::logError('close', $e);
        }
    }

    // -------------------------------------------------------------------------
    // Вспомогательные методы
    // -------------------------------------------------------------------------

    private static function logError(string $context, \Throwable $e): void
    {
        $message = sprintf(
            "[%s] RabbitMQ error in %s: %s\n  File: %s:%d\n",
            date('Y-m-d H:i:s'),
            $context,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        );

        Debug::writeToFile($message, 'RABBITMQ_ERROR', self::LOG_FILE);

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $message);
        }
    }
}


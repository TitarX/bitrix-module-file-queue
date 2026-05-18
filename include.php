<?php
/**
 * Точка входа модуля — подключается при Loader::includeModule('digitmind.filequeue').
 *
 * Классы модуля регистрируются через Loader::registerAutoloadClasses (механизм Битрикс).
 * Сторонние библиотеки (php-amqplib, phpseclib, paragonie) загружаются через
 * собственный PSR-4 автозагрузчик из lib/.
 */
defined('B_PROLOG_INCLUDED') || die();

use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;

// Регистрируем классы модуля через механизм автозагрузки Битрикс
try {
    Loader::registerAutoloadClasses(
        'digitmind.filequeue',
        [
            'DigitMind\Filequeue\FileQueueTable'  => 'lib/fileservice/filequeuetable.php',
            'DigitMind\Filequeue\RabbitMQService' => 'lib/fileservice/rabbitmqservice.php',
            'DigitMind\Filequeue\FileProcessor'   => 'lib/fileservice/fileprocessor.php',
        ]
    );
} catch (LoaderException $e) {
    // Регистрация классов не должна прерывать работу
}

// ── PSR-4 автозагрузчик для сторонних библиотек из lib/ ──────────────────────
(static function (): void {
    $libDir = __DIR__ . '/lib';

    // phpseclib bootstrap (проверка совместимости mbstring)
    $bootstrap = $libDir . '/phpseclib3/bootstrap.php';
    if (file_exists($bootstrap)) {
        require_once $bootstrap;
    }

    // PSR-4 карта пространств имён → директории
    $psr4 = [
        'PhpAmqpLib\\'             => $libDir . '/PhpAmqpLib/',
        'phpseclib3\\'             => $libDir . '/phpseclib3/',
        'ParagonIE\\ConstantTime\\' => $libDir . '/ParagonIE/ConstantTime/',
    ];

    spl_autoload_register(static function (string $class) use ($psr4): void {
        foreach ($psr4 as $prefix => $dir) {
            $prefixLen = strlen($prefix);
            if (strncmp($class, $prefix, $prefixLen) !== 0) {
                continue;
            }
            $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, $prefixLen));
            $file     = $dir . $relative . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
            return;
        }
    });
})();

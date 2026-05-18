# digitmind.filequeue

Модуль для 1С-Битрикс (D7): загрузка файлов с асинхронной обработкой через RabbitMQ.

## Скриншоты

[Загрузка файла](https://skr.sh/sbZPx9IUxB3)

[Список загруженных файлов](https://skr.sh/sbZzOXLmBel)

## Возможности

- Загрузка файлов через веб-интерфейс
- Сохранение данных о файлах в БД через ORM Битрикс D7
- Асинхронная обработка файлов через очередь RabbitMQ
- Статусы обработки: `pending → processing → done / error`
- Удаление файлов из списка

## Требования

- 1С-Битрикс CMS (редакция с поддержкой D7)
- PHP ≥ 8.4
- RabbitMQ

## Установка

### 1. Настроить подключение к RabbitMQ

Скопировать файл конфигурации и заполнить своими значениями:

```bash
cp local/modules/digitmind.filequeue/.settings.php.example \
   local/modules/digitmind.filequeue/.settings.php
```

Содержимое `.settings.php`:

```php
return [
    'rabbitmq' => [
        'host'     => 'localhost',
        'port'     => 5672,
        'user'     => 'your_user',
        'password' => 'your_password',
        'vhost'    => '/',
        'timeout'  => 10,
    ],
];
```

> Параметры можно также задать в административной панели:  
> **Настройки → Настройки продукта → Настройки модулей → File Queue**.  
> Приоритет: `.settings.php` > настройки adminpanel > значения по умолчанию.

### 2. Установить модуль в Битрикс

В административной панели перейти в раздел модулей и установить `digitmind.filequeue`.

При установке автоматически:
- создаётся таблица `digitmind_filequeue` в БД
- копируются страницы сервиса в `/filequeue/`
- копируются CLI-скрипты в `local/php_interface/cli/`
- создаётся директория `upload/digitmind.filequeue/`

### 3. Запустить воркер

```bash
php local/php_interface/cli/filequeue_worker.php
```

Для автоматического запуска используйте **Supervisor**:

```bash
cp local/php_interface/cli/supervisor.conf /etc/supervisor/conf.d/digitmind_filequeue.conf
supervisorctl reread && supervisorctl update
supervisorctl start digitmind_filequeue_worker:*
```

## Страницы сервиса

| URL | Описание |
|-----|----------|
| `/filequeue/` | Главная страница |
| `/filequeue/upload/` | Загрузка файла |
| `/filequeue/list/` | Список файлов с фильтрацией и удалением |
| `/filequeue/download/?id=N` | Скачивание файла |

## Структура модуля

```
digitmind.filequeue/
├── .settings.php.example       # Шаблон конфигурации RabbitMQ
├── include.php                 # Точка входа модуля, автозагрузка классов
├── options.php                 # Настройки в админ-панели
├── install/
│   ├── index.php               # Установщик / деинсталлятор
│   ├── version.php
│   ├── db/mysql/
│   │   ├── install.sql
│   │   └── uninstall.sql
│   └── files/                  # Файлы, копируемые при установке
│       ├── filequeue/          # Страницы сервиса
│       └── local/php_interface/cli/   # CLI-скрипты воркера
└── lib/
    ├── fileservice/
    │   ├── filequeuetable.php  # ORM DataManager (таблица digitmind_filequeue)
    │   ├── rabbitmqservice.php # Клиент RabbitMQ
    │   └── fileprocessor.php  # Логика обработки файлов
    ├── PhpAmqpLib/             # Библиотека php-amqplib
    ├── phpseclib3/             # Библиотека phpseclib
    └── ParagonIE/              # Библиотека paragonie/constant_time_encoding
```

## Воркер

Воркер — долгоживущий процесс, который слушает очередь RabbitMQ и обрабатывает файлы:

```bash
php local/php_interface/cli/filequeue_worker.php
```

Если файлы остались в статусе `pending` (например, после сбоя брокера):

```bash
# Посмотреть список
php local/php_interface/cli/filequeue_requeue.php --dry-run

# Повторно поставить в очередь
php local/php_interface/cli/filequeue_requeue.php
```

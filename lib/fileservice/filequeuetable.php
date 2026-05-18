<?php

namespace DigitMind\Filequeue;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Data\UpdateResult;
use Bitrix\Main\ORM\Event;
use Bitrix\Main\ORM\EventResult;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\ORM\Fields\DateTimeField;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;
use Bitrix\Main\Type\DateTime;

/**
 * ORM-таблица очереди файлов.
 *
 * Таблица: digitmind_filequeue
 *
 * Возможные значения поля STATUS:
 *   pending    — ожидает обработки
 *   processing — обрабатывается воркером
 *   done       — обработан успешно
 *   error      — завершён с ошибкой
 */
class FileQueueTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'digitmind_filequeue';
    }

    public static function getMap(): array
    {
        return [
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            (new StringField('FILE_NAME'))
                ->configureRequired(true)
                ->configureTitle('Оригинальное имя файла')
                ->addValidator(new LengthValidator(1, 255)),

            (new StringField('FILE_PATH'))
                ->configureRequired(true)
                ->configureTitle('Путь к файлу')
                ->addValidator(new LengthValidator(1, 512)),

            (new IntegerField('FILE_SIZE'))
                ->configureTitle('Размер файла (байт)')
                ->configureDefaultValue(0),

            (new StringField('MIME_TYPE'))
                ->configureTitle('MIME-тип')
                ->addValidator(new LengthValidator(null, 100)),

            (new StringField('STATUS'))
                ->configureRequired(true)
                ->configureTitle('Статус обработки')
                ->configureDefaultValue(FileProcessor::STATUS_PENDING)
                ->addValidator(new LengthValidator(1, 20)),

            (new TextField('ERROR_MESSAGE'))
                ->configureTitle('Сообщение об ошибке'),

            (new TextField('RESULT'))
                ->configureTitle('Результат обработки'),

            (new DateTimeField('CREATED_AT'))
                ->configureTitle('Дата создания'),

            (new DateTimeField('UPDATED_AT'))
                ->configureTitle('Дата обновления'),

            (new IntegerField('USER_ID'))
                ->configureTitle('ID пользователя')
                ->configureDefaultValue(0),
        ];
    }

    // -------------------------------------------------------------------------
    // ORM-события (auto-timestamps)
    // -------------------------------------------------------------------------

    public static function onBeforeAdd(Event $event)
    {
        $result = new EventResult();
        $now    = new DateTime();
        $result->modifyFields([
            'CREATED_AT' => $now,
            'UPDATED_AT' => $now,
        ]);
        return $result;
    }

    public static function onBeforeUpdate(Event $event)
    {
        $result = new EventResult();
        $result->modifyFields([
            'UPDATED_AT' => new DateTime(),
        ]);
        return $result;
    }

    // -------------------------------------------------------------------------
    // Вспомогательные методы
    // -------------------------------------------------------------------------

    /** Возвращает список с сортировкой по умолчанию (CREATED_AT DESC). */
    public static function getList(array $parameters = [])
    {
        if (!isset($parameters['order'])) {
            $parameters['order'] = ['CREATED_AT' => 'DESC'];
        }
        if (!isset($parameters['select'])) {
            $parameters['select'] = ['*'];
        }
        return parent::getList($parameters);
    }

    /** Обновляет статус файла и опционально — сообщение об ошибке / результат. */
    public static function updateStatus(
        int $id,
        string $status,
        ?string $error = null,
        ?string $result = null
    ): UpdateResult {
        $fields = ['STATUS' => $status];

        if ($error !== null) {
            $fields['ERROR_MESSAGE'] = $error;
        }
        if ($result !== null) {
            $fields['RESULT'] = $result;
        }

        return static::update($id, $fields);
    }
}


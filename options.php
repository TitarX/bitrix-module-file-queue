<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

/** @var CMain $APPLICATION */
global $APPLICATION;

$moduleId = 'digitmind.filequeue';

if (!Loader::includeModule($moduleId)) {
    ShowError('Модуль не установлен.');
    return;
}

// Сохранение настроек
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    check_bitrix_sessid() || die('Неверный sessid');

    $fields = [
        'rabbitmq_host',
        'rabbitmq_port',
        'rabbitmq_user',
        'rabbitmq_password',
        'rabbitmq_vhost',
        'rabbitmq_timeout',
    ];

    foreach ($fields as $key) {
        Option::set($moduleId, $key, trim($_POST[$key] ?? ''));
    }

    LocalRedirect($APPLICATION->GetCurPage() . '?mid=' . $moduleId . '&lang=' . LANGUAGE_ID . '&saved=Y');
}

$opt   = static fn(string $key, string $default) => htmlspecialchars(Option::get($moduleId, $key, $default));
$saved = !empty($_GET['saved']);
?>
<?php if ($saved): ?>
    <div class="adm-info-message-wrap">
        <div class="adm-info-message">Настройки сохранены.</div>
    </div>
<?php endif; ?>

<form method="post" action="<?= $APPLICATION->GetCurPage() ?>?mid=<?= $moduleId ?>&amp;lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>

    <table class="edit-table">
        <tr class="heading">
            <td colspan="2">Подключение к RabbitMQ</td>
        </tr>
        <tr>
            <td class="fieldNameLeft" style="width:200px">Хост</td>
            <td class="fieldEditCell">
                <input type="text" name="rabbitmq_host" value="<?= $opt('rabbitmq_host', 'localhost') ?>" size="40">
            </td>
        </tr>
        <tr>
            <td class="fieldNameLeft">Порт</td>
            <td class="fieldEditCell">
                <input type="number" name="rabbitmq_port" value="<?= $opt('rabbitmq_port', '5672') ?>" size="10">
            </td>
        </tr>
        <tr>
            <td class="fieldNameLeft">Пользователь</td>
            <td class="fieldEditCell">
                <input type="text" name="rabbitmq_user" value="<?= $opt('rabbitmq_user', 'guest') ?>" size="30">
            </td>
        </tr>
        <tr>
            <td class="fieldNameLeft">Пароль</td>
            <td class="fieldEditCell">
                <input type="password" name="rabbitmq_password" value="<?= $opt('rabbitmq_password', '') ?>" size="30">
                <small style="color:#888">Рекомендуется хранить в .settings.php модуля</small>
            </td>
        </tr>
        <tr>
            <td class="fieldNameLeft">Virtual Host</td>
            <td class="fieldEditCell">
                <input type="text" name="rabbitmq_vhost" value="<?= $opt('rabbitmq_vhost', '/') ?>" size="10">
            </td>
        </tr>
        <tr>
            <td class="fieldNameLeft">Таймаут (сек)</td>
            <td class="fieldEditCell">
                <input type="number" name="rabbitmq_timeout" value="<?= $opt('rabbitmq_timeout', '10') ?>" size="5">
            </td>
        </tr>
    </table>

    <br>
    <input type="submit" name="save" value="Сохранить" class="adm-btn-save">
</form>


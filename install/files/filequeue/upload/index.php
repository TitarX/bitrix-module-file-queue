<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use DigitMind\Filequeue\FileQueueTable;
use DigitMind\Filequeue\FileProcessor;
use DigitMind\Filequeue\RabbitMQService;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

/** @var CUser $USER */
global $USER;

if (!Loader::includeModule('digitmind.filequeue')) {
    ShowError('Модуль digitmind.filequeue не установлен.');
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php';
    die();
}

$errors     = [];
$success    = false;
$uploadedId = null;

// ─── Обработка POST ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) {

    $uploadedFile = $_FILES['upload_file'] ?? null;

    if (!$uploadedFile || !isset($uploadedFile['error'])) {
        $errors[] = 'Файл не был передан.';
    } elseif ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE   => 'Файл превышает upload_max_filesize в php.ini.',
            UPLOAD_ERR_FORM_SIZE  => 'Файл превышает MAX_FILE_SIZE в форме.',
            UPLOAD_ERR_PARTIAL    => 'Файл загружен частично.',
            UPLOAD_ERR_NO_FILE    => 'Файл не выбран.',
            UPLOAD_ERR_NO_TMP_DIR => 'Отсутствует временная директория.',
            UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск.',
            UPLOAD_ERR_EXTENSION  => 'Расширение PHP остановило загрузку.',
        ];
        $errors[] = $errorMessages[$uploadedFile['error']] ?? 'Ошибка загрузки (код ' . $uploadedFile['error'] . ').';
    } else {
        $maxSize = 50 * 1024 * 1024; // 50 МБ
        if ($uploadedFile['size'] > $maxSize) {
            $errors[] = 'Размер файла превышает допустимый максимум (50 МБ).';
        } else {
            $dateDir     = date('Y/m/d');
            $uploadDir   = '/upload/digitmind.filequeue/' . $dateDir . '/';
            $absoluteDir = Application::getDocumentRoot() . $uploadDir;

            if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
                $errors[] = "Не удалось создать директорию: {$absoluteDir}";
            } else {
                $originalName = $uploadedFile['name'];
                $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                $safeExt      = preg_replace('/[^a-z0-9]/', '', $extension);
                $storedName   = uniqid('file_', true) . ($safeExt ? '.' . $safeExt : '');
                $filePath     = $uploadDir . $storedName;
                $absolutePath = $absoluteDir . $storedName;

                if (!move_uploaded_file($uploadedFile['tmp_name'], $absolutePath)) {
                    $errors[] = 'Не удалось переместить загруженный файл. Проверьте права доступа.';
                } else {
                    $addResult = FileQueueTable::add([
                        'FILE_NAME' => $originalName,
                        'FILE_PATH' => $filePath,
                        'FILE_SIZE' => (int)$uploadedFile['size'],
                        'MIME_TYPE' => $uploadedFile['type'],
                        'STATUS'    => FileProcessor::STATUS_PENDING,
                        'USER_ID'   => $USER->IsAuthorized() ? (int)$USER->GetID() : 0,
                    ]);

                    if (!$addResult->isSuccess()) {
                        @unlink($absolutePath);
                        $errors = $addResult->getErrorMessages();
                    } else {
                        $uploadedId = $addResult->getId();

                        if (!RabbitMQService::publishTask($uploadedId)) {
                            $errors[] = 'Файл сохранён, однако не удалось поставить задачу в очередь RabbitMQ.'
                                . (RabbitMQService::$lastError
                                    ? ' Причина: ' . htmlspecialchars(RabbitMQService::$lastError)
                                    : '');
                        } else {
                            $success = true;
                        }
                    }
                }
            }
        }
    }
}

// ─── HTML ─────────────────────────────────────────────────────────────────────
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';
$APPLICATION->SetTitle('Загрузка файла');
?>

<div style="max-width:680px; margin:30px auto; font-family:Arial,sans-serif">

    <h1 style="font-size:22px; margin-bottom:20px">Загрузка файла</h1>

    <?php if ($success): ?>
        <div style="background:#d4edda; border:1px solid #c3e6cb; border-radius:4px; padding:14px 18px; margin-bottom:20px; color:#155724">
            <strong>✔ Файл успешно загружен</strong> (ID: <?= (int)$uploadedId ?>).
            Задача на обработку поставлена в очередь.<br>
            <a href="/filequeue/list/" style="color:#155724; text-decoration:underline">Перейти к списку файлов →</a>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div style="background:#f8d7da; border:1px solid #f5c6cb; border-radius:4px; padding:14px 18px; margin-bottom:20px; color:#721c24">
            <strong>Ошибка:</strong><br>
            <?php foreach ($errors as $err): ?>
                <?= htmlspecialchars($err) ?><br>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data"
          style="background:#f9f9f9; border:1px solid #ddd; border-radius:6px; padding:24px">

        <?= bitrix_sessid_post() ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= 50 * 1024 * 1024 ?>">

        <div style="margin-bottom:18px">
            <label style="display:block; font-weight:bold; margin-bottom:6px" for="upload_file">
                Выберите файл для загрузки
            </label>
            <input type="file" id="upload_file" name="upload_file" required
                   style="display:block; width:100%; padding:8px; border:1px solid #ccc; border-radius:4px; background:#fff; font-size:14px">
            <small style="color:#888; margin-top:4px; display:block">Максимальный размер: 50 МБ</small>
        </div>

        <button type="submit"
                style="background:#007bff; color:#fff; border:none; padding:10px 28px;
                       border-radius:4px; font-size:15px; cursor:pointer">
            Загрузить и поставить в очередь
        </button>

        <a href="/filequeue/list/"
           style="display:inline-block; margin-left:16px; color:#007bff; font-size:14px">
            Список загруженных файлов
        </a>
    </form>

    <div style="margin-top:30px; font-size:13px; color:#555; line-height:1.7">
        <strong>Схема работы:</strong>
        <ol style="margin:8px 0 0 20px; padding:0">
            <li>Файл сохраняется на диск и в базу данных (статус: <em>pending</em>).</li>
            <li>В очередь RabbitMQ отправляется сообщение с ID файла.</li>
            <li>Воркер принимает сообщение, устанавливает статус <em>processing</em> и обрабатывает файл.</li>
            <li>По завершении статус меняется на <em>done</em> (или <em>error</em>).</li>
        </ol>
    </div>
</div>

<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'; ?>


<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';
$APPLICATION->SetTitle('Сервис загрузки файлов');
?>

<div style="max-width:480px; margin:60px auto; font-family:Arial,sans-serif; text-align:center">
    <h1 style="font-size:24px; margin-bottom:10px">Сервис загрузки файлов</h1>
    <p style="color:#666; margin-bottom:40px">
        Загружайте файлы и отслеживайте статус их асинхронной обработки.
    </p>

    <div style="display:flex; flex-direction:column; gap:16px">
        <a href="/filequeue/upload/"
           style="display:block; padding:16px 24px; background:#007bff; color:#fff;
                  border-radius:6px; text-decoration:none; font-size:16px">
            ↑ Загрузить файл
        </a>
        <a href="/filequeue/list/"
           style="display:block; padding:16px 24px; background:#fff; color:#007bff;
                  border:2px solid #007bff; border-radius:6px; text-decoration:none; font-size:16px">
            ☰ Список загруженных файлов
        </a>
    </div>
</div>

<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'; ?>


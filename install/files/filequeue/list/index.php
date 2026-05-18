<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use DigitMind\Filequeue\FileQueueTable;
use DigitMind\Filequeue\FileProcessor;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

if (!Loader::includeModule('digitmind.filequeue')) {
    ShowError('Модуль digitmind.filequeue не установлен.');
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php';
    die();
}

// ─── Удаление файла ───────────────────────────────────────────────────────────
$deleteMessage = '';
$deleteError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete' && check_bitrix_sessid()) {
    $deleteId = (int)($_POST['id'] ?? 0);
    if ($deleteId > 0) {
        $record = FileQueueTable::getById($deleteId)->fetch();
        if ($record) {
            // Удалить физический файл
            $filePath = Application::getDocumentRoot() . $record['FILE_PATH'];
            if (is_file($filePath)) {
                @unlink($filePath);
            }
            // Удалить запись из БД
            $delResult = FileQueueTable::delete($deleteId);
            if ($delResult->isSuccess()) {
                $deleteMessage = 'Файл #' . $deleteId . ' удалён.';
            } else {
                $deleteError = 'Не удалось удалить запись из БД: ' . implode(', ', $delResult->getErrorMessages());
            }
        } else {
            $deleteError = 'Запись с ID ' . $deleteId . ' не найдена.';
        }
    }
}

// ─── Пагинация и фильтрация ───────────────────────────────────────────────────
$pageSize    = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset      = ($currentPage - 1) * $pageSize;

$allowedStatuses = [
    FileProcessor::STATUS_PENDING,
    FileProcessor::STATUS_PROCESSING,
    FileProcessor::STATUS_DONE,
    FileProcessor::STATUS_ERROR,
];

$filterStatus = (isset($_GET['status']) && in_array($_GET['status'], $allowedStatuses, true))
    ? $_GET['status']
    : '';

$queryParams = [
    'order'  => ['CREATED_AT' => 'DESC'],
    'select' => ['ID', 'FILE_NAME', 'FILE_PATH', 'FILE_SIZE', 'MIME_TYPE', 'STATUS', 'RESULT', 'ERROR_MESSAGE', 'CREATED_AT'],
    'offset' => $offset,
    'limit'  => $pageSize,
];

if ($filterStatus !== '') {
    $queryParams['filter'] = ['=STATUS' => $filterStatus];
}

$dbResult   = FileQueueTable::getList($queryParams);
$totalCount = FileQueueTable::getCount($filterStatus !== '' ? ['=STATUS' => $filterStatus] : []);
$totalPages = max(1, (int)ceil($totalCount / $pageSize));

// ─── Метки статусов ───────────────────────────────────────────────────────────
$statusLabels = [
    FileProcessor::STATUS_PENDING    => ['label' => 'Ожидает',    'color' => '#6c757d'],
    FileProcessor::STATUS_PROCESSING => ['label' => 'Обработка',  'color' => '#fd7e14'],
    FileProcessor::STATUS_DONE       => ['label' => 'Готов',      'color' => '#28a745'],
    FileProcessor::STATUS_ERROR      => ['label' => 'Ошибка',     'color' => '#dc3545'],
];

$rows = [];
while ($row = $dbResult->fetch()) {
    $rows[] = $row;
}

// ─── HTML ─────────────────────────────────────────────────────────────────────
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';
$APPLICATION->SetTitle('Список загруженных файлов');

function fqBuildQuery(array $overrides = []): string
{
    $params = array_merge(
        array_filter(['page' => (string)max(1, (int)($_GET['page'] ?? 1)), 'status' => $_GET['status'] ?? '']),
        $overrides
    );
    $params = array_filter($params, static fn($v) => $v !== '');
    return $params ? '?' . http_build_query($params) : '';
}

function fqFormatBytes(int $bytes, int $precision = 1): string
{
    $units = ['Б', 'КБ', 'МБ', 'ГБ'];
    $pow   = $bytes > 0 ? (int)floor(log($bytes, 1024)) : 0;
    $pow   = min($pow, count($units) - 1);
    return round($bytes / 1024 ** $pow, $precision) . ' ' . $units[$pow];
}
?>

<style>
    .fq-table { width:100%; border-collapse:collapse; font-size:14px; font-family:Arial,sans-serif }
    .fq-table th, .fq-table td { padding:10px 12px; border:1px solid #dee2e6; text-align:left; vertical-align:top }
    .fq-table th { background:#f8f9fa; font-weight:bold; color:#495057 }
    .fq-table tr:hover td { background:#f5f5f5 }
    .fq-badge { display:inline-block; padding:2px 8px; border-radius:12px; color:#fff; font-size:12px; font-weight:bold }
    .fq-filter a { margin-right:8px; padding:4px 12px; border-radius:4px; border:1px solid #ccc;
                   text-decoration:none; color:#333; font-size:13px }
    .fq-filter a.active { background:#007bff; border-color:#007bff; color:#fff }
    .fq-pagination a, .fq-pagination span { margin:0 3px; padding:4px 10px; border:1px solid #ccc;
                                             border-radius:4px; text-decoration:none; color:#333; font-size:13px }
    .fq-pagination span.current { background:#007bff; border-color:#007bff; color:#fff }
    .fq-result { font-size:12px; color:#555; max-width:280px; word-break:break-word }
    .fq-error  { font-size:12px; color:#dc3545; max-width:280px; word-break:break-word }
    .fq-btn-delete { background:none; border:none; color:#dc3545; font-size:13px; cursor:pointer;
                     padding:0; text-decoration:underline }
    .fq-btn-delete:hover { color:#a71d2a }
</style>

<div style="max-width:1200px; margin:30px auto">

    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px">
        <h1 style="font-size:22px; margin:0">Загруженные файлы</h1>
        <a href="/filequeue/upload/"
           style="background:#007bff; color:#fff; padding:8px 20px; border-radius:4px; text-decoration:none; font-size:14px">
            + Загрузить файл
        </a>
    </div>

    <?php if ($deleteMessage): ?>
        <div style="background:#d4edda; border:1px solid #c3e6cb; border-radius:4px; padding:10px 16px; margin-bottom:16px; color:#155724">
            ✔ <?= htmlspecialchars($deleteMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($deleteError): ?>
        <div style="background:#f8d7da; border:1px solid #f5c6cb; border-radius:4px; padding:10px 16px; margin-bottom:16px; color:#721c24">
            ✖ <?= htmlspecialchars($deleteError) ?>
        </div>
    <?php endif; ?>

    <!-- Фильтр по статусу -->
    <div class="fq-filter" style="margin-bottom:16px">
        <strong style="font-size:13px; margin-right:8px">Статус:</strong>
        <a href="<?= '/filequeue/list/' . fqBuildQuery(['status' => '', 'page' => '1']) ?>"
           class="<?= $filterStatus === '' ? 'active' : '' ?>">Все (<?= $totalCount ?>)</a>
        <?php foreach ($statusLabels as $key => $info):
            $cnt = FileQueueTable::getCount(['=STATUS' => $key]); ?>
            <a href="<?= '/filequeue/list/' . fqBuildQuery(['status' => $key, 'page' => '1']) ?>"
               class="<?= $filterStatus === $key ? 'active' : '' ?>">
                <?= $info['label'] ?> (<?= $cnt ?>)
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($rows)): ?>
        <div style="padding:40px; text-align:center; background:#f9f9f9; border:1px solid #ddd; border-radius:6px; color:#888">
            Файлы не найдены.
            <a href="/filequeue/upload/" style="color:#007bff">Загрузить первый файл →</a>
        </div>
    <?php else: ?>

        <table class="fq-table">
            <thead>
                <tr>
                    <th style="width:50px">ID</th>
                    <th>Имя файла</th>
                    <th style="width:80px">Размер</th>
                    <th style="width:100px">Тип</th>
                    <th style="width:100px">Статус</th>
                    <th>Результат / Ошибка</th>
                    <th style="width:130px">Дата загрузки</th>
                    <th style="width:90px">Скачать</th>
                    <th style="width:70px">Удалить</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row):
                $statusInfo  = $statusLabels[$row['STATUS']] ?? ['label' => $row['STATUS'], 'color' => '#aaa'];
                $createdAt   = $row['CREATED_AT'] instanceof \Bitrix\Main\Type\DateTime
                    ? $row['CREATED_AT']->format('d.m.Y H:i')
                    : htmlspecialchars((string)$row['CREATED_AT']);
            ?>
                <tr>
                    <td><?= (int)$row['ID'] ?></td>
                    <td>
                        <span title="<?= htmlspecialchars($row['FILE_NAME']) ?>">
                            <?= htmlspecialchars(mb_strimwidth($row['FILE_NAME'], 0, 50, '…')) ?>
                        </span>
                    </td>
                    <td><?= fqFormatBytes((int)$row['FILE_SIZE']) ?></td>
                    <td style="font-size:12px"><?= htmlspecialchars((string)$row['MIME_TYPE']) ?></td>
                    <td>
                        <span class="fq-badge" style="background:<?= $statusInfo['color'] ?>">
                            <?= $statusInfo['label'] ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($row['RESULT'])): ?>
                            <div class="fq-result"><?= nl2br(htmlspecialchars($row['RESULT'])) ?></div>
                        <?php elseif (!empty($row['ERROR_MESSAGE'])): ?>
                            <div class="fq-error"><?= htmlspecialchars($row['ERROR_MESSAGE']) ?></div>
                        <?php else: ?>
                            <span style="color:#bbb">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12px"><?= $createdAt ?></td>
                    <td>
                        <a href="/filequeue/download/?id=<?= (int)$row['ID'] ?>"
                           style="color:#007bff; font-size:13px">↓ Скачать</a>
                    </td>
                    <td>
                        <form method="post" action="/filequeue/list/<?= fqBuildQuery() ?>"
                              onsubmit="return confirm('Удалить файл «<?= htmlspecialchars(addslashes($row['FILE_NAME'])) ?>»? Это действие необратимо.')">
                            <?= bitrix_sessid_post() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$row['ID'] ?>">
                            <button type="submit" class="fq-btn-delete">✖ Удалить</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($totalPages > 1): ?>
            <div class="fq-pagination" style="margin-top:20px; text-align:center">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= '/filequeue/list/' . fqBuildQuery(['page' => (string)($currentPage - 1)]) ?>">← Назад</a>
                <?php endif; ?>

                <?php for ($p = max(1, $currentPage - 3); $p <= min($totalPages, $currentPage + 3); $p++): ?>
                    <?php if ($p === $currentPage): ?>
                        <span class="current"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= '/filequeue/list/' . fqBuildQuery(['page' => (string)$p]) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= '/filequeue/list/' . fqBuildQuery(['page' => (string)($currentPage + 1)]) ?>">Вперёд →</a>
                <?php endif; ?>

                <span style="font-size:12px; color:#888; margin-left:12px">
                    Страница <?= $currentPage ?> из <?= $totalPages ?> (всего: <?= $totalCount ?>)
                </span>
            </div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'; ?>

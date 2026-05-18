CREATE TABLE IF NOT EXISTS `digitmind_filequeue` (
    `ID`            INT(11)       NOT NULL AUTO_INCREMENT,
    `FILE_NAME`     VARCHAR(255)  NOT NULL               COMMENT 'Оригинальное имя файла',
    `FILE_PATH`     VARCHAR(512)  NOT NULL               COMMENT 'Относительный путь к файлу',
    `FILE_SIZE`     BIGINT(20)    NOT NULL DEFAULT 0     COMMENT 'Размер файла в байтах',
    `MIME_TYPE`     VARCHAR(100)      NULL DEFAULT NULL  COMMENT 'MIME-тип',
    `STATUS`        ENUM('pending','processing','done','error')
                                  NOT NULL DEFAULT 'pending' COMMENT 'Статус обработки',
    `ERROR_MESSAGE` TEXT              NULL DEFAULT NULL  COMMENT 'Сообщение об ошибке',
    `RESULT`        TEXT              NULL DEFAULT NULL  COMMENT 'Результат обработки',
    `CREATED_AT`    DATETIME      NOT NULL               COMMENT 'Дата создания',
    `UPDATED_AT`    DATETIME      NOT NULL               COMMENT 'Дата обновления',
    `USER_ID`       INT(11)       NOT NULL DEFAULT 0     COMMENT 'ID пользователя',
    PRIMARY KEY (`ID`),
    KEY `idx_status`     (`STATUS`),
    KEY `idx_user_id`    (`USER_ID`),
    KEY `idx_created_at` (`CREATED_AT`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


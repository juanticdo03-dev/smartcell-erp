-- 1. Tabla de notificaciones internas del ERP (Canal 2)
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `repair_id` BIGINT(20) UNSIGNED NOT NULL,
    `client_id` BIGINT(20) UNSIGNED NOT NULL,
    `status_from` VARCHAR(30) DEFAULT NULL,
    `status_to` VARCHAR(30) NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `whatsapp_url` TEXT DEFAULT NULL,
    `telegram_queued` TINYINT(1) NOT NULL DEFAULT 0,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_read` (`is_read`, `created_at`),
    KEY `idx_notifications_repair` (`repair_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Asegurar que status en device_repairs soporte los 4 estados del flujo sin truncar valores
ALTER TABLE `device_repairs`
    MODIFY COLUMN `status` VARCHAR(30) NOT NULL DEFAULT 'recibido';

-- 3. Tablas de soporte para helpers/telegram.php (si aún no existen en tu BD local)
CREATE TABLE IF NOT EXISTS `telegram_outbox` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_key` VARCHAR(150) NOT NULL,
    `event_type` VARCHAR(50) NOT NULL,
    `message` TEXT NOT NULL,
    `status` ENUM('PENDING','PROCESSING','RETRY','SUCCESS','FAILED') NOT NULL DEFAULT 'PENDING',
    `attempts` INT(11) NOT NULL DEFAULT 0,
    `next_attempt_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processing_started_at` TIMESTAMP NULL DEFAULT NULL,
    `sent_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_telegram_event_key` (`event_key`),
    KEY `idx_telegram_queue` (`status`, `next_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `telegram_logs` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `notification_id` BIGINT(20) UNSIGNED NOT NULL,
    `status` VARCHAR(20) NOT NULL,
    `http_code` INT(11) NOT NULL DEFAULT 0,
    `error_message` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_telegram_logs_notif` (`notification_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
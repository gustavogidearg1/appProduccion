-- Exportaciones: links de acceso de solo lectura para Excel (Power Query) y Power BI. Solo para MariaDB.
-- Se puede repetir sin error. Solo crea una tabla nueva: no borra ni cambia datos.
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `exportacion_accesos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `user_nombre` varchar(255) NOT NULL,
  `ultimo_uso_at` timestamp NULL,
  `usos` int unsigned NOT NULL DEFAULT 0,
  `revocado_at` timestamp NULL,
  `revocado_por` varchar(255) NULL,
  `created_at` timestamp NULL,
  `updated_at` timestamp NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `exportacion_accesos_token_hash_unique` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_31_130000_create_exportacion_accesos', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_31_130000_create_exportacion_accesos');

-- Control (una sola consulta): tabla 1, motor_innodb 1, migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exportacion_accesos') AS tabla,
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exportacion_accesos' AND ENGINE = 'InnoDB') AS motor_innodb,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_31_130000_create_exportacion_accesos') AS migracion;

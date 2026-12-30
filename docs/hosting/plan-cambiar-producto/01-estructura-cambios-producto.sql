-- Planes: registro de los cambios de producto de una línea del plan. Solo para MariaDB.
-- Se puede repetir sin error. Solo crea una tabla nueva: no borra ni cambia datos.
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `plan_producto_cambios` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plan_produccion_id` bigint unsigned NOT NULL,
  `plan_producto_id` bigint unsigned NOT NULL,
  `producto_anterior_id` bigint unsigned NOT NULL,
  `producto_anterior_nombre` varchar(255) NOT NULL,
  `producto_nuevo_id` bigint unsigned NOT NULL,
  `producto_nuevo_nombre` varchar(255) NOT NULL,
  `motivo` text NOT NULL,
  `usuario_id` bigint unsigned NULL,
  `usuario_nombre` varchar(255) NOT NULL,
  `created_at` timestamp NULL,
  PRIMARY KEY (`id`),
  KEY `plan_producto_cambios_plan_produccion_id_index` (`plan_produccion_id`),
  KEY `plan_producto_cambios_plan_producto_id_index` (`plan_producto_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_31_120000_create_plan_producto_cambios', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_31_120000_create_plan_producto_cambios');

-- Control (una sola consulta): tabla 1, motor_innodb 1, migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'plan_producto_cambios') AS tabla,
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'plan_producto_cambios' AND ENGINE = 'InnoDB') AS motor_innodb,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_31_120000_create_plan_producto_cambios') AS migracion;

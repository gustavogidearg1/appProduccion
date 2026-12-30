-- Mantenimiento: trabajo de proveedores externos dentro de la orden de trabajo. Solo para MariaDB.
-- Necesita que ya esté instalado el paquete "proveedores" (tabla proveedores). Se puede repetir sin error.
-- Solo crea una tabla nueva: no borra ni cambia datos.
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `mantenimiento_orden_servicios` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `orden_id` bigint unsigned NOT NULL,
  `proveedor_id` bigint unsigned NOT NULL,
  `proveedor_nombre` varchar(255) NOT NULL,
  `trabajo` text NOT NULL,
  `remito` varchar(60) NULL,
  `archivo_ruta` varchar(255) NULL,
  `archivo_nombre` varchar(255) NULL,
  `fecha` date NOT NULL,
  `salio_el` date NULL,
  `volvio_el` date NULL,
  `autor_id` bigint unsigned NOT NULL,
  `autor_nombre` varchar(255) NOT NULL,
  `anulado_en` datetime NULL,
  `anulado_nombre` varchar(255) NULL,
  `anulado_motivo` text NULL,
  `created_at` timestamp NULL,
  `updated_at` timestamp NULL,
  PRIMARY KEY (`id`),
  KEY `mantenimiento_orden_servicios_orden_id_foreign` (`orden_id`),
  KEY `mantenimiento_orden_servicios_proveedor_id_foreign` (`proveedor_id`),
  CONSTRAINT `mantenimiento_orden_servicios_orden_id_foreign` FOREIGN KEY (`orden_id`) REFERENCES `mantenimiento_ordenes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `mantenimiento_orden_servicios_proveedor_id_foreign` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_31_110000_mantenimiento_orden_servicios', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_31_110000_mantenimiento_orden_servicios');

-- Control (una sola consulta): tabla 1, motor_innodb 1, proveedores_instalado 1, migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_orden_servicios') AS tabla,
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_orden_servicios' AND ENGINE = 'InnoDB') AS motor_innodb,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_31_100000_create_proveedores') AS proveedores_instalado,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_31_110000_mantenimiento_orden_servicios') AS migracion;

-- Proveedores: tabla propia (separada de Clientes) y sus documentos (seguro, ART) con vencimiento. Solo para MariaDB.
-- Se puede repetir sin error. Solo crea tablas nuevas: no borra ni cambia datos.
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `proveedores` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `CodSistema` varchar(64) NULL,
  `nombre` varchar(255) NOT NULL,
  `cuit` varchar(13) NULL,
  `rubro` varchar(120) NULL,
  `contacto` varchar(255) NULL,
  `email` varchar(255) NULL,
  `telefono` varchar(50) NULL,
  `direccion` varchar(255) NULL,
  `localidad` varchar(120) NULL,
  `observaciones` text NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_nombre` varchar(255) NULL,
  `actualizado_nombre` varchar(255) NULL,
  `created_at` timestamp NULL,
  `updated_at` timestamp NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `proveedores_codsistema_unique` (`CodSistema`),
  UNIQUE KEY `proveedores_cuit_unique` (`cuit`),
  KEY `proveedores_activo_nombre_index` (`activo`, `nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `proveedor_documentos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `proveedor_id` bigint unsigned NOT NULL,
  `tipo` varchar(30) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `archivo_ruta` varchar(255) NULL,
  `archivo_nombre` varchar(255) NULL,
  `url` varchar(1000) NULL,
  `fecha_emision` date NULL,
  `vencimiento` date NULL,
  `autor_id` bigint unsigned NOT NULL,
  `autor_nombre` varchar(255) NOT NULL,
  `anulado_en` datetime NULL,
  `anulado_nombre` varchar(255) NULL,
  `motivo_anulacion` text NULL,
  `reemplazado_por_id` bigint unsigned NULL,
  `reemplazado_en` datetime NULL,
  `reemplazado_nombre` varchar(255) NULL,
  `created_at` timestamp NULL,
  `updated_at` timestamp NULL,
  PRIMARY KEY (`id`),
  KEY `proveedor_documentos_proveedor_id_foreign` (`proveedor_id`),
  KEY `proveedor_documentos_vencimiento_index` (`vencimiento`),
  CONSTRAINT `proveedor_documentos_proveedor_id_foreign` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_31_100000_create_proveedores', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_31_100000_create_proveedores');

-- Control (una sola consulta): tablas 2, motor_innodb 2, proveedores 0 (recién instalado), migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('proveedores','proveedor_documentos')) AS tablas,
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('proveedores','proveedor_documentos') AND ENGINE = 'InnoDB') AS motor_innodb,
 (SELECT COUNT(*) FROM `proveedores`) AS proveedores,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_31_100000_create_proveedores') AS migracion;

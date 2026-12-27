-- Mantenimiento fase 2: orden de trabajo completa. Solo para MariaDB. Se puede repetir sin error.
-- Agrega a las órdenes: tipo, parada del equipo, causa, solución y acción preventiva.
-- Crea la tabla de repuestos usados por orden (InnoDB).
-- No borra ni cambia datos: las órdenes existentes quedan con estos datos vacíos ("sin dato").
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

alter table `mantenimiento_ordenes`
  add column if not exists `tipo` varchar(20) null,
  add column if not exists `equipo_parado` tinyint(1) null,
  add column if not exists `parada_inicio` datetime null,
  add column if not exists `parada_fin` datetime null,
  add column if not exists `causa_categoria` varchar(30) null,
  add column if not exists `causa_detalle` text null,
  add column if not exists `solucion` text null,
  add column if not exists `accion_preventiva` text null;

create table if not exists `mantenimiento_orden_repuestos` (
  `id` bigint unsigned not null auto_increment primary key,
  `orden_id` bigint unsigned not null,
  `codigo` varchar(60) null,
  `descripcion` varchar(255) not null,
  `cantidad` decimal(10,2) not null,
  `unidad` varchar(20) not null,
  `fecha` date not null,
  `autor_id` bigint unsigned not null,
  `autor_nombre` varchar(255) not null,
  `anulado_en` datetime null,
  `anulado_nombre` varchar(255) null,
  `anulado_motivo` text null,
  `created_at` timestamp null,
  `updated_at` timestamp null,
  constraint `mantenimiento_orden_repuestos_orden_id_foreign` foreign key (`orden_id`) references `mantenimiento_ordenes` (`id`)
) ENGINE=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_28_100000_mantenimiento_ordenes_completas', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_28_100000_mantenimiento_ordenes_completas');

-- Control (una sola consulta): columnas 8, tabla 1, motor InnoDB, migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_ordenes' AND COLUMN_NAME IN ('tipo','equipo_parado','parada_inicio','parada_fin','causa_categoria','causa_detalle','solucion','accion_preventiva')) AS columnas,
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_orden_repuestos') AS tabla,
 (SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_orden_repuestos') AS motor,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_28_100000_mantenimiento_ordenes_completas') AS migracion;

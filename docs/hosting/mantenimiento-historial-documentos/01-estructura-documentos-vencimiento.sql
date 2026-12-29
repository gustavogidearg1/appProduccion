-- Mantenimiento: documentos del equipo con vencimiento y renovación. Solo para MariaDB. Se puede repetir sin error.
-- Agrega columnas a mantenimiento_maquina_documentos: emisor, fecha de emisión, vencimiento y "reemplazado por" (renovación).
-- No borra ni cambia datos: los documentos que ya están quedan sin vencimiento (no se inventa una fecha).
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

alter table `mantenimiento_maquina_documentos`
  add column if not exists `fecha_emision` date null,
  add column if not exists `vencimiento` date null,
  add column if not exists `emisor` varchar(255) null,
  add column if not exists `reemplazado_por_id` bigint unsigned null,
  add column if not exists `reemplazado_en` timestamp null,
  add column if not exists `reemplazado_nombre` varchar(255) null;

alter table `mantenimiento_maquina_documentos`
  add index if not exists `mantenimiento_maquina_documentos_vencimiento_index` (`vencimiento`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_30_100000_mantenimiento_documentos_vencimiento', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_30_100000_mantenimiento_documentos_vencimiento');

-- Control (una sola consulta): columnas 6, con_vencimiento 0 (recién instalado), cronograma_instalado 1, migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_maquina_documentos'
   AND COLUMN_NAME IN ('fecha_emision','vencimiento','emisor','reemplazado_por_id','reemplazado_en','reemplazado_nombre')) AS columnas,
 (SELECT COUNT(*) FROM `mantenimiento_maquina_documentos` WHERE `vencimiento` IS NOT NULL) AS con_vencimiento,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_29_100000_mantenimiento_cronograma') AS cronograma_instalado,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_30_100000_mantenimiento_documentos_vencimiento') AS migracion;

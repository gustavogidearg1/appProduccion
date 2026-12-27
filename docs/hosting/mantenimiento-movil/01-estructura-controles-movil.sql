-- Mantenimiento: control desde el celular. Solo para MariaDB. Se puede repetir sin error.
-- Agrega a los controles la columna que indica a qué control corrige (corrección con motivo).
-- No borra ni cambia datos. Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

alter table `mantenimiento_ejecuciones` add column if not exists `corrige_id` bigint unsigned null after `version`;
create index if not exists `mant_ejec_corrige_index` on `mantenimiento_ejecuciones` (`corrige_id`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_27_100000_mantenimiento_controles_movil', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_27_100000_mantenimiento_controles_movil');

-- Control (una sola consulta): columna 1, indice 1, migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_ejecuciones' AND COLUMN_NAME = 'corrige_id') AS columna,
 (SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_ejecuciones' AND INDEX_NAME = 'mant_ejec_corrige_index') AS indice,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_27_100000_mantenimiento_controles_movil') AS migracion;

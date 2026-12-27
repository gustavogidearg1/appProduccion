-- Mantenimiento fase 3: cronograma mensual. Solo para MariaDB. Se puede repetir sin error.
-- Agrega a las tareas preventivas la fecha reprogramada a mano desde el cronograma.
-- No borra ni cambia datos: las tareas existentes quedan sin reprogramar (la próxima fecha se sigue calculando igual).
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

alter table `mantenimiento_tareas`
  add column if not exists `fecha_programada` date null;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_29_100000_mantenimiento_cronograma', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_29_100000_mantenimiento_cronograma');

-- Control (una sola consulta): columna 1, reprogramadas 0 (recién instalado), migracion 1.
SELECT
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mantenimiento_tareas' AND COLUMN_NAME = 'fecha_programada') AS columna,
 (SELECT COUNT(*) FROM `mantenimiento_tareas` WHERE `fecha_programada` IS NOT NULL) AS reprogramadas,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_28_100000_mantenimiento_ordenes_completas') AS ordenes_completas_instalada,
 (SELECT COUNT(*) FROM `migrations` WHERE `migration` = '2026_12_29_100000_mantenimiento_cronograma') AS migracion;

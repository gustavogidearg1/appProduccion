-- Verificación final de la estructura: SOLO CONSULTA. Devuelve UNA fila.
-- Esperado: tablas_no_innodb = 0 · claves_foraneas = 16 · indices_fase1 = 4 · migracion = 1 · tablas_fase1 = 10.
SELECT
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'mantenimiento%' AND engine <> 'InnoDB') AS tablas_no_innodb,
  (SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name LIKE 'mantenimiento%') AS claves_foraneas,
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND seq_in_index = 1 AND index_name IN ('mantenimiento_maquinas_tipo_maquina_id_foreign','mantenimiento_maquinas_qr_token_unique','mantenimiento_maquinas_bloqueo_index','mantenimiento_ordenes_ejecucion_id_index')) AS indices_fase1,
  (SELECT COUNT(*) FROM migrations WHERE migration = '2026_12_26_100000_mantenimiento_fase1') AS migracion,
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('mantenimiento_tipos_maquina','mantenimiento_tipos_registro','mantenimiento_checklists','mantenimiento_checklist_revisiones','mantenimiento_maquina_documentos','mantenimiento_ejecuciones','mantenimiento_ejecucion_respuestas','mantenimiento_decisiones','mantenimiento_operadores','mantenimiento_historial')) AS tablas_fase1,
  (SELECT COUNT(*) FROM mantenimiento_maquinas) AS maquinas;

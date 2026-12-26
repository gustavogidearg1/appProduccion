-- Diagnóstico: SOLO CONSULTA, no modifica nada. Es UNA sola consulta: devuelve una tabla para sacar una captura.
-- Ejecutar con la base de Producción seleccionada.
SELECT x.que, x.detalle FROM (
  SELECT 1 AS orden, 'version MySQL' AS que, CONVERT(VERSION() USING utf8mb4) COLLATE utf8mb4_unicode_ci AS detalle
  UNION ALL
  SELECT 2, 'tabla fase 1 existente', CONVERT(t.table_name USING utf8mb4) COLLATE utf8mb4_unicode_ci
  FROM information_schema.tables t
  WHERE t.table_schema = DATABASE() AND t.table_name IN ('mantenimiento_tipos_maquina','mantenimiento_tipos_registro','mantenimiento_checklists','mantenimiento_checklist_revisiones','mantenimiento_maquina_documentos','mantenimiento_ejecuciones','mantenimiento_ejecucion_respuestas','mantenimiento_decisiones','mantenimiento_operadores','mantenimiento_historial')
  UNION ALL
  SELECT 3, 'columna fase 1 existente', CONVERT(CONCAT(c.table_name, '.', c.column_name) USING utf8mb4) COLLATE utf8mb4_unicode_ci
  FROM information_schema.columns c
  WHERE c.table_schema = DATABASE()
    AND ((c.table_name = 'mantenimiento_maquinas' AND c.column_name IN ('tipo_maquina_id','serie','modelo','anio','horometro','horometro_fecha','foto_ruta','qr_token','bloqueo','bloqueo_desde','bloqueo_motivo'))
      OR (c.table_name = 'mantenimiento_ordenes' AND c.column_name IN ('ejecucion_id','respuesta_id')))
  UNION ALL
  SELECT 4, 'indice/clave fase 1 existente', CONVERT(CONCAT(s.table_name, '.', s.index_name) USING utf8mb4) COLLATE utf8mb4_unicode_ci
  FROM information_schema.statistics s
  WHERE s.table_schema = DATABASE() AND s.seq_in_index = 1
    AND ((s.table_name = 'mantenimiento_maquinas' AND s.index_name IN ('mantenimiento_maquinas_tipo_maquina_id_foreign','mantenimiento_maquinas_qr_token_unique','mantenimiento_maquinas_bloqueo_index'))
      OR (s.table_name = 'mantenimiento_ordenes' AND s.index_name = 'mantenimiento_ordenes_ejecucion_id_index'))
  UNION ALL
  SELECT 5, 'migracion fase 1 registrada', CONVERT(m.migration USING utf8mb4) COLLATE utf8mb4_unicode_ci FROM migrations m WHERE m.migration LIKE '%mantenimiento_fase1%'
  UNION ALL
  SELECT 7, 'maquinas cargadas', CONVERT(CAST((SELECT COUNT(*) FROM mantenimiento_maquinas) AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci
) x ORDER BY x.orden, x.detalle;

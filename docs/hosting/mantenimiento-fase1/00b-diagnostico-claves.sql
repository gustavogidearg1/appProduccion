-- Diagnóstico de claves y motores: SOLO CONSULTA, no modifica nada. Es UNA sola consulta.
SELECT x.que, x.detalle FROM (
  SELECT 1 AS orden, 'motor de tabla' AS que, CONVERT(CONCAT(t.table_name, ' = ', COALESCE(t.engine,'?'), ' ', COALESCE(t.create_options,'')) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS detalle
  FROM information_schema.tables t
  WHERE t.table_schema = DATABASE() AND t.table_name IN ('mantenimiento_maquinas','mantenimiento_tipos_maquina','mantenimiento_checklists','mantenimiento_ordenes')
  UNION ALL
  SELECT 2, 'clave foranea existente', CONVERT(CONCAT(r.table_name, ' -> ', r.referenced_table_name, ' (', r.constraint_name, ')') USING utf8mb4) COLLATE utf8mb4_unicode_ci
  FROM information_schema.referential_constraints r
  WHERE r.constraint_schema = DATABASE() AND r.table_name LIKE 'mantenimiento%'
  UNION ALL
  SELECT 3, 'columna id / tipo_maquina_id', CONVERT(CONCAT(c.table_name, '.', c.column_name, ' = ', c.column_type) USING utf8mb4) COLLATE utf8mb4_unicode_ci
  FROM information_schema.columns c
  WHERE c.table_schema = DATABASE() AND ((c.table_name = 'mantenimiento_tipos_maquina' AND c.column_name = 'id') OR (c.table_name = 'mantenimiento_maquinas' AND c.column_name IN ('id','tipo_maquina_id')))
  UNION ALL
  SELECT 4, 'disparador en maquinas', CONVERT(tr.trigger_name USING utf8mb4) COLLATE utf8mb4_unicode_ci
  FROM information_schema.triggers tr
  WHERE tr.trigger_schema = DATABASE() AND tr.event_object_table = 'mantenimiento_maquinas'
) x ORDER BY x.orden, x.detalle;

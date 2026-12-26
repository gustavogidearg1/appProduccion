-- Mantenimiento fase 1: asigna tipo de máquina según la propuesta aprobada (empresa 2).
-- Requisito: haber ejecutado antes la estructura y 04-precarga-configuracion.sql (crea los tipos).
-- Solo cambia máquinas SIN tipo; no pisa asignaciones hechas a mano. Se puede repetir.
-- 1204 y 1205 (aparejos) van a izaje; 743 (colector del pantógrafo) queda sin tipo.
SET NAMES utf8mb4;
SET @company_id = 2;

-- Puente grúa (9)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Puente grúa'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('1100','1101','1102','1103','1104','1105','1106','1107','1108');

-- Pluma y aparejo de izaje (17)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Pluma y aparejo de izaje'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('1200','1201','1202','1203','1204','1205','1206','1207','1208','1209','1210','1211','1212','1213','1214','1215','1216');

-- Compresor (2)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Compresor'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('1400','1401');

-- Equipo de soldadura (47)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Equipo de soldadura'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('700','701','702','704','705','706','707','708','710','711','712','713','714','717','718','719','720','722','723','724','725','727','729','732','733','734','735','736','737','738','739','746','747','748','749','750','751','752','753','754','755','756','758','765','766','767','768');

-- Máquina herramienta (17)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Máquina herramienta'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('103','104','105','401','402','501','502','503','504','505','506','507','508','509','511','513','514');

-- Conformado (7)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Conformado'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('201','301','302','303','304','311','604');

-- Corte térmico (5)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Corte térmico'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('306','307','308','309','310');

-- Equipo de pintura (14)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Equipo de pintura'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('800','802','803','804','805','806','807','808','809','810','811','812','900','901');

-- Tractor (2)
UPDATE `mantenimiento_maquinas` m JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Tractor'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.tipo_maquina_id IS NULL AND m.numero IN ('1501','1502');

-- Control: cantidad de máquinas por tipo.
SELECT COALESCE(tm.nombre,'(sin tipo)') AS tipo, COUNT(*) AS maquinas FROM `mantenimiento_maquinas` m LEFT JOIN `mantenimiento_tipos_maquina` tm ON tm.id = m.tipo_maquina_id WHERE m.company_id = @company_id GROUP BY tm.nombre ORDER BY tm.nombre;

-- Mantenimiento fase 1: asigna el tipo "Autoelevador" a las 4 máquinas confirmadas (empresa 2).
-- Ejecutar DESPUÉS de 01 y 02. Se puede repetir: solo cambia las que todavía no tienen tipo.
SET NAMES utf8mb4;
SET @company_id = 2;

UPDATE `mantenimiento_maquinas` m
JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id = @company_id AND tm.nombre = 'Autoelevador'
SET m.tipo_maquina_id = tm.id, m.version = m.version + 1, m.updated_at = NOW()
WHERE m.company_id = @company_id AND m.numero IN ('1300','1301','1302','1303') AND m.tipo_maquina_id IS NULL;

-- Control: debe mostrar las 4 con tipo Autoelevador.
SELECT m.numero, m.nombre, m.sector, tm.nombre AS tipo
FROM `mantenimiento_maquinas` m LEFT JOIN `mantenimiento_tipos_maquina` tm ON tm.id = m.tipo_maquina_id
WHERE m.company_id = @company_id AND m.numero IN ('1300','1301','1302','1303') ORDER BY m.numero;

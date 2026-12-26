-- =====================================================================================
-- MANTENIMIENTO FASE 1 - SCRIPT ÚNICO PARA LA BASE DE PRODUCCIÓN
-- Reúne, en orden: 01-estructura, 02-borradores-autoelevador y 03-asignar-autoelevadores.
-- Requisito: los scripts de docs/hosting/mantenimiento-carga ya importados (no se repiten acá).
-- EJECUTAR UNA SOLA VEZ, en la base PROPIA de Producción (nunca Club ni Cotizador).
-- Antes: copia de seguridad y verificar que NO exista la tabla mantenimiento_tipos_maquina.
-- Solo agrega tablas, columnas y datos nuevos: no borra ni modifica datos existentes,
-- salvo poner el tipo "Autoelevador" a las máquinas 1300, 1301, 1302 y 1303.
-- =====================================================================================

-- ---------- PARTE 1: ESTRUCTURA ----------
-- Mantenimiento fase 1: tablas y columnas nuevas. Ejecutar UNA SOLA VEZ en la base de Producción.
-- Solo agrega: no modifica ni borra datos existentes.
SET NAMES utf8mb4;

create table `mantenimiento_tipos_maquina` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `nombre` varchar(120) not null, `descripcion` text null, `activo` tinyint(1) not null default '1', `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_tipos_maquina` add unique `mantenimiento_tipos_maquina_company_id_nombre_unique`(`company_id`, `nombre`);
alter table `mantenimiento_tipos_maquina` add index `mantenimiento_tipos_maquina_company_id_index`(`company_id`);
create table `mantenimiento_tipos_registro` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `nombre` varchar(160) not null, `descripcion` text null, `es_ley` tinyint(1) not null default '0', `norma` varchar(255) null, `obligatorio` tinyint(1) not null default '1', `exige_firma` tinyint(1) not null default '1', `exige_adjunto` tinyint(1) not null default '0', `requiere_habilitacion` tinyint(1) not null default '0', `quien_completa` varchar(30) not null default 'mantenimiento', `periodicidad_valor` int unsigned null, `periodicidad_unidad` varchar(15) null, `ayuda` text null, `activo` tinyint(1) not null default '1', `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_tipos_registro` add unique `mantenimiento_tipos_registro_company_id_nombre_unique`(`company_id`, `nombre`);
alter table `mantenimiento_tipos_registro` add index `mantenimiento_tipos_registro_company_id_index`(`company_id`);
create table `mantenimiento_checklists` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `tipo_registro_id` bigint unsigned not null, `nombre` varchar(160) not null, `alcance` varchar(20) not null default 'tipo_maquina', `maquina_id` bigint unsigned null, `tipo_maquina_id` bigint unsigned null, `activo` tinyint(1) not null default '1', `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_checklists` add constraint `mantenimiento_checklists_tipo_registro_id_foreign` foreign key (`tipo_registro_id`) references `mantenimiento_tipos_registro` (`id`) on delete restrict;
alter table `mantenimiento_checklists` add constraint `mantenimiento_checklists_maquina_id_foreign` foreign key (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;
alter table `mantenimiento_checklists` add constraint `mantenimiento_checklists_tipo_maquina_id_foreign` foreign key (`tipo_maquina_id`) references `mantenimiento_tipos_maquina` (`id`) on delete restrict;
alter table `mantenimiento_checklists` add unique `mantenimiento_checklists_company_id_nombre_unique`(`company_id`, `nombre`);
alter table `mantenimiento_checklists` add index `mantenimiento_checklists_company_id_index`(`company_id`);
create table `mantenimiento_checklist_revisiones` (`id` bigint unsigned not null auto_increment primary key, `checklist_id` bigint unsigned not null, `numero` int unsigned not null, `estado` varchar(15) not null default 'borrador', `contenido` longtext not null, `motivo` text null, `preparado_por` bigint unsigned null, `preparado_nombre` varchar(255) null, `aprobado_por` bigint unsigned null, `aprobado_nombre` varchar(255) null, `vigente_desde` datetime null, `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_checklist_revisiones` add constraint `mantenimiento_checklist_revisiones_checklist_id_foreign` foreign key (`checklist_id`) references `mantenimiento_checklists` (`id`) on delete restrict;
alter table `mantenimiento_checklist_revisiones` add unique `mantenimiento_checklist_revisiones_checklist_id_numero_unique`(`checklist_id`, `numero`);
alter table `mantenimiento_checklist_revisiones` add index `mantenimiento_checklist_revisiones_estado_index`(`estado`);
alter table `mantenimiento_maquinas` add `tipo_maquina_id` bigint unsigned null;
alter table `mantenimiento_maquinas` add constraint `mantenimiento_maquinas_tipo_maquina_id_foreign` foreign key (`tipo_maquina_id`) references `mantenimiento_tipos_maquina` (`id`) on delete restrict;
alter table `mantenimiento_maquinas` add `serie` varchar(120) null;
alter table `mantenimiento_maquinas` add `modelo` varchar(120) null;
alter table `mantenimiento_maquinas` add `anio` smallint unsigned null;
alter table `mantenimiento_maquinas` add `horometro` decimal(12, 1) null;
alter table `mantenimiento_maquinas` add `horometro_fecha` date null;
alter table `mantenimiento_maquinas` add `foto_ruta` varchar(255) null;
alter table `mantenimiento_maquinas` add `qr_token` varchar(64) null;
alter table `mantenimiento_maquinas` add `bloqueo` varchar(20) null;
alter table `mantenimiento_maquinas` add `bloqueo_desde` datetime null;
alter table `mantenimiento_maquinas` add `bloqueo_motivo` text null;
alter table `mantenimiento_maquinas` add unique `mantenimiento_maquinas_qr_token_unique`(`qr_token`);
alter table `mantenimiento_maquinas` add index `mantenimiento_maquinas_bloqueo_index`(`bloqueo`);
create table `mantenimiento_maquina_documentos` (`id` bigint unsigned not null auto_increment primary key, `maquina_id` bigint unsigned not null, `titulo` varchar(255) not null, `tipo` varchar(30) not null default 'manual', `url` varchar(1000) null, `archivo_ruta` varchar(255) null, `archivo_nombre` varchar(255) null, `autor_id` bigint unsigned not null, `autor_nombre` varchar(255) not null, `anulado_en` datetime null, `anulado_nombre` varchar(255) null, `motivo_anulacion` text null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_maquina_documentos` add constraint `mantenimiento_maquina_documentos_maquina_id_foreign` foreign key (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;
create table `mantenimiento_ejecuciones` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `maquina_id` bigint unsigned not null, `checklist_id` bigint unsigned not null, `revision_id` bigint unsigned not null, `revision_numero` int unsigned not null, `tipo_registro` longtext not null, `fecha` date not null, `hora` time null, `horometro` decimal(12, 1) null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `estado` varchar(15) not null default 'borrador', `resultado` varchar(10) null, `equipo_frenado` tinyint(1) not null default '0', `decision_pendiente` tinyint(1) not null default '0', `declaracion` tinyint(1) not null default '0', `firmado_en` datetime null, `firmado_nombre` varchar(255) null, `observaciones` text null, `adjunto_ruta` varchar(255) null, `adjunto_nombre` varchar(255) null, `anulado_en` datetime null, `anulado_nombre` varchar(255) null, `motivo_anulacion` text null, `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_ejecuciones` add constraint `mantenimiento_ejecuciones_maquina_id_foreign` foreign key (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;
alter table `mantenimiento_ejecuciones` add constraint `mantenimiento_ejecuciones_checklist_id_foreign` foreign key (`checklist_id`) references `mantenimiento_checklists` (`id`) on delete restrict;
alter table `mantenimiento_ejecuciones` add constraint `mantenimiento_ejecuciones_revision_id_foreign` foreign key (`revision_id`) references `mantenimiento_checklist_revisiones` (`id`) on delete restrict;
alter table `mantenimiento_ejecuciones` add index `mantenimiento_ejecuciones_maquina_id_checklist_id_fecha_index`(`maquina_id`, `checklist_id`, `fecha`);
alter table `mantenimiento_ejecuciones` add index `mantenimiento_ejecuciones_company_id_index`(`company_id`);
alter table `mantenimiento_ejecuciones` add index `mantenimiento_ejecuciones_fecha_index`(`fecha`);
alter table `mantenimiento_ejecuciones` add index `mantenimiento_ejecuciones_estado_index`(`estado`);
create table `mantenimiento_ejecucion_respuestas` (`id` bigint unsigned not null auto_increment primary key, `ejecucion_id` bigint unsigned not null, `item_clave` varchar(60) not null, `item` text not null, `respuesta` varchar(12) null, `valor` varchar(255) null, `observacion` text null, `foto_ruta` varchar(255) null, `orden_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_ejecucion_respuestas` add constraint `mantenimiento_ejecucion_respuestas_ejecucion_id_foreign` foreign key (`ejecucion_id`) references `mantenimiento_ejecuciones` (`id`) on delete restrict;
alter table `mantenimiento_ejecucion_respuestas` add unique `mant_resp_ejecucion_item_unique`(`ejecucion_id`, `item_clave`);
alter table `mantenimiento_ordenes` add `ejecucion_id` bigint unsigned null;
alter table `mantenimiento_ordenes` add `respuesta_id` bigint unsigned null;
alter table `mantenimiento_ordenes` add index `mantenimiento_ordenes_ejecucion_id_index`(`ejecucion_id`);
create table `mantenimiento_decisiones` (`id` bigint unsigned not null auto_increment primary key, `maquina_id` bigint unsigned not null, `ejecucion_id` bigint unsigned null, `decision` varchar(20) not null, `motivo` text not null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `decidido_en` datetime not null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_decisiones` add constraint `mantenimiento_decisiones_maquina_id_foreign` foreign key (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;
create table `mantenimiento_operadores` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `habilitado_autoelevador` tinyint(1) not null default '0', `fecha_capacitacion` date null, `vencimiento_revalidacion` date null, `vencimiento_apto_medico` date null, `vencimiento_credencial` date null, `observaciones` text null, `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_operadores` add unique `mantenimiento_operadores_company_id_user_id_unique`(`company_id`, `user_id`);
alter table `mantenimiento_operadores` add index `mantenimiento_operadores_company_id_index`(`company_id`);
create table `mantenimiento_historial` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `entidad` varchar(40) not null, `entidad_id` bigint unsigned not null, `accion` varchar(40) not null, `detalle` text null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `created_at` datetime not null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_historial` add index `mantenimiento_historial_entidad_entidad_id_index`(`entidad`, `entidad_id`);
alter table `mantenimiento_historial` add index `mantenimiento_historial_company_id_index`(`company_id`);

-- Registra la migración como aplicada.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_26_100000_mantenimiento_fase1', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;

-- ---------- PARTE 2: BORRADORES DEL AUTOELEVADOR ----------
-- Mantenimiento fase 1: borradores para autoelevadores (empresa 2).
-- Se puede ejecutar más de una vez: no duplica (INSERT ... WHERE NOT EXISTS).
-- NO asigna máquinas: el tipo "Autoelevador" se asigna a cada máquina desde su ficha, después de confirmar cuáles son.
-- El checklist queda en BORRADOR: se publica desde Mantenimiento › Configuración, con motivo.
SET NAMES utf8mb4;
SET @company_id = 2;
SET @autor_id = 14;

INSERT INTO `mantenimiento_tipos_maquina` (`company_id`,`nombre`,`descripcion`,`activo`,`version`,`created_at`,`updated_at`)
SELECT @company_id,'Autoelevador','Autoelevadores (montacargas) de la planta.',1,1,NOW(),NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `mantenimiento_tipos_maquina` WHERE `company_id`=@company_id AND `nombre`='Autoelevador');

INSERT INTO `mantenimiento_tipos_registro` (`company_id`,`nombre`,`descripcion`,`es_ley`,`norma`,`obligatorio`,`exige_firma`,`exige_adjunto`,`requiere_habilitacion`,`quien_completa`,`periodicidad_valor`,`periodicidad_unidad`,`ayuda`,`activo`,`version`,`created_at`,`updated_at`)
SELECT @company_id,'Control diario del operador','Revisión del autoelevador antes de usarlo, al inicio de cada turno.','1','Res. SRT 960/2015 (a confirmar por Higiene y Seguridad)','1','1','0','1','operador','1','turno','Revisión que hace el operador antes de usar el autoelevador, al inicio de cada turno.',1,1,NOW(),NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `mantenimiento_tipos_registro` WHERE `company_id`=@company_id AND `nombre`='Control diario del operador');

INSERT INTO `mantenimiento_tipos_registro` (`company_id`,`nombre`,`descripcion`,`es_ley`,`norma`,`obligatorio`,`exige_firma`,`exige_adjunto`,`requiere_habilitacion`,`quien_completa`,`periodicidad_valor`,`periodicidad_unidad`,`ayuda`,`activo`,`version`,`created_at`,`updated_at`)
SELECT @company_id,'Revisión general trimestral por profesional','Revisión completa del autoelevador hecha por un profesional, con informe firmado.','1','Res. SRT 960/2015 (a confirmar por Higiene y Seguridad)','1','1','1','0','profesional_externo','3','mes','Revisión periódica por profesional habilitado. Se adjunta el informe o certificado.',1,1,NOW(),NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `mantenimiento_tipos_registro` WHERE `company_id`=@company_id AND `nombre`='Revisión general trimestral por profesional');

INSERT INTO `mantenimiento_tipos_registro` (`company_id`,`nombre`,`descripcion`,`es_ley`,`norma`,`obligatorio`,`exige_firma`,`exige_adjunto`,`requiere_habilitacion`,`quien_completa`,`periodicidad_valor`,`periodicidad_unidad`,`ayuda`,`activo`,`version`,`created_at`,`updated_at`)
SELECT @company_id,'Preventivo/correctivo','Intervenciones de mantenimiento preventivo o correctivo.','0',NULL,'1','1','0','0','mantenimiento',NULL,NULL,'Trabajos de Mantenimiento sobre el equipo.',1,1,NOW(),NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `mantenimiento_tipos_registro` WHERE `company_id`=@company_id AND `nombre`='Preventivo/correctivo');

INSERT INTO `mantenimiento_checklists` (`company_id`,`tipo_registro_id`,`nombre`,`alcance`,`maquina_id`,`tipo_maquina_id`,`activo`,`version`,`created_at`,`updated_at`)
SELECT @company_id,tr.id,'Control diario de autoelevador','tipo_maquina',NULL,tm.id,1,1,NOW(),NOW()
FROM `mantenimiento_tipos_registro` tr JOIN `mantenimiento_tipos_maquina` tm ON tm.company_id=@company_id AND tm.nombre='Autoelevador'
WHERE tr.company_id=@company_id AND tr.nombre='Control diario del operador'
AND NOT EXISTS (SELECT 1 FROM `mantenimiento_checklists` WHERE `company_id`=@company_id AND `nombre`='Control diario de autoelevador');

INSERT INTO `mantenimiento_checklist_revisiones` (`checklist_id`,`numero`,`estado`,`contenido`,`motivo`,`preparado_por`,`preparado_nombre`,`version`,`created_at`,`updated_at`)
SELECT c.id,1,'borrador','{"tipo": {"nombre": "Control diario del operador", "es_ley": 1, "norma": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad)", "obligatorio": 1, "exige_firma": 1, "exige_adjunto": 0, "requiere_habilitacion": 1, "quien_completa": "operador", "periodicidad_valor": 1, "periodicidad_unidad": "turno", "ayuda": "Revisión que hace el operador antes de usar el autoelevador, al inicio de cada turno."}, "items": [{"clave": "ruedas", "texto": "Ruedas", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Estado de cubiertas o macizos: cortes, desgaste, piezas sueltas y tuercas.", "ayuda_porque": "Una rueda dañada desestabiliza el equipo con carga.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "horquillas", "texto": "Fijación de horquillas o accesorios", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Horquillas o accesorio bien trabados, sin fisuras ni deformaciones; trabas colocadas.", "ayuda_porque": "Una horquilla suelta o fisurada puede soltar la carga.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "fugas", "texto": "Fugas", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Pérdidas de aceite hidráulico, combustible, refrigerante o electrolito debajo y alrededor del equipo.", "ayuda_porque": "Las fugas anticipan fallas del hidráulico o de frenos y generan riesgo de incendio y resbalones.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "niveles", "texto": "Niveles", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Aceite de motor, hidráulico, refrigerante y combustible o carga de batería, según el equipo.", "ayuda_porque": "Trabajar con niveles bajos daña el equipo y puede dejarlo sin frenos o sin elevación.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "mandos", "texto": "Mandos", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Palancas de elevación, inclinación y accesorios: responden suave y vuelven a su posición.", "ayuda_porque": "Un mando que no vuelve puede mover la carga sin querer.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "bocina", "texto": "Bocina", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Suena al accionarla.", "ayuda_porque": "Avisa a las personas en el recorrido.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "luces", "texto": "Luces", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Luces delanteras, traseras y baliza funcionando.", "ayuda_porque": "Hacen visible al equipo en el sector y en zonas con poca luz.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "alarma-retroceso", "texto": "Alarma de retroceso", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Suena al poner marcha atrás.", "ayuda_porque": "Avisa a quien esté detrás del equipo, fuera de la vista del operador.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "frenos", "texto": "Frenos", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Freno de servicio y de estacionamiento detienen y sostienen el equipo.", "ayuda_porque": "Sin frenos el equipo no se puede detener con carga.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "espejos", "texto": "Espejos", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Espejos sanos, limpios y bien orientados.", "ayuda_porque": "Mejoran la visión de los costados y de atrás.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "extintor", "texto": "Extintor", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Presente, cargado (aguja en verde), precinto y vencimiento vigentes.", "ayuda_porque": "Permite actuar ante un principio de incendio del equipo.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "cinturon", "texto": "Cinturón de seguridad", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Presente, sin cortes, traba y destraba bien.", "ayuda_porque": "Evita que el operador sea despedido si el equipo vuelca.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "transmision", "texto": "Transmisión", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Avance y retroceso entran sin ruidos ni tirones.", "ayuda_porque": "Una transmisión con falla puede mover el equipo de forma inesperada.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}, {"clave": "asiento", "texto": "Asiento", "tipo": "ok_nook", "es_ley": true, "obligatorio": true, "unidad": "", "min": null, "max": null, "ayuda_que": "Bien fijado; si tiene sensor de presencia, funciona.", "ayuda_porque": "Un asiento suelto hace perder el control de los mandos.", "ayuda_fuente": "Res. SRT 960/2015 (a confirmar por Higiene y Seguridad) · Manual del fabricante"}]}',NULL,@autor_id,'Carga inicial',1,NOW(),NOW()
FROM `mantenimiento_checklists` c WHERE c.company_id=@company_id AND c.nombre='Control diario de autoelevador'
AND NOT EXISTS (SELECT 1 FROM `mantenimiento_checklist_revisiones` r WHERE r.checklist_id=c.id);


-- ---------- PARTE 3: ASIGNAR TIPO A LOS 4 AUTOELEVADORES ----------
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

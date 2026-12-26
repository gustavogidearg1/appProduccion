-- Mantenimiento fase 1: CORREGIR MOTOR (MyISAM -> InnoDB) Y COMPLETAR ESTRUCTURA. Solo para MariaDB.
-- Causa: el hosting crea las tablas como MyISAM por defecto; MyISAM no admite claves foráneas.
-- Sirve para Producción tal como esté (con o sin 01c ejecutado): usa "if not exists" en todo.
-- Se puede repetir sin error. No borra datos: convierte las tablas nuevas a InnoDB conservando sus filas.
-- Si da error: copiar el renglón "#número - mensaje" y avisar.
SET NAMES utf8mb4;

-- 1) Tablas nuevas: crear si faltan y pasar todas a InnoDB.
create table if not exists `mantenimiento_tipos_maquina` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `nombre` varchar(120) not null, `descripcion` text null, `activo` tinyint(1) not null default '1', `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_tipos_maquina` engine=InnoDB;
create table if not exists `mantenimiento_tipos_registro` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `nombre` varchar(160) not null, `descripcion` text null, `es_ley` tinyint(1) not null default '0', `norma` varchar(255) null, `obligatorio` tinyint(1) not null default '1', `exige_firma` tinyint(1) not null default '1', `exige_adjunto` tinyint(1) not null default '0', `requiere_habilitacion` tinyint(1) not null default '0', `quien_completa` varchar(30) not null default 'mantenimiento', `periodicidad_valor` int unsigned null, `periodicidad_unidad` varchar(15) null, `ayuda` text null, `activo` tinyint(1) not null default '1', `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_tipos_registro` engine=InnoDB;
create table if not exists `mantenimiento_checklists` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `tipo_registro_id` bigint unsigned not null, `nombre` varchar(160) not null, `alcance` varchar(20) not null default 'tipo_maquina', `maquina_id` bigint unsigned null, `tipo_maquina_id` bigint unsigned null, `activo` tinyint(1) not null default '1', `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_checklists` engine=InnoDB;
create table if not exists `mantenimiento_checklist_revisiones` (`id` bigint unsigned not null auto_increment primary key, `checklist_id` bigint unsigned not null, `numero` int unsigned not null, `estado` varchar(15) not null default 'borrador', `contenido` longtext not null, `motivo` text null, `preparado_por` bigint unsigned null, `preparado_nombre` varchar(255) null, `aprobado_por` bigint unsigned null, `aprobado_nombre` varchar(255) null, `vigente_desde` datetime null, `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_checklist_revisiones` engine=InnoDB;
create table if not exists `mantenimiento_maquina_documentos` (`id` bigint unsigned not null auto_increment primary key, `maquina_id` bigint unsigned not null, `titulo` varchar(255) not null, `tipo` varchar(30) not null default 'manual', `url` varchar(1000) null, `archivo_ruta` varchar(255) null, `archivo_nombre` varchar(255) null, `autor_id` bigint unsigned not null, `autor_nombre` varchar(255) not null, `anulado_en` datetime null, `anulado_nombre` varchar(255) null, `motivo_anulacion` text null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_maquina_documentos` engine=InnoDB;
create table if not exists `mantenimiento_ejecuciones` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `maquina_id` bigint unsigned not null, `checklist_id` bigint unsigned not null, `revision_id` bigint unsigned not null, `revision_numero` int unsigned not null, `tipo_registro` longtext not null, `fecha` date not null, `hora` time null, `horometro` decimal(12, 1) null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `estado` varchar(15) not null default 'borrador', `resultado` varchar(10) null, `equipo_frenado` tinyint(1) not null default '0', `decision_pendiente` tinyint(1) not null default '0', `declaracion` tinyint(1) not null default '0', `firmado_en` datetime null, `firmado_nombre` varchar(255) null, `observaciones` text null, `adjunto_ruta` varchar(255) null, `adjunto_nombre` varchar(255) null, `anulado_en` datetime null, `anulado_nombre` varchar(255) null, `motivo_anulacion` text null, `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_ejecuciones` engine=InnoDB;
create table if not exists `mantenimiento_ejecucion_respuestas` (`id` bigint unsigned not null auto_increment primary key, `ejecucion_id` bigint unsigned not null, `item_clave` varchar(60) not null, `item` text not null, `respuesta` varchar(12) null, `valor` varchar(255) null, `observacion` text null, `foto_ruta` varchar(255) null, `orden_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_ejecucion_respuestas` engine=InnoDB;
create table if not exists `mantenimiento_decisiones` (`id` bigint unsigned not null auto_increment primary key, `maquina_id` bigint unsigned not null, `ejecucion_id` bigint unsigned null, `decision` varchar(20) not null, `motivo` text not null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `decidido_en` datetime not null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_decisiones` engine=InnoDB;
create table if not exists `mantenimiento_operadores` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `habilitado_autoelevador` tinyint(1) not null default '0', `fecha_capacitacion` date null, `vencimiento_revalidacion` date null, `vencimiento_apto_medico` date null, `vencimiento_credencial` date null, `observaciones` text null, `version` int unsigned not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_operadores` engine=InnoDB;
create table if not exists `mantenimiento_historial` (`id` bigint unsigned not null auto_increment primary key, `company_id` bigint unsigned not null, `entidad` varchar(40) not null, `entidad_id` bigint unsigned not null, `accion` varchar(40) not null, `detalle` text null, `user_id` bigint unsigned not null, `user_nombre` varchar(255) not null, `created_at` datetime not null) engine=InnoDB default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `mantenimiento_historial` engine=InnoDB;

-- 2) Columnas nuevas en tablas existentes.
alter table `mantenimiento_maquinas` add column if not exists `tipo_maquina_id` bigint unsigned null;
alter table `mantenimiento_maquinas` add column if not exists `serie` varchar(120) null;
alter table `mantenimiento_maquinas` add column if not exists `modelo` varchar(120) null;
alter table `mantenimiento_maquinas` add column if not exists `anio` smallint unsigned null;
alter table `mantenimiento_maquinas` add column if not exists `horometro` decimal(12, 1) null;
alter table `mantenimiento_maquinas` add column if not exists `horometro_fecha` date null;
alter table `mantenimiento_maquinas` add column if not exists `foto_ruta` varchar(255) null;
alter table `mantenimiento_maquinas` add column if not exists `qr_token` varchar(64) null;
alter table `mantenimiento_maquinas` add column if not exists `bloqueo` varchar(20) null;
alter table `mantenimiento_maquinas` add column if not exists `bloqueo_desde` datetime null;
alter table `mantenimiento_maquinas` add column if not exists `bloqueo_motivo` text null;
alter table `mantenimiento_ordenes` add column if not exists `ejecucion_id` bigint unsigned null;
alter table `mantenimiento_ordenes` add column if not exists `respuesta_id` bigint unsigned null;

-- 3) Índices.
alter table `mantenimiento_tipos_maquina` add unique if not exists `mantenimiento_tipos_maquina_company_id_nombre_unique`(`company_id`, `nombre`);
alter table `mantenimiento_tipos_maquina` add index if not exists `mantenimiento_tipos_maquina_company_id_index`(`company_id`);
alter table `mantenimiento_tipos_registro` add unique if not exists `mantenimiento_tipos_registro_company_id_nombre_unique`(`company_id`, `nombre`);
alter table `mantenimiento_tipos_registro` add index if not exists `mantenimiento_tipos_registro_company_id_index`(`company_id`);
alter table `mantenimiento_checklists` add unique if not exists `mantenimiento_checklists_company_id_nombre_unique`(`company_id`, `nombre`);
alter table `mantenimiento_checklists` add index if not exists `mantenimiento_checklists_company_id_index`(`company_id`);
alter table `mantenimiento_checklist_revisiones` add unique if not exists `mantenimiento_checklist_revisiones_checklist_id_numero_unique`(`checklist_id`, `numero`);
alter table `mantenimiento_checklist_revisiones` add index if not exists `mantenimiento_checklist_revisiones_estado_index`(`estado`);
alter table `mantenimiento_maquinas` add unique if not exists `mantenimiento_maquinas_qr_token_unique`(`qr_token`);
alter table `mantenimiento_maquinas` add index if not exists `mantenimiento_maquinas_bloqueo_index`(`bloqueo`);
alter table `mantenimiento_ejecuciones` add index if not exists `mantenimiento_ejecuciones_maquina_id_checklist_id_fecha_index`(`maquina_id`, `checklist_id`, `fecha`);
alter table `mantenimiento_ejecuciones` add index if not exists `mantenimiento_ejecuciones_company_id_index`(`company_id`);
alter table `mantenimiento_ejecuciones` add index if not exists `mantenimiento_ejecuciones_fecha_index`(`fecha`);
alter table `mantenimiento_ejecuciones` add index if not exists `mantenimiento_ejecuciones_estado_index`(`estado`);
alter table `mantenimiento_ejecucion_respuestas` add unique if not exists `mant_resp_ejecucion_item_unique`(`ejecucion_id`, `item_clave`);
alter table `mantenimiento_ordenes` add index if not exists `mantenimiento_ordenes_ejecucion_id_index`(`ejecucion_id`);
alter table `mantenimiento_operadores` add unique if not exists `mantenimiento_operadores_company_id_user_id_unique`(`company_id`, `user_id`);
alter table `mantenimiento_operadores` add index if not exists `mantenimiento_operadores_company_id_index`(`company_id`);
alter table `mantenimiento_historial` add index if not exists `mantenimiento_historial_entidad_entidad_id_index`(`entidad`, `entidad_id`);
alter table `mantenimiento_historial` add index if not exists `mantenimiento_historial_company_id_index`(`company_id`);

-- 4) Claves foráneas (ahora que todas las tablas son InnoDB).
alter table `mantenimiento_checklists` add constraint `mantenimiento_checklists_tipo_registro_id_foreign` foreign key if not exists (`tipo_registro_id`) references `mantenimiento_tipos_registro` (`id`) on delete restrict;
alter table `mantenimiento_checklists` add constraint `mantenimiento_checklists_maquina_id_foreign` foreign key if not exists (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;
alter table `mantenimiento_checklists` add constraint `mantenimiento_checklists_tipo_maquina_id_foreign` foreign key if not exists (`tipo_maquina_id`) references `mantenimiento_tipos_maquina` (`id`) on delete restrict;
alter table `mantenimiento_checklist_revisiones` add constraint `mantenimiento_checklist_revisiones_checklist_id_foreign` foreign key if not exists (`checklist_id`) references `mantenimiento_checklists` (`id`) on delete restrict;
alter table `mantenimiento_maquinas` add constraint `mantenimiento_maquinas_tipo_maquina_id_foreign` foreign key if not exists (`tipo_maquina_id`) references `mantenimiento_tipos_maquina` (`id`) on delete restrict;
alter table `mantenimiento_maquina_documentos` add constraint `mantenimiento_maquina_documentos_maquina_id_foreign` foreign key if not exists (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;
alter table `mantenimiento_ejecuciones` add constraint `mantenimiento_ejecuciones_maquina_id_foreign` foreign key if not exists (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;
alter table `mantenimiento_ejecuciones` add constraint `mantenimiento_ejecuciones_checklist_id_foreign` foreign key if not exists (`checklist_id`) references `mantenimiento_checklists` (`id`) on delete restrict;
alter table `mantenimiento_ejecuciones` add constraint `mantenimiento_ejecuciones_revision_id_foreign` foreign key if not exists (`revision_id`) references `mantenimiento_checklist_revisiones` (`id`) on delete restrict;
alter table `mantenimiento_ejecucion_respuestas` add constraint `mantenimiento_ejecucion_respuestas_ejecucion_id_foreign` foreign key if not exists (`ejecucion_id`) references `mantenimiento_ejecuciones` (`id`) on delete restrict;
alter table `mantenimiento_decisiones` add constraint `mantenimiento_decisiones_maquina_id_foreign` foreign key if not exists (`maquina_id`) references `mantenimiento_maquinas` (`id`) on delete restrict;

-- 5) Registrar la migración si no estaba.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_26_100000_mantenimiento_fase1', x.lote FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS lote FROM `migrations`) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_26_100000_mantenimiento_fase1');

-- Control: todas deben decir InnoDB.
SELECT table_name AS tabla, engine AS motor FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'mantenimiento%' ORDER BY table_name;

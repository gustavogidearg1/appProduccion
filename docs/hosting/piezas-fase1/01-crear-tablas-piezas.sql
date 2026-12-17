-- Identificar pieza - Fase 1: tablas del catálogo.
-- Ejecutar UNA SOLA VEZ en la base PROPIA de Producción (nunca Club ni Cotizador).
-- Si las tablas ya existen, este script se detiene con error y no cambia nada.

CREATE TABLE `piezas` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cod` varchar(30) NOT NULL,
  `imagen_ruta` varchar(255) DEFAULT NULL,
  `imagen_hash` varchar(64) DEFAULT NULL,
  `descriptor_json` json DEFAULT NULL,
  `descriptor_texto` text DEFAULT NULL,
  `activa` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `piezas_cod_unique` (`cod`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pieza_destinos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pieza_id` bigint unsigned NOT NULL,
  `cod_madre` varchar(30) DEFAULT NULL,
  `desc_madre` varchar(255) DEFAULT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `espesor` varchar(50) DEFAULT NULL,
  `destino` varchar(100) DEFAULT NULL,
  `cod_conjunto` varchar(30) DEFAULT NULL,
  `conjunto` varchar(255) DEFAULT NULL,
  `nota_control` varchar(500) DEFAULT NULL,
  `fila_excel` int unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pieza_destinos_pieza_id_cod_madre_index` (`pieza_id`, `cod_madre`),
  CONSTRAINT `pieza_destinos_pieza_id_foreign` FOREIGN KEY (`pieza_id`) REFERENCES `piezas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pieza_identificaciones` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `foto_ruta` varchar(255) NOT NULL,
  `estado` varchar(10) NOT NULL,
  `codigo` varchar(30) DEFAULT NULL,
  `candidatos` json DEFAULT NULL,
  `respuesta_json` json DEFAULT NULL,
  `modelo` varchar(60) DEFAULT NULL,
  `tokens_entrada` int unsigned NOT NULL DEFAULT 0,
  `tokens_salida` int unsigned NOT NULL DEFAULT 0,
  `confirmada` tinyint(1) DEFAULT NULL,
  `codigo_correcto` varchar(30) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pieza_identificaciones_company_id_created_at_index` (`company_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registra la migración como aplicada, así un futuro "php artisan migrate" no intenta crearlas de nuevo.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_02_100000_create_piezas', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;

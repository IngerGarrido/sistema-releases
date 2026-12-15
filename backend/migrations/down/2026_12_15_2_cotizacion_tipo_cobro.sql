-- Revierte 2026_12_15_2_cotizacion_tipo_cobro.sql (ejecutar a mano).
ALTER TABLE `cotizaciones` DROP COLUMN `tipo_cobro`;
DELETE FROM `migraciones` WHERE archivo = '2026_12_15_2_cotizacion_tipo_cobro.sql';

-- Revierte 2026_12_05_1_cuota_etiqueta.sql (ejecutar a mano).
ALTER TABLE `pago_cuotas` DROP COLUMN `etiqueta`;
DELETE FROM `migraciones` WHERE archivo = '2026_12_05_1_cuota_etiqueta.sql';

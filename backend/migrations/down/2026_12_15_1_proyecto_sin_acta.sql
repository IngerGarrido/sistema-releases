-- Revierte 2026_12_15_1_proyecto_sin_acta.sql (ejecutar a mano).
ALTER TABLE `proyectos` DROP COLUMN `sin_acta`;
DELETE FROM `migraciones` WHERE archivo = '2026_12_15_1_proyecto_sin_acta.sql';

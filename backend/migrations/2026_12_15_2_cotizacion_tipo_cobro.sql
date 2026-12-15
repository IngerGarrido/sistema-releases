-- Tipo de cobro de la cotización: con boleta («Por emitir» hasta poner N° y fecha) o
-- pago directo («Por cobrar» desde ya). Al aceptarse, el proyecto crea su cobro con este tipo
-- (lib/proyecto_desde_cotizacion.php). Las existentes quedan en 'boleta', como hasta ahora.
-- Revertir: migrations/down/2026_12_15_2_cotizacion_tipo_cobro.sql

ALTER TABLE `cotizaciones`
  ADD COLUMN `tipo_cobro` ENUM('boleta','directo') NOT NULL DEFAULT 'boleta';

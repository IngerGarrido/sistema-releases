-- Etiqueta de la cuota: qué se cobra con ella («Inicio · 50 %», «Etapa 1 · entrega»).
-- La pone el sistema al crear el proyecto desde la cotización (según la forma de pago)
-- y se puede editar en Pagos. Así el N.º de boleta queda solo para el número real.
-- Solo AGREGA una columna vacía: no toca datos existentes.
-- Revertir: migrations/down/2026_12_05_1_cuota_etiqueta.sql

ALTER TABLE `pago_cuotas`
  ADD COLUMN `etiqueta` VARCHAR(80) DEFAULT NULL;

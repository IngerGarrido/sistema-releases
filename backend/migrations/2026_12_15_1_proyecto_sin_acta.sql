-- «Entregado sin acta»: Inger marca que un proyecto terminado no lleva acta de entrega
-- (deja de aparecer «Por entregar»). La regla completa está en lib/acta.php.
-- Solo AGREGA una columna en 0: no toca datos existentes.
-- Revertir: migrations/down/2026_12_15_1_proyecto_sin_acta.sql

ALTER TABLE `proyectos`
  ADD COLUMN `sin_acta` TINYINT(1) NOT NULL DEFAULT 0;

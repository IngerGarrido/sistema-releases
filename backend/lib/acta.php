<?php
/**
 * ¿El proyecto lleva acta de entrega? Única regla (lista, ficha del cliente,
 * ficha del proyecto, Panel y selector de Entregas). No llevan acta:
 *   - mantenciones y renovaciones (por tipo o nombre),
 *   - los trabajos de clientes tipo Agencia (la agencia entrega a su cliente),
 *   - los que Inger marcó «Entregado sin acta» (proyectos.sin_acta = 1).
 * Si el proyecto ya tiene un acta, manda el acta (eso lo decide quien muestra).
 * El frontend lee el campo calculado `no_lleva_acta` (helpers.sinActa).
 */
declare(strict_types=1);

/** ¿Existe proyectos.sin_acta? (antes de correr la migración 2026_12_15_1 no). */
function actaColumnaManual(PDO $db): bool {
    static $hay = null;
    if ($hay === null) {
        try { $hay = (bool)$db->query("SHOW COLUMNS FROM proyectos LIKE 'sin_acta'")->fetch(); }
        catch (Throwable $e) { $hay = false; }
    }
    return $hay;
}

/** Expresión SQL (0/1) «no lleva acta». $p = alias de proyectos, $c = alias de clientes. */
function sqlNoLlevaActa(PDO $db, string $p = 'p', string $c = 'c'): string {
    $manual = actaColumnaManual($db) ? "$p.sin_acta = 1 OR " : '';
    return "($manual$c.tipo = 'Agencia'"
         . " OR CONCAT(COALESCE($p.tipo_proyecto, ''), ' ', COALESCE($p.nombre, '')) REGEXP 'mantenci|renovaci')";
}

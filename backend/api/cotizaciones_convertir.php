<?php
/**
 * Convierte una cotización aceptada en un proyecto.
 * POST { id, sitio_id? }
 *
 * Desde 2026-12-05 el proyecto se crea solo al quedar Aceptada; este endpoint queda
 * para las cotizaciones antiguas («Falta proyecto») y para elegir el sitio a mano.
 * La lógica vive en lib/proyecto_desde_cotizacion.php (una sola para todos los caminos):
 * líneas con el precio cotizado y cuotas en Pagos según la forma de pago.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/proyecto_desde_cotizacion.php';
cors();
$db = getDB();
$user = requireAuth();

$input = body();
$cotizacion_id = (int)($input['id'] ?? 0);
$sitio_id      = !empty($input['sitio_id']) ? (int)$input['sitio_id'] : null;

if (!$cotizacion_id) {
    err('ID de cotización requerido');
}

try {
    $r = proyectoDesdeCotizacion($db, $cotizacion_id, $sitio_id, (int)$user['id']);
    if (!$r['creado']) err('Esta cotización ya está vinculada a un proyecto.');
    ok(['proyecto_id' => $r['proyecto_id'], 'total' => $r['total'], 'cuotas' => $r['cuotas']]);
} catch (RuntimeException $e) {
    err($e->getMessage(), $e->getMessage() === 'Cotización no encontrada' ? 404 : 400);
} catch (Throwable $e) {
    errSafe($e, 500, 'cotizaciones_convertir');
}

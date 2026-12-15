<?php
/**
 * Proyecto desde una cotización aceptada: lo crea igual que uno hecho a mano en
 * Proyectos, con sus cuotas en Pagos según la forma de pago.
 *
 * Lo llaman:
 *   - la aprobación en línea del cliente (publico/cotizacion.php),
 *   - el cambio de estado a Aceptada en el panel (api/cotizaciones.php),
 *   - el botón «Generar proyecto» de las cotizaciones antiguas (api/cotizaciones_convertir.php),
 *   - Sistema → Revisar datos (cotizaciones aceptadas sin proyecto).
 *
 * Es interno: no envía nada al cliente.
 */
declare(strict_types=1);

/** Máximo de cuotas que se arman solas; con más, queda una sola por el total. */
const PDC_MAX_CUOTAS = 12;

/**
 * Cuotas a partir de la forma de pago escrita en la cotización.
 *
 *   «Pago único» / sin porcentajes ............ 1 cuota por el total
 *   «50 % de pie y 50 % al final» ............. 2 cuotas (inicio / entrega)
 *   «30 % de pie…» ............................. 30 % y el resto
 *   «40 % / 30 % / 30 %» (suman 100) .......... una cuota por porcentaje
 *   Por etapas (la forma dice «etapa» o «fase» y hay ítems «Etapa 1…», «Fase 2…»):
 *     dos cuotas por etapa (inicio / entrega) sobre el valor de cada una.
 *
 * Si no se entiende, devuelve una sola cuota por el total: nunca inventa montos.
 * La suma de las cuotas es siempre exactamente $total.
 *
 * @param array<int, array{descripcion:string, subtotal:float|int}> $items ítems ya con descuento
 * @return array<int, array{monto:int, etiqueta:string}>
 */
function cotCuotasDesdeFormaPago(?string $forma, array $items, int $total): array {
    if ($total <= 0) return [];
    $una = [['monto' => $total, 'etiqueta' => '']];
    $f = mb_strtolower(trim((string)$forma));
    if ($f === '') return $una;

    // Porcentajes escritos, en orden («50 %», «50%», «33,3 %»).
    preg_match_all('/(\d{1,3}(?:[.,]\d+)?)\s*%/u', $f, $m);
    $pcts = array_map(fn($x) => (float)str_replace(',', '.', $x), $m[1]);

    // ── Por etapas ──
    if (preg_match('/\b(etapa|fase)s?\b/u', $f)) {
        $etapas = [];
        $otros = 0.0;
        foreach ($items as $it) {
            $sub = (float)($it['subtotal'] ?? 0);
            if ($sub <= 0) continue;
            if (preg_match('/^\s*((?:etapa|fase)\s*\d+)/iu', (string)($it['descripcion'] ?? ''), $mm)) {
                $nombre = mb_convert_case(mb_strtolower(preg_replace('/\s+/', ' ', $mm[1])), MB_CASE_TITLE, 'UTF-8');
                $etapas[$nombre] = ($etapas[$nombre] ?? 0) + $sub;
            } else {
                $otros += $sub;
            }
        }
        if (count($etapas) >= 1 && count($etapas) * 2 + ($otros > 0 ? 1 : 0) <= PDC_MAX_CUOTAS) {
            // % al iniciar cada etapa: el primero escrito si es válido; si no, 50.
            $ini = ($pcts && $pcts[0] > 0 && $pcts[0] < 100) ? $pcts[0] : 50.0;
            $cuotas = [];
            foreach ($etapas as $nombre => $sub) {
                $a = (int)round($sub * $ini / 100);
                $cuotas[] = ['monto' => $a, 'etiqueta' => "$nombre · inicio"];
                $cuotas[] = ['monto' => (int)round($sub) - $a, 'etiqueta' => "$nombre · entrega"];
            }
            if ($otros > 0) $cuotas[] = ['monto' => (int)round($otros), 'etiqueta' => 'Otros'];
            return pdcCuadrar($cuotas, $total);
        }
        return $una;   // dice «etapas» pero los ítems no lo muestran: no se adivina
    }

    // ── Varios porcentajes que suman 100 ──
    if (count($pcts) >= 2 && count($pcts) <= PDC_MAX_CUOTAS && abs(array_sum($pcts) - 100) < 0.01) {
        $n = count($pcts);
        $cuotas = [];
        foreach ($pcts as $i => $p) {
            $etq = $n === 2 ? ($i === 0 ? 'Inicio' : 'Entrega') : 'Cuota ' . ($i + 1);
            $cuotas[] = ['monto' => (int)round($total * $p / 100), 'etiqueta' => $etq . ' · ' . pdcPct($p)];
        }
        return pdcCuadrar($cuotas, $total);
    }

    // ── Un solo porcentaje («50 % de pie», «30 % al comenzar»): ese y el resto ──
    if (count($pcts) === 1 && $pcts[0] > 0 && $pcts[0] < 100) {
        $a = (int)round($total * $pcts[0] / 100);
        return pdcCuadrar([
            ['monto' => $a, 'etiqueta' => 'Inicio · ' . pdcPct($pcts[0])],
            ['monto' => $total - $a, 'etiqueta' => 'Entrega · ' . pdcPct(100 - $pcts[0])],
        ], $total);
    }

    return $una;
}

/** «50 %», «33,3 %». */
function pdcPct(float $p): string {
    return rtrim(rtrim(number_format($p, 1, ',', ''), '0'), ',') . ' %';
}

/** Quita cuotas en cero y ajusta la última para que la suma sea exactamente $total. */
function pdcCuadrar(array $cuotas, int $total): array {
    $cuotas = array_values(array_filter($cuotas, fn($c) => $c['monto'] > 0));
    if (!$cuotas) return [['monto' => $total, 'etiqueta' => '']];
    $dif = $total - array_sum(array_column($cuotas, 'monto'));
    $ult = count($cuotas) - 1;
    $cuotas[$ult]['monto'] += $dif;
    if ($cuotas[$ult]['monto'] <= 0) return [['monto' => $total, 'etiqueta' => '']];
    return $cuotas;
}

/**
 * Crea el proyecto de una cotización (con sus líneas y sus cuotas en Pagos) y la deja
 * vinculada y Aceptada. Si la cotización ya tiene proyecto, no crea nada.
 *
 * @return array{proyecto_id:int, total:int, cuotas:int, creado:bool, nombre:string}
 * @throws RuntimeException con un mensaje para mostrar (no encontrada, sitio de otro cliente)
 */
function proyectoDesdeCotizacion(PDO $db, int $cotizacionId, ?int $sitioId = null, ?int $usuarioId = null): array {
    $propia = !$db->inTransaction();
    if ($propia) $db->beginTransaction();
    try {
        // Bloqueada (FOR UPDATE): un doble clic, o la aprobación y el panel a la
        // vez, no generan dos proyectos.
        $st = $db->prepare("SELECT * FROM cotizaciones WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $st->execute([$cotizacionId]);
        $cot = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cot) throw new RuntimeException('Cotización no encontrada');
        if (!empty($cot['proyecto_id'])) {
            if ($propia) $db->commit();
            return ['proyecto_id' => (int)$cot['proyecto_id'], 'total' => 0, 'cuotas' => 0, 'creado' => false, 'nombre' => ''];
        }
        $clienteId = (int)$cot['cliente_id'];

        // El sitio (si viene) debe ser del mismo cliente.
        if ($sitioId) {
            $chk = $db->prepare("SELECT 1 FROM sitios WHERE id = ? AND cliente_id = ? AND deleted_at IS NULL");
            $chk->execute([$sitioId, $clienteId]);
            if (!$chk->fetchColumn()) throw new RuntimeException('El sitio elegido no pertenece al cliente de la cotización.');
        }

        // Ítems: Neto = Σ cantidad × precio; Total = neto × (1 − %descuento_global)
        $si = $db->prepare("SELECT descripcion, cantidad, precio_unitario, servicio_id FROM cotizacion_items WHERE cotizacion_id = ? ORDER BY orden");
        $si->execute([$cotizacionId]);
        $items = $si->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $neto = 0.0;
        foreach ($items as $it) $neto += (float)$it['cantidad'] * (float)$it['precio_unitario'];
        $pctDcto = (float)($cot['descuento_global'] ?? 0);
        $factor = 1 - $pctDcto / 100;
        $total = (int)round($neto * $factor);

        // Descripción del proyecto = listado de ítems.
        $clp = fn($n) => '$ ' . number_format((float)$n, 0, ',', '.');
        $lineasDesc = [];
        foreach ($items as $it) {
            $cant = (float)$it['cantidad'];
            $lineasDesc[] = '• ' . (rtrim(rtrim((string)$cant, '0'), '.') ?: '0') . ' × ' . trim((string)$it['descripcion'])
                          . ' — ' . $clp($cant * (float)$it['precio_unitario']);
        }
        if ($pctDcto > 0) {
            $lineasDesc[] = ($cot['descuento_global_tipo'] ?? 'porcentaje') === 'fijo'
                ? 'Descuento global aplicado: ' . $clp(round($neto * $pctDcto / 100))
                : 'Descuento global aplicado: ' . rtrim(rtrim(number_format($pctDcto, 4, '.', ''), '0'), '.') . '%';
        }
        $numero = (string)($cot['numero'] ?? ('#' . $cot['id']));
        $descProyecto = "Generado desde cotización {$numero}\n\n" . implode("\n", $lineasDesc);

        // Nombre: el título de la cotización si lo tiene; si no, el primer ítem; si no, el número.
        $nombre = trim((string)($cot['titulo'] ?? ''));
        if ($nombre === '') {
            $primero = trim((string)($items[0]['descripcion'] ?? ''));
            $nombre = $primero !== '' && count($items) === 1 ? mb_substr($primero, 0, 120) : ('Proyecto ' . $numero);
        }

        // Líneas del proyecto con el precio cotizado.
        //  - Con servicio: una fila por servicio (UNIQUE proyecto+servicio); si se repite,
        //    se suman cantidades y se conserva el subtotal.
        //  - Sin servicio: línea libre con la descripción del ítem.
        //  proyecto_servicios.cantidad es entera: con decimales (1,5 h) se guarda 1 × subtotal.
        $lineas = [];
        $porSvc = [];
        foreach ($items as $it) {
            $cant = (float)$it['cantidad'];
            $sub = $cant * (float)$it['precio_unitario'];
            if ($cant <= 0) continue;
            $sid = !empty($it['servicio_id']) ? (int)$it['servicio_id'] : 0;
            if ($sid > 0) {
                if (isset($porSvc[$sid])) {
                    $lineas[$porSvc[$sid]]['cant'] += $cant;
                    $lineas[$porSvc[$sid]]['sub'] += $sub;
                } else {
                    $porSvc[$sid] = count($lineas);
                    $lineas[] = ['sid' => $sid, 'nombre' => null, 'cant' => $cant, 'sub' => $sub];
                }
            } else {
                $n = trim((string)$it['descripcion']);
                if ($n === '') continue;
                $lineas[] = ['sid' => null, 'nombre' => mb_substr($n, 0, 200), 'cant' => $cant, 'sub' => $sub];
            }
        }

        $db->prepare("INSERT INTO proyectos (nombre, cliente_id, sitio_id, servicio_id, presupuesto, estado, fecha_inicio, descripcion, created_at)
                      VALUES (?, ?, ?, ?, ?, 'En curso', CURDATE(), ?, NOW())")
           ->execute([$nombre, $clienteId, $sitioId, array_key_first($porSvc), $total, $descProyecto]);
        $proyectoId = (int)$db->lastInsertId();

        if ($lineas) {
            $ins = $db->prepare("INSERT INTO proyecto_servicios (proyecto_id, servicio_id, nombre, cantidad, precio_unitario, orden) VALUES (?, ?, ?, ?, ?, ?)");
            $orden = 0;
            foreach ($lineas as $l) {
                $entera = abs($l['cant'] - round($l['cant'])) < 0.0001;
                $cant = $entera ? max(1, (int)round($l['cant'])) : 1;
                $ins->execute([$proyectoId, $l['sid'], $l['nombre'], $cant, (int)round($entera ? $l['sub'] / $cant : $l['sub']), $orden++]);
            }
        }

        // Cobro en Pagos: cuotas según la forma de pago. Con boleta → «Por emitir» hasta
        // poner N° y fecha; pago directo → «Por cobrar» desde ya (cotizaciones.tipo_cobro).
        $tipoCobro = ($cot['tipo_cobro'] ?? 'boleta') === 'directo' ? 'directo' : 'boleta';
        $cuotas = cotCuotasDesdeFormaPago(
            (string)($cot['forma_pago'] ?? ''),
            array_map(fn($it) => ['descripcion' => (string)$it['descripcion'],
                                  'subtotal' => (float)$it['cantidad'] * (float)$it['precio_unitario'] * $factor], $items),
            $total
        );
        if ($cuotas) {
            $db->prepare("INSERT INTO pagos (cliente_id, proyecto_id, descripcion, monto_total, tipo_pago) VALUES (?, ?, ?, ?, ?)")
               ->execute([$clienteId, $proyectoId, $nombre, $total, $tipoCobro]);
            $pagoId = (int)$db->lastInsertId();
            $insC = $db->prepare("INSERT INTO pago_cuotas (pago_id, numero_cuota, boleta_monto, pago_monto, estado, tipo_pago)
                                  VALUES (?, ?, ?, 0, 'Pendiente', ?)");
            foreach ($cuotas as $i => $c) {
                $insC->execute([$pagoId, $i + 1, $c['monto'], $tipoCobro]);
                pdcEtiquetaCuota($db, (int)$db->lastInsertId(), $c['etiqueta']);
            }
        }

        $db->prepare("UPDATE cotizaciones SET proyecto_id = ?, estado = 'Aceptada' WHERE id = ?")->execute([$proyectoId, $cotizacionId]);

        if (function_exists('audit')) {
            try { audit($db, $usuarioId ?: 0, 'CREATE', 'proyectos', "Proyecto #{$proyectoId} generado desde cotización #{$cotizacionId}", $proyectoId); }
            catch (Throwable $e) { /* la auditoría no impide crear el proyecto */ }
        }
        if ($propia) $db->commit();
        return ['proyecto_id' => $proyectoId, 'total' => $total, 'cuotas' => count($cuotas), 'creado' => true, 'nombre' => $nombre];
    } catch (Throwable $e) {
        if ($propia && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/**
 * Guarda la etiqueta de una cuota («Etapa 1 · inicio»). Va aparte y no lanza: si la
 * migración 2026_12_05_1_cuota_etiqueta aún no corrió, la cuota se guarda igual, sin etiqueta.
 */
function pdcEtiquetaCuota(PDO $db, int $cuotaId, ?string $etiqueta): void {
    static $hay = null;
    if ($hay === false) return;
    try {
        if ($hay === null) {
            $hay = (bool)$db->query("SHOW COLUMNS FROM pago_cuotas LIKE 'etiqueta'")->fetch();
            if (!$hay) return;
        }
        $e = mb_substr(trim((string)$etiqueta), 0, 80);
        $db->prepare("UPDATE pago_cuotas SET etiqueta = ? WHERE id = ?")->execute([$e !== '' ? $e : null, $cuotaId]);
    } catch (Throwable $e) { /* sin columna: sigue sin etiqueta */ }
}

/**
 * Tras quedar Aceptada: crea el proyecto si falta y deja el aviso en la campana.
 * No lanza (la aprobación del cliente nunca debe fallar por esto): si no se pudo,
 * queda el aviso «falta crear el proyecto» con el enlace para generarlo a mano.
 * @return ?array el resultado de proyectoDesdeCotizacion(), o null si falló
 */
function proyectoAlAceptar(PDO $db, int $cotizacionId, string $numero, string $cliente, ?int $usuarioId = null): ?array {
    try {
        $r = proyectoDesdeCotizacion($db, $cotizacionId, null, $usuarioId);
        if ($r['creado']) {
            $n = $r['cuotas'];
            $msg = mb_substr("Se creó el proyecto «{$r['nombre']}» ({$cliente}) desde la {$numero}"
                 . ($n > 0 ? ', con ' . $n . ($n === 1 ? ' cuota' : ' cuotas') . ' en Pagos' : ''), 0, 500);
            try {
                $db->prepare("INSERT INTO notificaciones (usuario_id, tipo, mensaje, link) VALUES (NULL, 'info', ?, ?)")
                   ->execute([$msg, 'proyectos:' . $r['proyecto_id']]);
            } catch (Throwable $e) { /* el aviso no impide nada */ }
        }
        return $r;
    } catch (Throwable $e) {
        if (function_exists('logError')) logError('proyecto al aceptar', ['cotizacion' => $cotizacionId, 'message' => $e->getMessage()]);
        try {
            $db->prepare("INSERT INTO notificaciones (usuario_id, tipo, mensaje, link) VALUES (NULL, 'warning', ?, ?)")
               ->execute([mb_substr("No se pudo crear solo el proyecto de la {$numero}: créalo desde la cotización", 0, 500), 'cotizaciones:generar-' . $cotizacionId]);
        } catch (Throwable $e2) { /* nada */ }
        return null;
    }
}

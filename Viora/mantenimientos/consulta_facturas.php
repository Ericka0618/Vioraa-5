<?php
// Consulta de facturas guardadas: listado con filtros y detalle por factura.
if (session_status() === PHP_SESSION_NONE) session_start();
$_SESSION['ecf_csrf'] ??= bin2hex(random_bytes(32));
require_once __DIR__ . '/../conf/conexion.php';

if (empty($_SESSION['logged_in'])) { header('Location: ../login/login.php'); exit; }

function esc($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function pesos($n) { return 'RD$ ' . number_format((float)$n, 2); }
function icono_ojo(string $url, string $titulo): string
{
    return '<a class="cf-icono" href="' . esc($url) . '" target="_blank" rel="noopener" title="' . esc($titulo) . '" aria-label="' . esc($titulo) . '">'
        . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/></svg></a>';
}

$idUsuario = (int)($_SESSION['id_usuarios'] ?? $_SESSION['id_usuario'] ?? 0);
$usuario = (string)($_SESSION['usuario'] ?? '');
$menuActivo = 'facturacion';

$q = trim((string)($_GET['q'] ?? ''));
$periodo = trim((string)($_GET['periodo'] ?? ''));
$estado = trim((string)($_GET['estado'] ?? ''));
$desde = trim((string)($_GET['desde'] ?? ''));
$hasta = trim((string)($_GET['hasta'] ?? ''));
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$offset = ($pagina - 1) * 100;
// Validar fechas sin usar variables variables
foreach (['desde' => &$desde, 'hasta' => &$hasta] as $campo => $ref) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ref);
    if (!$d || $d->format('Y-m-d') !== $ref) $ref = '';
}
unset($ref);
$idFactura = (int)($_GET['id'] ?? 0);

if (!in_array($estado, ['Pendiente', 'Parcial', 'Pagada', 'Vencida', 'Anulada'], true)) $estado = '';
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodo)) $periodo = '';

$joins = "FROM factura f
          LEFT JOIN persona p ON p.id_personas = f.persona_id
          LEFT JOIN contrato ct ON ct.id_contratos = f.contrato_id
          LEFT JOIN apartamento a ON a.id_apartamentos = ct.apartamento_id
          LEFT JOIN edificio e ON e.id_edificios = a.edificio_id
          LEFT JOIN factura_ecf fe ON fe.factura_id = f.id_facturas";

try {
    require_once __DIR__ . '/factura_acceso.php';
    $identidad = factura_identidad($conexion);
    require_once __DIR__ . '/../conf/trazabilidad.php';
    $verTrazabilidad = $identidad['admin'] && !empty(trazabilidad_identidad($conexion)['admin']);
    $esMisFacturas = defined('VIORA_MIS_FACTURAS');
    if (!$esMisFacturas && !$identidad['admin']) { http_response_code(403); exit('Acceso exclusivo del administrador.'); }
    $propietarioSql = $identidad['admin'] ? '' : ' AND f.persona_id=' . (int)$identidad['persona_id'];
    $detalle = null;
    $conceptos = [];
    $pagos = [];
    $notas = [];
    $facturas = [];

    if ($idFactura > 0) {
        $st = $conexion->prepare("SELECT f.*, p.nombres, p.apellidos, p.cedula, p.telefono, p.correo,
                                         ct.id_contratos, ct.numero_contrato, a.numero AS apto, e.nombre AS edificio,
                                         fe.id_factura_ecf, fe.encf, fe.estado AS ecf_estado, fe.codigo_seguridad, fe.dgii_url,
                                         fe.error_mensaje, fe.fecha_envio, fe.ecf_api_id, fe.tipo_ecf
                                  $joins
                                  WHERE f.id_facturas = ? $propietarioSql LIMIT 1");
        $st->bind_param('i', $idFactura);
        $st->execute();
        $detalle = $st->get_result()->fetch_assoc();
        $st->close();

        if (!$detalle) { http_response_code(404); }
        if ($detalle) {
            $st = $conexion->prepare("SELECT concepto, descripcion, periodo, monto FROM factura_detalle
                                      WHERE factura_id = ? AND activo = 1 ORDER BY id_detalles");
            $st->bind_param('i', $idFactura);
            $st->execute();
            $conceptos = $st->get_result()->fetch_all(MYSQLI_ASSOC);
            $st->close();

            $st = $conexion->prepare("SELECT fecha_pago, monto, metodo_pago, referencia, observaciones
                                      FROM factura_pago WHERE factura_id = ? ORDER BY fecha_pago, id_pagos");
            $st->bind_param('i', $idFactura);
            $st->execute();
            $pagos = $st->get_result()->fetch_all(MYSQLI_ASSOC);
            $st->close();

            $st = $conexion->prepare("SELECT id_factura_ecf_nota, codigo_modificacion, encf_modificado, encf, estado,
                                             monto_centavos, error_mensaje, fecha_registro
                                      FROM factura_ecf_nota WHERE factura_id = ? ORDER BY id_factura_ecf_nota");
            $st->bind_param('i', $idFactura);
            $st->execute();
            $notas = $st->get_result()->fetch_all(MYSQLI_ASSOC);
            $st->close();
        }
    } else {
        $where = ['1=1' . $propietarioSql];
        $params = [];
        $types = '';

        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = "(CONCAT_WS(' ', p.nombres, p.apellidos) LIKE ? OR p.cedula LIKE ? OR f.numero_documento LIKE ?)";
            array_push($params, $like, $like, $like);
            $types .= 'sss';
        }
        if ($periodo !== '') {
            $where[] = 'f.periodo = ?';
            $params[] = $periodo;
            $types .= 's';
        }
        if ($estado !== '') {
            $where[] = "(CASE WHEN f.estado <> 'Anulada' AND f.saldo_pendiente > 0 AND f.fecha_vencimiento < CURRENT_DATE THEN 'Vencida' ELSE f.estado END) = ?";
            $params[] = $estado;
            $types .= 's';
        }

        foreach (['desde' => '>=', 'hasta' => '<='] as $campo => $op) {
            if ($$campo !== '') { $where[] = 'f.fecha ' . $op . ' ?'; $params[] = $$campo; $types .= 's'; }
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        // MySQL no permite bind_param para LIMIT/OFFSET, validar offset después de cálculo int
        $sql = "SELECT f.id_facturas, f.numero_documento, f.periodo, f.fecha, f.total, f.monto_pagado,
                       f.saldo_pendiente, f.estado, f.fecha_vencimiento, (SELECT GROUP_CONCAT(DISTINCT fd.concepto ORDER BY fd.concepto SEPARATOR ', ') FROM factura_detalle fd WHERE fd.factura_id=f.id_facturas AND fd.activo=1) AS conceptos, p.nombres, p.apellidos, p.cedula, a.numero AS apto,
                       e.nombre AS edificio, fe.estado AS ecf_estado, fe.id_factura_ecf, fe.encf
                $joins $whereSql
                ORDER BY f.fecha_registro DESC, f.id_facturas DESC LIMIT 101 OFFSET " . (int)$offset;

        $st = $conexion->prepare($sql);
        if ($params) $st->bind_param($types, ...$params);
        $st->execute();
        $facturas = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
    }
} catch (Throwable $ex) {
    error_log('VIORA consulta_facturas: ' . $ex->getMessage());
    http_response_code(500);
    exit('No se pudieron consultar las facturas.');
}

$hayMas = count($facturas) > 100;
if ($hayMas) array_pop($facturas);
foreach ($facturas as &$f) {
    if ($f['estado'] !== 'Anulada' && (float)$f['saldo_pendiente'] > 0 && !empty($f['fecha_vencimiento']) && $f['fecha_vencimiento'] < date('Y-m-d')) $f['estado'] = 'Vencida';
}
unset($f);
$totalFiltrado = 0; $pagadoFiltrado = 0; $saldoFiltrado = 0;
foreach ($facturas as $f) {
    if ($f['estado'] === 'Anulada') continue;
    $totalFiltrado += (float)$f['total'];
    $pagadoFiltrado += (float)$f['monto_pagado'];
    $saldoFiltrado += (float)$f['saldo_pendiente'];
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $detalle ? 'Factura ' . esc($detalle['numero_documento']) : 'Consulta de facturas' ?> | VIORA</title>
<link rel="stylesheet" href="../estilos/styleP.css?v=11">
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f5;color:#1a1a1a;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','Roboto','Oxygen','Ubuntu','Cantarell','Helvetica Neue',sans-serif}
.diseño{display:flex;min-height:100vh}
.cf-contenido{flex:1;min-width:0;padding:32px}
.cf-encabezado{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;flex-wrap:wrap;margin-bottom:28px}
.cf-encabezado h1{font-size:32px;margin:0 0 8px;background:linear-gradient(135deg,#0f382b 0%,#2A7D68 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;font-weight:800}
.cf-encabezado p{margin:0;color:#8fa39e;font-size:14px;font-weight:500}
.cf-panel{background:white;border:1px solid #e3ebe7;border-radius:14px;padding:22px;margin-bottom:24px;box-shadow:0 2px 8px rgba(15,56,43,0.06);transition:all 0.3s cubic-bezier(0.4,0,0.2,1)}
.cf-panel h2{font-size:18px;margin:0 0 14px;color:#0f382b;font-weight:800}
.cf-filtros{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}
.cf-filtros label{display:flex;flex-direction:column;font-size:12px;color:#365b4b;gap:6px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px}
.cf-filtros input,.cf-filtros select{padding:11px 14px;border:2px solid #e0e8e5;border-radius:10px;font:inherit;font-size:13px;min-width:160px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);background:white;color:#1a1a1a;font-weight:500}
.cf-filtros input:focus,.cf-filtros select:focus{outline:none;border-color:#0f382b;box-shadow:0 0 0 4px rgba(15,56,43,0.08)}
.cf-resumen{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:22px}
.cf-tarjeta{background:white;border:1.5px solid #e3ebe7;border-radius:12px;padding:18px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);border-left:4px solid #2A7D68;box-shadow:0 2px 8px rgba(15,56,43,0.06)}
.cf-tarjeta:hover{box-shadow:0 8px 16px rgba(15,56,43,0.12);transform:translateY(-2px)}
.cf-tarjeta span{display:block;font-size:12px;color:#8fa39e;text-transform:uppercase;letter-spacing:0.5px;font-weight:700;margin-bottom:6px}
.cf-tarjeta strong{font-size:24px;background:linear-gradient(135deg,#0f382b 0%,#2A7D68 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;font-weight:800}
.cf-tabla-contenedor{overflow-x:auto}
.cf-tabla{width:100%;border-collapse:collapse;min-width:900px;font-size:13px}
.cf-tabla th{text-align:left;padding:14px;background:linear-gradient(135deg,#0f382b 0%,#1b5542 100%);color:white;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.5px;border:0}
.cf-tabla tbody tr{border-bottom:1px solid #e3ebe7;transition:all 0.2s}
.cf-tabla tbody tr:hover{background:#f8fafb;box-shadow:0 2px 4px rgba(15,56,43,0.04)}
.cf-tabla td{padding:14px;vertical-align:middle;color:#1a1a1a}
.cf-tabla td.num,.cf-tabla th.num{text-align:right;font-weight:600}
.cf-estado{display:inline-block;padding:6px 12px;border-radius:8px;font-weight:800;font-size:11px;text-transform:uppercase;letter-spacing:0.5px;border:1px solid;background:#f0f5f3;color:#0f382b;border-color:#d4e1dc}
.cf-estado.pagada,.cf-estado.aceptado{background:#e1f8ed;color:#0d6e49;border-color:#a3e9d1}
.cf-estado.parcial{background:#fff4e0;color:#9d5600;border-color:#ffd9a3}
.cf-estado.anulada,.cf-estado.rechazado{background:#ffe8e8;color:#a32929;border-color:#ffb3b3}
.cf-estado.vencida{background:#fff0f0;color:#c41c1c;border-color:#ff8f8f}
.cf-estado.pendiente{background:#e8f4ff;color:#1e3a8a;border-color:#a8d4ff}
.cf-enlace{color:#0f382b;font-weight:800;text-decoration:none;margin-right:12px;transition:color 0.2s;text-transform:uppercase;letter-spacing:0.5px;font-size:13px}
.cf-enlace:hover{color:#2A7D68}
.cf-icono{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border:2px solid #e3ebe7;border-radius:8px;background:white;color:#0f382b;vertical-align:middle;text-decoration:none;transition:all 0.2s;margin-left:8px}
.cf-icono:hover{background:#f0f5f3;border-color:#0f382b;transform:scale(1.08)}
.cf-icono svg{width:18px;height:18px}
.cf-boton{display:inline-flex;align-items:center;gap:8px;border:0;border-radius:10px;background:linear-gradient(135deg,#0f382b 0%,#1b5542 100%);color:white;padding:11px 18px;font-weight:800;text-decoration:none;cursor:pointer;font-size:13px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px;box-shadow:0 4px 12px rgba(15,56,43,0.15)}
.cf-boton:hover{box-shadow:0 8px 20px rgba(15,56,43,0.25);transform:translateY(-2px)}
.cf-datos{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px 28px;font-size:14px;padding:20px;background:#f8fafb;border-radius:12px;border:1px solid #e3ebe7}
.cf-datos div span{display:block;font-size:11px;color:#8fa39e;text-transform:uppercase;letter-spacing:0.5px;font-weight:700;margin-bottom:6px}
.cf-datos div{color:#1a1a1a;font-weight:600}
.cf-totales{margin-left:auto;width:100%;max-width:360px;font-size:14px;padding:20px;background:#f8fafb;border-radius:12px;border:1px solid #e3ebe7}
.cf-totales div{display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid #e3ebe7;font-weight:600}
.cf-totales div:last-child{border:0}
.cf-totales .final{font-weight:800;font-size:18px;color:#0f382b;padding:12px 0;margin-top:12px;border-top:2px solid #0f382b}
.cf-vacio{text-align:center;padding:50px 30px;color:#8fa39e;font-size:16px;font-weight:600;background:white;border:2px dashed #e3ebe7;border-radius:12px}
.cf-error{color:#a32929;font-size:13px;margin-top:12px;font-weight:700;padding:12px;background:#ffe8e8;border-radius:8px;border-left:4px solid #a32929}
.cf-form-nota{display:flex;flex-direction:column;gap:14px;max-width:760px;padding:20px;background:#f8fafb;border-radius:12px;border:1px solid #e3ebe7}
.cf-form-nota label{display:flex;flex-direction:column;gap:6px;font-size:12px;color:#0f382b;font-weight:800;text-transform:uppercase;letter-spacing:0.5px}
.cf-form-nota select,.cf-fila-linea input{padding:11px 14px;border:2px solid #e0e8e5;border-radius:10px;font:inherit;font-size:13px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);background:white;color:#1a1a1a;font-weight:500}
.cf-form-nota select:focus,.cf-fila-linea input:focus{outline:none;border-color:#0f382b;box-shadow:0 0 0 4px rgba(15,56,43,0.08)}
.cf-fila-linea{display:flex;gap:8px;align-items:center;margin-bottom:8px}
.cf-fila-linea .nota-desc{flex:1}
.cf-subtitulo{font-size:16px;margin:22px 0 12px;color:#0f382b;font-weight:800;text-transform:uppercase;letter-spacing:0.5px}
.cf-paginacion{display:flex;justify-content:center;gap:8px;margin-top:28px;align-items:center}
.cf-paginacion a,.cf-paginacion span{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border:1px solid #e3ebe7;border-radius:8px;text-decoration:none;color:#0f382b;font-weight:700;transition:all 0.2s;background:white}
.cf-paginacion a:hover{background:#0f382b;color:white;border-color:#0f382b}
.cf-paginacion span.activo{background:#0f382b;color:white;border-color:#0f382b}
@media(max-width:768px){.cf-contenido{padding:20px}.cf-totales{width:100%;max-width:100%;margin-left:0;margin-top:20px}.cf-filtros label,.cf-filtros input,.cf-filtros select{width:100%}.cf-tabla-contenedor{overflow-x:auto}.cf-datos{grid-template-columns:1fr}.cf-encabezado{flex-direction:column}}
@media(max-width:480px){.cf-resumen{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="diseño">
<?php include __DIR__ . '/menu_lateral.php'; ?>
<main class="cf-contenido">

<?php if ($idFactura > 0): ?>

    <header class="cf-encabezado">
        <div>
            <h1>Factura <?= esc($detalle['numero_documento'] ?? '') ?></h1>
            <p>Período <?= esc($detalle['periodo'] ?? '') ?> · Emitida el <?= esc($detalle['fecha'] ?? '') ?></p>
        </div>
        <div>
            <a class="cf-enlace" href="<?= $esMisFacturas ? 'mis_facturas.php' : 'consulta_facturas.php' ?>">← Volver al listado</a>
            <?php if ($verTrazabilidad && $detalle): ?><a href="trazabilidad.php?entidad=factura&amp;referencia=<?= (int)$idFactura ?>">Ver trazabilidad</a><?php endif; ?>
            <?php if ($verTrazabilidad && !empty($detalle['id_factura_ecf'])): ?>
                <a href="trazabilidad.php?entidad=factura_ecf&amp;referencia=<?= (int)$detalle['id_factura_ecf'] ?>">Ver trazabilidad fiscal</a>
            <?php endif; ?>
            <?php if ($identidad['admin'] && $detalle && $detalle['id_contratos'] && $detalle['estado'] !== 'Anulada'): ?>
                <a class="cf-boton" href="facturacion_viora.php?contrato=<?= (int)$detalle['id_contratos'] ?>">Registrar pago</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if (!$detalle): ?>
        <section class="cf-panel"><div class="cf-vacio">No se encontró la factura indicada.</div></section>
    <?php else: ?>

    <section class="cf-panel">
        <h2>Datos generales</h2><p><a class="cf-boton" target="_blank" rel="noopener" href="factura_pdf.php?id=<?= (int)$idFactura ?>">Ver / imprimir PDF</a> <a class="cf-enlace" href="factura_pdf.php?id=<?= (int)$idFactura ?>&amp;descargar=1">Descargar PDF</a></p>
        <div class="cf-datos">
            <div><span>Cliente</span><?= esc(trim(($detalle['nombres'] ?? '') . ' ' . ($detalle['apellidos'] ?? ''))) ?: '—' ?></div>
            <div><span>Cédula</span><?= esc($detalle['cedula'] ?? '') ?: '—' ?></div>
            <div><span>Teléfono</span><?= esc($detalle['telefono'] ?? '') ?: '—' ?></div>
            <div><span>Correo</span><?= esc($detalle['correo'] ?? '') ?: '—' ?></div>
            <div><span>Propiedad</span><?= esc(($detalle['edificio'] ?? '') . ($detalle['apto'] ? ' · Apto. ' . $detalle['apto'] : '')) ?: '—' ?></div>
            <div><span>Contrato</span><?= esc($detalle['numero_contrato'] ?? '') ?: '—' ?></div>
            <div><span>Vencimiento</span><?= esc($detalle['fecha_vencimiento'] ?? '') ?: '—' ?></div>
            <div><span>RNC comprador</span><?= esc($detalle['rnc_comprador'] ?? '') ?: '—' ?></div>
            <div><span>Razón social comprador</span><?= esc($detalle['razon_social_comprador'] ?? '') ?: '—' ?></div>
            <div><span>Estado</span><span class="cf-estado <?= esc(strtolower(str_replace(' ', '', $detalle['estado']))) ?>"><?= esc($detalle['estado']) ?></span></div>
        </div>
    </section>

    <section class="cf-panel">
        <h2>Conceptos</h2>
        <div class="cf-tabla-contenedor">
        <table class="cf-tabla">
            <thead><tr><th>Concepto</th><th>Descripción</th><th>Período</th><th class="num">Monto</th></tr></thead>
            <tbody>
            <?php if (!$conceptos): ?>
                <tr><td colspan="4" class="cf-vacio">Sin conceptos registrados.</td></tr>
            <?php endif; ?>
            <?php foreach ($conceptos as $c): ?>
                <tr>
                    <td><?= esc($c['concepto']) ?></td>
                    <td><?= esc($c['descripcion']) ?></td>
                    <td><?= esc($c['periodo']) ?></td>
                    <td class="num"><?= pesos($c['monto']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php $itbis = (float)$detalle['total'] - (float)$detalle['subtotal']; ?>
        <div class="cf-totales">
            <div><span>Subtotal</span><span><?= pesos($detalle['subtotal']) ?></span></div>
            <div><span>ITBIS</span><span><?= pesos($itbis) ?></span></div>
            <div class="final"><span>Total</span><span><?= pesos($detalle['total']) ?></span></div>
            <div><span>Pagado</span><span><?= pesos($detalle['monto_pagado']) ?></span></div>
            <div class="final"><span>Saldo pendiente</span><span><?= pesos($detalle['saldo_pendiente']) ?></span></div>
        </div>
    </section>

    <section class="cf-panel">
        <h2>Pagos registrados</h2>
        <div class="cf-tabla-contenedor">
        <table class="cf-tabla">
            <thead><tr><th>Fecha</th><th>Método</th><th>Referencia</th><th>Observaciones</th><th class="num">Monto</th></tr></thead>
            <tbody>
            <?php if (!$pagos): ?>
                <tr><td colspan="5" class="cf-vacio">Esta factura no tiene pagos registrados.</td></tr>
            <?php endif; ?>
            <?php foreach ($pagos as $pg): ?>
                <tr>
                    <td><?= esc($pg['fecha_pago']) ?></td>
                    <td><?= esc($pg['metodo_pago']) ?></td>
                    <td><?= esc($pg['referencia']) ?></td>
                    <td><?= esc($pg['observaciones']) ?></td>
                    <td class="num"><?= pesos($pg['monto']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="cf-panel">
        <h2>Comprobante fiscal electrónico (e-CF)</h2>
        <?php if (empty($detalle['encf']) && empty($detalle['ecf_estado'])): ?>
            <div class="cf-vacio">Esta factura no tiene registro de e-CF.</div>
        <?php else: ?>
        <div class="cf-datos">
            <div><span>Tipo</span><?= esc($detalle['tipo_ecf'] ?? '') ?: '—' ?></div>
            <div><span>eNCF</span><?= esc($detalle['encf']) ?: '—' ?></div>
            <div><span>Estado</span><span class="cf-estado <?= esc(strtolower(str_replace(' ', '', (string)$detalle['ecf_estado']))) ?>"><?= esc($detalle['ecf_estado']) ?: '—' ?></span></div>
            <div><span>Código de seguridad</span><?= esc($detalle['codigo_seguridad']) ?: '—' ?></div>
            <div><span>Fecha de envío</span><?= esc($detalle['fecha_envio']) ?: '—' ?></div>
        </div>
        <?php if (!empty($detalle['error_mensaje'])): ?>
            <div class="cf-error"><?= $identidad['admin'] ? 'Consulte la auditoría fiscal para revisar el envío.' : 'Comprobante pendiente de revisión.' ?></div>
        <?php endif; ?>
        <?php if (!empty($detalle['dgii_url'])): ?>
            <p><a class="cf-enlace" href="<?= esc(preg_match('~^https://~i', (string)$detalle['dgii_url']) ? $detalle['dgii_url'] : '#') ?>" target="_blank" rel="noopener">Ver en DGII</a></p>
        <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="cf-panel">
        <h2>Notas de crédito e-CF (E34)</h2>
        <?php if (!$notas): ?>
            <div class="cf-vacio">Esta factura no tiene notas de crédito.</div>
        <?php else: ?>
        <div class="cf-tabla-contenedor">
        <table class="cf-tabla">
            <thead><tr><th>Tipo</th><th>eNCF modificado</th><th>eNCF nota</th><th>Estado</th><th class="num">Monto</th><th>Fecha</th><th>Error</th><th>PDF</th></tr></thead>
            <tbody>
            <?php foreach ($notas as $n): ?>
                <tr>
                    <td><?= esc(((int)$n['codigo_modificacion'] === 1 ? 'Anulación total' : 'Corrección de montos')) ?></td>
                    <td><?= esc($n['encf_modificado']) ?></td>
                    <td><?= esc($n['encf']) ?: '—' ?></td>
                    <td><span class="cf-estado <?= esc(strtolower(str_replace(' ', '', $n['estado']))) ?>"><?= esc($n['estado']) ?></span></td>
                    <td class="num"><?= pesos($n['monto_centavos'] / 100) ?></td>
                    <td><?= esc($n['fecha_registro']) ?></td>
                    <td><?= empty($n['error_mensaje']) ? '—' : 'Pendiente de revisión' ?></td>
                    <td><?= $n['encf'] ? icono_ojo('factura_pdf.php?nota=' . (int)$n['id_factura_ecf_nota'], 'Ver PDF de la nota de crédito') : '—' ?>
                    <?php if ($verTrazabilidad): ?><a href="trazabilidad.php?entidad=factura_ecf_nota&amp;referencia=<?= (int)$n['id_factura_ecf_nota'] ?>">Ver trazabilidad</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

        <?php if ($identidad['admin'] && in_array($detalle['ecf_estado'] ?? '', ['Aceptado', 'Aceptado Condicional'], true)): ?>
        <h3 class="cf-subtitulo">Emitir nota de crédito</h3>
        <form id="form-nota-credito" class="cf-form-nota">
            <label>Tipo de nota
                <select id="nota-codigo">
                    <option value="1">1 · Anulación total (copia las líneas de la factura)</option>
                    <option value="3">3 · Corrección de montos (líneas manuales)</option>
                </select>
            </label>
            <div id="nota-lineas" hidden>
                <div id="nota-filas"></div>
                <button type="button" class="cf-boton" id="nota-agregar">+ Agregar línea</button>
            </div>
            <div>
                <button type="submit" class="cf-boton" id="nota-enviar">Emitir nota de crédito</button>
            </div>
            <div id="nota-mensaje" class="cf-error" hidden></div>
        </form>
        <script>
        (function () {
            const form = document.getElementById('form-nota-credito');
            const codigo = document.getElementById('nota-codigo');
            const bloque = document.getElementById('nota-lineas');
            const filas = document.getElementById('nota-filas');
            const agregar = document.getElementById('nota-agregar');
            const enviar = document.getElementById('nota-enviar');
            const mensaje = document.getElementById('nota-mensaje');
            const operacionFiscal = <?= json_encode(bin2hex(random_bytes(32))) ?>;
            const facturaId = <?= (int)$detalle['id_facturas'] ?>;

            function mostrarError(texto) {
                mensaje.textContent = texto;
                mensaje.hidden = false;
            }

            function nuevaFila() {
                const fila = document.createElement('div');
                fila.className = 'cf-fila-linea';
                fila.innerHTML =
                    '<input type="text" class="nota-desc" maxlength="150" placeholder="Descripción" required>' +
                    '<input type="number" class="nota-monto" min="0.01" step="0.01" placeholder="Monto sin ITBIS" required>' +
                    '<button type="button" class="cf-enlace nota-quitar">Quitar</button>';
                fila.querySelector('.nota-quitar').addEventListener('click', () => fila.remove());
                filas.appendChild(fila);
            }

            function actualizarTipo() {
                const manual = codigo.value === '3';
                bloque.hidden = !manual;
                if (manual && filas.children.length === 0) nuevaFila();
            }

            codigo.addEventListener('change', actualizarTipo);
            agregar.addEventListener('click', nuevaFila);

            form.addEventListener('submit', async (evento) => {
                evento.preventDefault();
                mensaje.hidden = true;

                // Se abre antes de confirmar para que el navegador no bloquee la ventana del PDF.
                const ventanaPdf = window.open('about:blank', '_blank');
                const cancelarVentana = () => { if (ventanaPdf) ventanaPdf.close(); };

                const manual = codigo.value === '3';
                const lineas = manual
                    ? Array.from(filas.querySelectorAll('.cf-fila-linea')).map((fila) => ({
                        descripcion: fila.querySelector('.nota-desc').value.trim(),
                        monto: fila.querySelector('.nota-monto').value
                    }))
                    : [];

                if (manual && lineas.length === 0) {
                    cancelarVentana();
                    mostrarError('Agregue al menos una línea.');
                    return;
                }

                const etiqueta = manual ? 'corrección de montos' : 'anulación total';
                if (!confirm('¿Emitir nota de crédito E34 (' + etiqueta + ')? Esto envía el documento a DGII.')) {
                    cancelarVentana();
                    return;
                }

                enviar.disabled = true;

                try {
                    const respuesta = await fetch('emitir_nota_credito.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': <?= json_encode($_SESSION['ecf_csrf']) ?> },
                        body: JSON.stringify({
                            factura_id: facturaId,
                            operacion: operacionFiscal,
                            codigo_modificacion: Number(codigo.value),
                            lineas: lineas
                        })
                    });
                    const datos = await respuesta.json();
                    if (!datos.success) {
                        throw new Error(datos.message || 'No se pudo emitir la nota de crédito');
                    }
                    if (!datos.nota.id) { cancelarVentana(); mostrarError(datos.nota.error || 'Emisi?n fiscal deshabilitada.'); return; }
                    if (ventanaPdf) {
                        ventanaPdf.location.href = 'factura_pdf.php?nota=' + encodeURIComponent(datos.nota.id);
                    }
                    location.reload();
                } catch (error) {
                    cancelarVentana();
                    mostrarError(error.message);
                    enviar.disabled = false;
                }
            });
        })();
        </script>
        <?php else: ?>
        <p class="cf-vacio">La nota de crédito se puede emitir cuando el e-CF original esté aceptado por DGII.</p>
        <?php endif; ?>
    </section>

    <?php endif; ?>

<?php else: ?>

    <header class="cf-encabezado">
        <div>
            <h1><?= $esMisFacturas ? 'Mis Facturas' : 'Consulta de facturas' ?></h1>
            <p>Historial de facturación · 100 resultados por página.</p>
        </div>
        <div>
            <?php if ($identidad['admin']): ?><a class="cf-enlace" href="facturacion.php">+ Generar factura</a><?php endif; ?>
        </div>
    </header>

    <section class="cf-panel">
        <h2>Filtros</h2>
        <form method="get" action="<?= $esMisFacturas ? 'mis_facturas.php' : 'consulta_facturas.php' ?>" class="cf-filtros">
            <label>Cliente, cédula o factura
                <input type="text" name="q" value="<?= esc($q) ?>" placeholder="Ej. Juan, 001-..., FAC-...">
            </label>
            <label>Desde<input type="date" name="desde" value="<?= esc($desde) ?>"></label><label>Hasta<input type="date" name="hasta" value="<?= esc($hasta) ?>"></label>
            <label>Período
                <input type="month" name="periodo" value="<?= esc($periodo) ?>">
            </label>
            <label>Estado
                <select name="estado">
                    <option value="">Todos</option>
                    <?php foreach (['Pendiente', 'Parcial', 'Pagada', 'Vencida', 'Anulada'] as $op): ?>
                        <option value="<?= $op ?>" <?= $estado === $op ? 'selected' : '' ?>><?= $op ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="cf-boton">Buscar</button>
            <a class="cf-enlace" href="<?= $esMisFacturas ? 'mis_facturas.php' : 'consulta_facturas.php' ?>">Limpiar</a>
        </form>
    </section>

    <div class="cf-resumen">
        <div class="cf-tarjeta"><span>Facturas</span><strong><?= count($facturas) ?></strong></div>
        <div class="cf-tarjeta"><span>Total de esta página (sin anuladas)</span><strong><?= pesos($totalFiltrado) ?></strong></div>
        <div class="cf-tarjeta"><span>Pagado</span><strong><?= pesos($pagadoFiltrado) ?></strong></div>
        <div class="cf-tarjeta"><span>Saldo pendiente</span><strong><?= pesos($saldoFiltrado) ?></strong></div>
    </div>

    <section class="cf-panel">
        <div class="cf-tabla-contenedor">
        <table class="cf-tabla">
            <thead>
                <tr>
                    <th>Factura</th><th>Cliente</th><th>Propiedad</th><th>Período / concepto</th><th>Fecha</th>
                    <th class="num">Total</th><th class="num">Pagado</th><th class="num">Saldo</th><th>Estado</th><th>e-CF</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$facturas): ?>
                <tr><td colspan="11" class="cf-vacio">No hay facturas que coincidan con los filtros.</td></tr>
            <?php endif; ?>
            <?php foreach ($facturas as $f): ?>
                <tr>
                    <td><strong><?= esc($f['numero_documento']) ?></strong></td>
                    <td><?= esc(trim($f['nombres'] . ' ' . $f['apellidos'])) ?: '—' ?><br><small><?= esc($f['cedula']) ?></small></td>
                    <td><?= esc($f['edificio'] . ($f['apto'] ? ' · Apto. ' . $f['apto'] : '')) ?: '—' ?></td>
                    <td><?= esc($f['periodo']) ?><br><small><?= esc($f['conceptos']) ?></small></td>
                    <td><?= esc($f['fecha']) ?></td>
                    <td class="num"><?= pesos($f['total']) ?></td>
                    <td class="num"><?= pesos($f['monto_pagado']) ?></td><td class="num"><?= pesos($f['saldo_pendiente']) ?></td>
                    <td><span class="cf-estado <?= esc(strtolower(str_replace(' ', '', $f['estado']))) ?>"><?= esc($f['estado']) ?></span></td>
                    <td><?php if ($verTrazabilidad && !empty($f['id_factura_ecf'])): ?>
                    <a href="trazabilidad.php?entidad=factura_ecf&amp;referencia=<?= (int)$f['id_factura_ecf'] ?>">Ver trazabilidad fiscal <?= esc($f['encf']) ?></a>
                    <?php else: ?><?= esc($f['encf']) ?><?php endif; ?><br><?= $f['ecf_estado'] ? '<span class="cf-estado ' . esc(strtolower(str_replace(' ', '', $f['ecf_estado']))) . '">' . esc($f['ecf_estado']) . '</span>' : '<small>Sin enviar</small>' ?></td>
                    <td><a class="cf-enlace" href="<?= $esMisFacturas ? 'mis_facturas.php' : 'consulta_facturas.php' ?>?id=<?= (int)$f['id_facturas'] ?>">Ver</a><?= icono_ojo('factura_pdf.php?id=' . (int)$f['id_facturas'], 'Ver e imprimir PDF') ?><a class="cf-enlace" href="factura_pdf.php?id=<?= (int)$f['id_facturas'] ?>&amp;descargar=1">Descargar</a> <?php if ($verTrazabilidad): ?><a href="trazabilidad.php?entidad=factura&amp;referencia=<?= (int)$f['id_facturas'] ?>">Ver trazabilidad</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>

<?php endif; ?>

<?php if (!$idFactura): ?><nav aria-label="Páginas de facturas">
<?php if ($pagina > 1): ?><a class="cf-boton" href="?<?= esc(http_build_query(array_merge($_GET, ['pagina'=>$pagina-1]))) ?>">Anterior</a><?php endif; ?>
<span>Página <?= $pagina ?></span>
<?php if ($hayMas): ?><a class="cf-boton" href="?<?= esc(http_build_query(array_merge($_GET, ['pagina'=>$pagina+1]))) ?>">Siguiente</a><?php endif; ?>
</nav><?php endif; ?>
</main>
</div>
</body>
</html>

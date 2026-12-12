<?php
session_start();

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/../conf/require_admin.php';
require_once __DIR__ . '/ecf_e31_e32_mejorado.php';

if (empty($_SESSION['logged_in'])) {
    header('Location: ../login/login.php');
    exit;
}

$nombre = $_SESSION['nombre_usuario'] ?? 'Administrador';
$menuActivo = 'ecf_monitoreo';

$desde = trim($_GET['desde'] ?? '');
$hasta = trim($_GET['hasta'] ?? '');
$tipo = trim($_GET['tipo'] ?? '');

// Validar fechas
foreach (['desde' => &$desde, 'hasta' => &$hasta] as $campo => $ref) {
    if ($ref !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ref);
        if (!$d || $d->format('Y-m-d') !== $ref) $ref = '';
    }
}
unset($ref);

if (!in_array($tipo, ['E31', 'E32'], true)) $tipo = '';

// Obtener estadísticas
$stats = ecf_obtener_estadisticas($conexion, $desde ?: null, $hasta ?: null);
$alertas = ecf_obtener_alertas($conexion);

// Obtener listado de facturas por tipo y estado
$sql = "
    SELECT
        f.id_facturas,
        f.numero_documento,
        f.total,
        f.fecha,
        f.rnc_comprador,
        f.razon_social_comprador,
        p.nombres,
        p.apellidos,
        fe.tipo_ecf,
        fe.estado,
        fe.encf,
        fe.fecha_envio,
        fe.intentos,
        fe.error_mensaje
    FROM factura f
    LEFT JOIN persona p ON p.id_personas = f.persona_id
    LEFT JOIN factura_ecf fe ON fe.factura_id = f.id_facturas
    WHERE 1=1
";

$params = [];
$types = '';

if ($desde) {
    $sql .= " AND f.fecha >= ?";
    $params[] = $desde;
    $types .= 's';
}

if ($hasta) {
    $sql .= " AND f.fecha <= ?";
    $params[] = $hasta;
    $types .= 's';
}

if ($tipo) {
    $sql .= " AND fe.tipo_ecf = ?";
    $params[] = $tipo;
    $types .= 's';
}

$sql .= " ORDER BY f.fecha DESC LIMIT 100";

$stmt = $conexion->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$facturas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

function esc($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function pesos($n) { return 'RD$ ' . number_format((float)$n, 2); }

function estado_badge($estado) {
    $clases = [
        'Aceptado' => 'bg-green-100 text-green-800',
        'Aceptado Condicional' => 'bg-yellow-100 text-yellow-800',
        'Rechazado' => 'bg-red-100 text-red-800',
        'ENVIANDO' => 'bg-blue-100 text-blue-800',
        'ERROR_PREPARACION' => 'bg-red-100 text-red-800',
        'PENDIENTE_CONFIGURACION' => 'bg-gray-100 text-gray-800',
    ];

    $clase = $clases[$estado] ?? 'bg-gray-100 text-gray-800';
    return '<span class="inline-block px-3 py-1 rounded-full text-xs font-medium ' . $clase . '">' . esc($estado) . '</span>';
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Monitoreo E31/E32 | VIORA</title>
<link rel="stylesheet" href="../estilos/styleP.css?v=<?= time() ?>">
<style>
    :root {
        --verde: #0F382B;
        --rojo: #d32f2f;
        --amarillo: #f57c00;
        --azul: #1976d2;
        --gris: #757575;
    }

    .contenedor-monitoreo {
        padding: 30px;
        max-width: 1400px;
        margin: 0 auto;
    }

    .titulo-seccion {
        font-size: 28px;
        color: var(--verde);
        margin-bottom: 30px;
        font-weight: bold;
    }

    .grid-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .stat-card {
        background: white;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 20px;
        text-align: center;
    }

    .stat-card h3 {
        margin: 0 0 10px;
        font-size: 14px;
        color: #666;
        font-weight: 600;
        text-transform: uppercase;
    }

    .stat-card .numero {
        font-size: 32px;
        font-weight: bold;
        color: var(--verde);
        margin-bottom: 5px;
    }

    .stat-card .porcentaje {
        font-size: 12px;
        color: #999;
    }

    .tabla-contenedor {
        background: white;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        overflow: hidden;
        margin-bottom: 30px;
    }

    .tabla-monitoreo {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .tabla-monitoreo thead {
        background: #f5f5f5;
        border-bottom: 2px solid #e0e0e0;
    }

    .tabla-monitoreo th {
        padding: 15px;
        text-align: left;
        font-weight: 600;
        color: var(--verde);
    }

    .tabla-monitoreo td {
        padding: 15px;
        border-bottom: 1px solid #f0f0f0;
    }

    .tabla-monitoreo tbody tr:hover {
        background: #fafafa;
    }

    .btn-reintento {
        display: inline-block;
        padding: 6px 12px;
        background: var(--azul);
        color: white;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 12px;
        font-weight: 500;
    }

    .btn-reintento:hover {
        background: #1565c0;
    }

    .alertas-container {
        background: #fff3cd;
        border: 1px solid #ffc107;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 30px;
    }

    .alertas-container h3 {
        color: #856404;
        margin-top: 0;
    }

    .alerta-item {
        background: white;
        padding: 10px;
        margin-bottom: 8px;
        border-left: 3px solid #ffc107;
        border-radius: 3px;
    }

    .filtros {
        background: white;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 30px;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
    }

    .filtro-grupo {
        display: flex;
        flex-direction: column;
    }

    .filtro-grupo label {
        font-weight: 600;
        margin-bottom: 5px;
        font-size: 12px;
        color: #666;
    }

    .filtro-grupo input,
    .filtro-grupo select {
        padding: 8px;
        border: 1px solid #d0d0d0;
        border-radius: 4px;
        font-size: 13px;
    }

    .btn-filtro {
        padding: 8px 20px;
        background: var(--verde);
        color: white;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
        align-self: flex-end;
        margin-top: 20px;
    }

    .btn-filtro:hover {
        background: #0d2920;
    }
</style>
</head>
<body>
<div class="contenedor-layout">
    <?php include '../conf/menu_lateral.php'; ?>

    <div class="contenedor-monitoreo">
        <h1 class="titulo-seccion">📊 Monitoreo E31/E32</h1>

        <!-- Filtros -->
        <form method="get" class="filtros">
            <div class="filtro-grupo">
                <label for="desde">Desde</label>
                <input type="date" id="desde" name="desde" value="<?= esc($desde) ?>">
            </div>
            <div class="filtro-grupo">
                <label for="hasta">Hasta</label>
                <input type="date" id="hasta" name="hasta" value="<?= esc($hasta) ?>">
            </div>
            <div class="filtro-grupo">
                <label for="tipo">Tipo</label>
                <select id="tipo" name="tipo">
                    <option value="">Todos</option>
                    <option value="E31" <?= $tipo === 'E31' ? 'selected' : '' ?>>E31 (Crédito Fiscal)</option>
                    <option value="E32" <?= $tipo === 'E32' ? 'selected' : '' ?>>E32 (Consumo)</option>
                </select>
            </div>
            <button type="submit" class="btn-filtro">🔍 Filtrar</button>
        </form>

        <!-- Estadísticas -->
        <h2 style="color: var(--verde); margin-bottom: 15px;">Estadísticas</h2>
        <div class="grid-stats">
            <div class="stat-card">
                <h3>E31 Total</h3>
                <div class="numero"><?= $stats['e31']['total'] ?></div>
                <div class="porcentaje">Crédito Fiscal</div>
            </div>
            <div class="stat-card">
                <h3>E31 Aceptadas</h3>
                <div class="numero" style="color: #4caf50;"><?= $stats['e31']['aceptado'] ?></div>
                <div class="porcentaje">Exitosas</div>
            </div>
            <div class="stat-card">
                <h3>E31 Con Error</h3>
                <div class="numero" style="color: var(--rojo);"><?= $stats['e31']['error'] ?></div>
                <div class="porcentaje">Requieren atención</div>
            </div>
            <div class="stat-card">
                <h3>E32 Total</h3>
                <div class="numero"><?= $stats['e32']['total'] ?></div>
                <div class="porcentaje">Consumo</div>
            </div>
            <div class="stat-card">
                <h3>E32 Aceptadas</h3>
                <div class="numero" style="color: #4caf50;"><?= $stats['e32']['aceptado'] ?></div>
                <div class="porcentaje">Exitosas</div>
            </div>
            <div class="stat-card">
                <h3>E32 Con Error</h3>
                <div class="numero" style="color: var(--rojo);"><?= $stats['e32']['error'] ?></div>
                <div class="porcentaje">Requieren atención</div>
            </div>
        </div>

        <!-- Alertas -->
        <?php if (!empty($alertas)): ?>
        <div class="alertas-container">
            <h3>⚠️ Alertas Activas</h3>
            <?php if (!empty($alertas['facturas_con_error'])): ?>
                <h4 style="margin-top: 15px;">Facturas con Error:</h4>
                <?php foreach ($alertas['facturas_con_error'] as $f): ?>
                    <div class="alerta-item">
                        <strong><?= esc($f['numero_documento']) ?></strong> -
                        <?= esc($f['estado']) ?> -
                        Intentos: <?= $f['intentos'] ?>/5<br>
                        <small><?= esc($f['error_mensaje']) ?></small>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($alertas['facturas_pendiente_24h'])): ?>
                <h4 style="margin-top: 15px;">Pendiente por +24h:</h4>
                <?php foreach ($alertas['facturas_pendiente_24h'] as $f): ?>
                    <div class="alerta-item">
                        <strong><?= esc($f['numero_documento']) ?></strong> -
                        Enviado: <?= date('Y-m-d H:i', strtotime($f['fecha_envio'])) ?><br>
                        <small>Puede reintentarse: <?= $f['intentos'] < 5 ? 'Sí' : 'No (agotado)' ?></small>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Tabla de facturas -->
        <h2 style="color: var(--verde); margin-bottom: 15px;">Facturas</h2>
        <div class="tabla-contenedor">
            <table class="tabla-monitoreo">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Monto</th>
                        <th>Tipo</th>
                        <th>Estado ECF</th>
                        <th>eNCF</th>
                        <th>Intentos</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($facturas as $f): ?>
                    <tr>
                        <td><strong><?= esc($f['numero_documento']) ?></strong></td>
                        <td><?= date('Y-m-d', strtotime($f['fecha'])) ?></td>
                        <td><?= esc($f['nombres'] . ' ' . $f['apellidos']) ?></td>
                        <td><?= pesos($f['total']) ?></td>
                        <td><strong><?= !empty($f['rnc_comprador']) ? 'E31' : 'E32' ?></strong></td>
                        <td><?= !empty($f['estado']) ? estado_badge($f['estado']) : '<span class="text-gray-600">—</span>' ?></td>
                        <td><?= !empty($f['encf']) ? '<code>' . esc($f['encf']) . '</code>' : '<span class="text-gray-600">—</span>' ?></td>
                        <td><?= !empty($f['intentos']) ? $f['intentos'] . '/5' : '—' ?></td>
                        <td>
                            <?php if (!empty($f['intentos']) && $f['intentos'] < 5 && in_array($f['estado'], ['ERROR_PREPARACION', 'ENVIANDO', 'PENDIENTE_CONFIGURACION'], true)): ?>
                                <button class="btn-reintento" onclick="reintentar(<?= (int)$f['id_facturas'] ?>)">Reintentar</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
async function reintentar(facturaId) {
    if (!confirm('¿Desea reintentar el envío de esta factura?')) return;

    try {
        const respuesta = await fetch('ecf_api.php?accion=reintentar_factura&id=' + facturaId);
        const datos = await respuesta.json();

        if (datos.success) {
            alert('✓ Reintento completado\nEstado: ' + datos.data.estado);
            location.reload();
        } else {
            alert('✗ Error: ' + datos.message);
        }
    } catch (error) {
        alert('✗ Error de conexión: ' + error.message);
    }
}
</script>
</body>
</html>

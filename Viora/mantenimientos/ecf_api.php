<?php
/**
 * VIORA - E31/E32 API
 * Endpoints para gestionar estado ECF, reintentos y estadísticas
 * POST /ecf_api.php?accion=reintentar_factura&id=123
 * GET /ecf_api.php?accion=estado_factura&id=123
 * GET /ecf_api.php?accion=estadisticas
 * GET /ecf_api.php?accion=alertas
 */

session_start();

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/../conf/require_admin.php';
require_once __DIR__ . '/ecf_e31_e32_mejorado.php';

$respuesta = ['success' => false, 'message' => '', 'data' => null];

try {
    // Validar sesión y permisos de admin
    if (empty($_SESSION['logged_in'])) {
        http_response_code(401);
        throw new Exception('Sesión no iniciada');
    }

    $usuarioId = (int)($_SESSION['id_usuarios'] ?? $_SESSION['id_usuario'] ?? 0);
    if ($usuarioId <= 0) {
        throw new Exception('Usuario no identificado');
    }

    // Verificar rol admin
    $stmtRol = $conexion->prepare("
        SELECT r.nombre
        FROM usuario u
        INNER JOIN role r ON r.id_roles = u.id_rol
        WHERE u.id_usuarios = ? AND u.activo = 1
        LIMIT 1
    ");

    $stmtRol->bind_param('i', $usuarioId);
    $stmtRol->execute();
    $rol = $stmtRol->get_result()->fetch_assoc();
    $stmtRol->close();

    if (!$rol || !in_array(mb_strtolower(trim($rol['nombre'])), ['admin', 'administrador'], true)) {
        http_response_code(403);
        throw new Exception('Acceso exclusivo para administradores');
    }

    // Obtener acción
    $accion = trim($_GET['accion'] ?? '');

    switch ($accion) {
        case 'estado_factura':
            ecf_api_estado_factura($conexion, $respuesta);
            break;

        case 'reintentar_factura':
            ecf_api_reintentar_factura($conexion, $respuesta);
            break;

        case 'estadisticas':
            ecf_api_estadisticas($conexion, $respuesta);
            break;

        case 'alertas':
            ecf_api_alertas($conexion, $respuesta);
            break;

        default:
            throw new Exception('Acción no válida');
    }

} catch (Throwable $e) {
    error_log('Error ecf_api.php: ' . $e->getMessage());
    http_response_code(400);
    $respuesta['message'] = $e->getMessage();
}

echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit;

// ===== FUNCIONES DE API =====

function ecf_api_estado_factura(mysqli $conexion, array &$respuesta): void
{
    $facturaId = (int)($_GET['id'] ?? 0);
    if ($facturaId <= 0) {
        throw new Exception('ID de factura inválido');
    }

    // Validar que la factura exista
    $stmt = $conexion->prepare("
        SELECT id_facturas, numero_documento, total, rnc_comprador, razon_social_comprador
        FROM factura
        WHERE id_facturas = ?
        LIMIT 1
    ");

    $stmt->bind_param('i', $facturaId);
    $stmt->execute();
    $factura = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$factura) {
        throw new Exception('Factura no encontrada');
    }

    // Obtener estado ECF
    $estado = ecf_obtener_estado_actual($conexion, $facturaId);

    $respuesta['success'] = true;
    $respuesta['message'] = 'Estado de factura obtenido';
    $respuesta['data'] = [
        'factura' => [
            'id' => (int)$factura['id_facturas'],
            'numero' => $factura['numero_documento'],
            'total' => (float)$factura['total'],
            'rncComprador' => $factura['rnc_comprador'],
            'razonSocial' => $factura['razon_social_comprador'],
            'tipo' => !empty($factura['rnc_comprador']) ? 'E31' : 'E32'
        ],
        'ecf' => $estado
    ];
}

function ecf_api_reintentar_factura(mysqli $conexion, array &$respuesta): void
{
    $facturaId = (int)($_GET['id'] ?? 0);
    if ($facturaId <= 0) {
        throw new Exception('ID de factura inválido');
    }

    // Validar que la factura exista
    $stmt = $conexion->prepare("
        SELECT id_facturas, numero_documento
        FROM factura
        WHERE id_facturas = ?
        LIMIT 1
    ");

    $stmt->bind_param('i', $facturaId);
    $stmt->execute();
    $factura = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$factura) {
        throw new Exception('Factura no encontrada');
    }

    // Realizar reintento
    $resultado = ecf_reintentar_envio($conexion, $facturaId);

    if (!$resultado['exito']) {
        throw new Exception($resultado['mensaje']);
    }

    $respuesta['success'] = true;
    $respuesta['message'] = $resultado['mensaje'];
    $respuesta['data'] = [
        'facturaId' => $facturaId,
        'numeroDocumento' => $factura['numero_documento'],
        'estado' => $resultado['estado'],
        'encf' => $resultado['encf'],
        'error' => $resultado['error']
    ];
}

function ecf_api_estadisticas(mysqli $conexion, array &$respuesta): void
{
    $desde = trim($_GET['desde'] ?? '');
    $hasta = trim($_GET['hasta'] ?? '');

    // Validar fechas
    if ($desde) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $desde);
        if (!$d || $d->format('Y-m-d') !== $desde) {
            throw new Exception('Fecha "desde" inválida (formato: YYYY-MM-DD)');
        }
    }

    if ($hasta) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $hasta);
        if (!$d || $d->format('Y-m-d') !== $hasta) {
            throw new Exception('Fecha "hasta" inválida (formato: YYYY-MM-DD)');
        }
    }

    $stats = ecf_obtener_estadisticas($conexion, $desde ?: null, $hasta ?: null);

    $respuesta['success'] = true;
    $respuesta['message'] = 'Estadísticas de E31/E32 obtenidas';
    $respuesta['data'] = $stats;
}

function ecf_api_alertas(mysqli $conexion, array &$respuesta): void
{
    $alertas = ecf_obtener_alertas($conexion);

    $respuesta['success'] = true;
    $respuesta['message'] = count($alertas) > 0 ? 'Se encontraron alertas' : 'Sin alertas';
    $respuesta['data'] = [
        'tieneAlertas' => count($alertas) > 0,
        'alertas' => $alertas,
        'timestamp' => date('Y-m-d H:i:s')
    ];
}

?>

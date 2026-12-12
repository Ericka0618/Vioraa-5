<?php
/**
 * ECF REINTENTOS - Reenvía facturas que quedaron pendientes
 * Acceso: /Viora/mantenimientos/ecf_reintentos.php?admin=1&accion=listar|reintentar
 */

session_start();

// Solo admin
if (empty($_SESSION['logged_in'])) {
    http_response_code(403);
    die(json_encode(['error' => 'No autorizado']));
}

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/ecf_service.php';

header('Content-Type: application/json; charset=utf-8');

$accion = $_GET['accion'] ?? 'listar';

try {
    switch ($accion) {
        case 'listar':
            listar_pendientes();
            break;

        case 'reintentar':
            $facturaId = (int)($_POST['factura_id'] ?? 0);
            if ($facturaId <= 0) {
                throw new Exception('factura_id inválido');
            }
            reintentar_factura($facturaId);
            break;

        case 'reintentar-todos':
            reintentar_todos();
            break;

        default:
            throw new Exception('Acción no válida');
    }
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'error' => $e->getMessage(),
        'code' => $e->getCode()
    ]);
}

function listar_pendientes(): void
{
    global $conexion;

    $stmt = $conexion->prepare("
        SELECT
            fe.factura_id,
            fe.tipo_ecf,
            fe.estado,
            fe.encf,
            fe.error_mensaje,
            fe.fecha_envio,
            fe.intentos,
            f.numero_documento,
            f.total,
            f.fecha
        FROM factura_ecf fe
        JOIN factura f ON f.id_facturas = fe.factura_id
        WHERE fe.estado IN ('PENDIENTE_CONFIGURACION', 'ERROR_PREPARACION', 'ENVIANDO')
           OR (fe.estado LIKE '%Error%' AND fe.intentos < 5)
        ORDER BY fe.fecha_envio ASC
    ");

    $stmt->execute();
    $resultado = $stmt->get_result();

    $facturas = [];
    while ($fila = $resultado->fetch_assoc()) {
        $facturas[] = $fila;
    }
    $stmt->close();

    echo json_encode([
        'total' => count($facturas),
        'facturas' => $facturas
    ]);
}

function reintentar_factura(int $facturaId): void
{
    global $conexion;

    // Verificar que la factura existe
    $stmt = $conexion->prepare("
        SELECT fe.factura_id, fe.estado, fe.intentos
        FROM factura_ecf fe
        WHERE fe.factura_id = ?
    ");
    $stmt->bind_param('i', $facturaId);
    $stmt->execute();
    $factura = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$factura) {
        throw new Exception('Factura no encontrada en factura_ecf');
    }

    if ($factura['intentos'] >= 5) {
        throw new Exception('Se alcanzó el máximo de reintentos (5)');
    }

    // Limpiar estado anterior
    $stmt = $conexion->prepare("
        UPDATE factura_ecf
        SET estado = 'ENVIANDO',
            error_mensaje = NULL
        WHERE factura_id = ?
    ");
    $stmt->bind_param('i', $facturaId);
    $stmt->execute();
    $stmt->close();

    // Intentar envío
    try {
        $resultado = ecf_enviar_factura($conexion, $facturaId);

        echo json_encode([
            'success' => true,
            'factura_id' => $facturaId,
            'estado' => $resultado['estado'],
            'encf' => $resultado['encf'] ?? null,
            'error' => $resultado['error'] ?? null
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'success' => false,
            'factura_id' => $facturaId,
            'error' => $e->getMessage()
        ]);
    }
}

function reintentar_todos(): void
{
    global $conexion;

    $stmt = $conexion->prepare("
        SELECT factura_id
        FROM factura_ecf
        WHERE (estado IN ('PENDIENTE_CONFIGURACION', 'ERROR_PREPARACION', 'ENVIANDO')
           OR (estado LIKE '%Error%' AND intentos < 5))
        LIMIT 10
    ");

    $stmt->execute();
    $resultado = $stmt->get_result();

    $resultados = [];
    while ($fila = $resultado->fetch_assoc()) {
        try {
            $res = ecf_enviar_factura($conexion, $fila['factura_id']);
            $resultados[] = [
                'factura_id' => $fila['factura_id'],
                'success' => true,
                'estado' => $res['estado']
            ];
        } catch (Throwable $e) {
            $resultados[] = [
                'factura_id' => $fila['factura_id'],
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    $stmt->close();

    echo json_encode([
        'total_procesadas' => count($resultados),
        'resultados' => $resultados
    ]);
}
?>

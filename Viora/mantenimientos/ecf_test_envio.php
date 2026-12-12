<?php
/**
 * TEST ENVÍO IMECF - Envía una factura de prueba
 * Acceso: POST a /Viora/mantenimientos/ecf_test_envio.php
 */

session_start();

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['logged_in'])) {
    http_response_code(401);
    die(json_encode(['error' => 'No autorizado']));
}

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/ecf_service.php';

try {
    // Verificar que sea POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Use POST');
    }

    $accion = $_POST['accion'] ?? 'crear-test';

    switch ($accion) {
        case 'crear-test':
            crear_factura_test();
            break;

        case 'enviar-test':
            $facturaId = (int)($_POST['factura_id'] ?? 0);
            if ($facturaId <= 0) {
                throw new Exception('factura_id inválido');
            }
            enviar_factura_test($facturaId);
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

function crear_factura_test(): void
{
    global $conexion;

    // Verificar que hay contratos activos
    $stmt = $conexion->prepare("
        SELECT id_contratos, persona_id, monto_alquiler
        FROM contrato
        WHERE activo = 1 AND estado = 'Activo' AND tipo_operacion = 'Alquiler'
        LIMIT 1
    ");
    $stmt->execute();
    $contrato = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$contrato) {
        throw new Exception('No hay contratos activos para test');
    }

    $contratoId = $contrato['id_contratos'];
    $personaId = $contrato['persona_id'];
    $monto = $contrato['monto_alquiler'];

    if ($monto <= 0) {
        throw new Exception('Contrato sin monto válido');
    }

    // Crear factura de test
    $uuid = $conexion->query("SELECT REPLACE(UUID(), '-', '') AS codigo")->fetch_assoc()['codigo'];
    $numero = 'TEST-' . substr($uuid, 0, 10);
    $fecha = date('Y-m-d');
    $periodo = date('Y-m');
    $finPeriodo = date('Y-m-t');
    $vencimiento = date('Y-m-d', strtotime('+30 days'));

    $stmt = $conexion->prepare("
        INSERT INTO factura (
            numero_documento, contrato_id, persona_id, periodo,
            fecha, fecha_vencimiento, subtotal, total, monto_pagado,
            saldo_pendiente, estado, observaciones
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'Pendiente', 'FACTURA TEST ECF')
    ");

    $stmt->bind_param(
        'siisssddds',
        $numero,
        $contratoId,
        $personaId,
        $periodo,
        $fecha,
        $vencimiento,
        $monto,
        $monto,
        $monto
    );

    $stmt->execute();
    $facturaId = $conexion->insert_id;
    $stmt->close();

    // Crear detalle
    $stmt = $conexion->prepare("
        INSERT INTO factura_detalle (factura_id, concepto, descripcion, periodo, monto, activo)
        VALUES (?, 'Alquiler', 'Test ECF', ?, ?, 1)
    ");

    $stmt->bind_param('isd', $facturaId, $periodo, $monto);
    $stmt->execute();
    $stmt->close();

    echo json_encode([
        'success' => true,
        'factura_id' => $facturaId,
        'numero_documento' => $numero,
        'monto' => $monto,
        'mensaje' => 'Factura test creada. Ahora envía con accion=enviar-test'
    ]);
}

function enviar_factura_test(int $facturaId): void
{
    global $conexion;

    // Verificar que existe
    $stmt = $conexion->prepare("SELECT id_facturas FROM factura WHERE id_facturas = ?");
    $stmt->bind_param('i', $facturaId);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_assoc()) {
        throw new Exception('Factura no encontrada');
    }
    $stmt->close();

    // Verificar configuración
    $cfg = ecf_configuracion();
    if (getenv('ECF_ENABLED') !== 'true') {
        throw new Exception('ECF_ENABLED no está en true');
    }
    if (empty($cfg['api_key'])) {
        throw new Exception('IMECF_API_KEY no configurada');
    }

    // Intentar envío
    try {
        $resultado = ecf_enviar_factura($conexion, $facturaId);

        echo json_encode([
            'success' => true,
            'factura_id' => $facturaId,
            'estado' => $resultado['estado'],
            'encf' => $resultado['encf'] ?? null,
            'error' => $resultado['error'] ?? null,
            'mensaje' => match($resultado['estado']) {
                'Aceptado' => '✅ Factura aceptada por IMECF',
                'Aceptado Condicional' => '⚠️ Aceptada con condiciones',
                'PENDIENTE_CONFIGURACION' => '⏳ Esperando configuración completa',
                'ERROR_PREPARACION' => '❌ Error preparando factura',
                default => '❓ Estado desconocido'
            }
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'success' => false,
            'factura_id' => $facturaId,
            'error' => $e->getMessage()
        ]);
    }
}
?>

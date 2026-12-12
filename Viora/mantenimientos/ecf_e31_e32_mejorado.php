<?php
/**
 * VIORA - E31/E32 Enhanced Validations & Retry Management
 * Validaciones mejoradas y gestión de reintentos para facturación electrónica
 * E31: Crédito Fiscal (con RNC)
 * E32: Factura de Consumo (sin RNC)
 */

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/ecf_service.php';

// ===== VALIDACIONES MEJORADAS E31/E32 =====

/**
 * Validar que el RNC cumpla con formato DGII
 * RNC válido: 9 dígitos (persona natural) u 11 dígitos (empresa)
 * Formato aceptado: 123456789 o 123-45-6789 o 12345678901
 */
function ecf_validar_rnc_dgii(string $rnc): array
{
    $rnc = trim($rnc);
    if ($rnc === '') return ['valido' => false, 'error' => 'RNC requerido'];

    // Remover guiones y espacios
    $rncLimpio = str_replace(['-', ' '], '', $rnc);

    // Validar que sea numérico
    if (!ctype_digit($rncLimpio)) {
        return ['valido' => false, 'error' => 'RNC debe contener solo números'];
    }

    // Validar longitud: 9 (persona) o 11 (empresa)
    if (!in_array(strlen($rncLimpio), [9, 11], true)) {
        return ['valido' => false, 'error' => 'RNC debe tener 9 u 11 dígitos'];
    }

    // Validar que no sea todos ceros
    if (preg_match('/^0+$/', $rncLimpio)) {
        return ['valido' => false, 'error' => 'RNC no puede ser todos ceros'];
    }

    return ['valido' => true, 'rnc' => $rncLimpio];
}

/**
 * Validar razón social según DGII (máximo 150 caracteres, sin caracteres especiales peligrosos)
 */
function ecf_validar_razon_social(string $razonSocial): array
{
    $razonSocial = trim($razonSocial);

    if ($razonSocial === '') {
        return ['valido' => false, 'error' => 'Razón social requerida'];
    }

    if (mb_strlen($razonSocial) > 150) {
        return ['valido' => false, 'error' => 'Razón social no puede exceder 150 caracteres'];
    }

    if (mb_strlen($razonSocial) < 3) {
        return ['valido' => false, 'error' => 'Razón social debe tener mínimo 3 caracteres'];
    }

    // Validar que no contenga caracteres inválidos
    if (!preg_match('/^[a-záéíóúñA-ZÁÉÍÓÚÑ0-9\s\.\,\-\(\)\/\&]+$/u', $razonSocial)) {
        return ['valido' => false, 'error' => 'Razón social contiene caracteres inválidos'];
    }

    return ['valido' => true, 'razonSocial' => $razonSocial];
}

/**
 * Determinar tipo de factura (E31 o E32) con validaciones
 */
function ecf_tipo_e31_e32(string $rncComprador = null, string $razonSocialComprador = null, float $totalFactura = 0): array
{
    $rncComprador = trim((string)($rncComprador ?? ''));
    $razonSocialComprador = trim((string)($razonSocialComprador ?? ''));

    // E31: Requiere RNC + Razón Social
    if ($rncComprador !== '') {
        $valRnc = ecf_validar_rnc_dgii($rncComprador);
        if (!$valRnc['valido']) {
            return ['tipo' => null, 'error' => $valRnc['error']];
        }

        $valRazon = ecf_validar_razon_social($razonSocialComprador);
        if (!$valRazon['valido']) {
            return ['tipo' => null, 'error' => $valRazon['error']];
        }

        return ['tipo' => 'E31', 'rnc' => $valRnc['rnc'], 'razonSocial' => $valRazon['razonSocial']];
    }

    // E32: Factura de consumo
    // Según DGII: Si total >= RD$250,000, se requiere RNC
    if ($totalFactura >= 250000) {
        return ['tipo' => null, 'error' => 'Facturas de RD$250,000 o más requieren RNC del comprador (E31)'];
    }

    return ['tipo' => 'E32'];
}

/**
 * Obtener información actual de estado ECF para una factura
 */
function ecf_obtener_estado_actual(mysqli $conexion, int $facturaId): array
{
    $stmt = $conexion->prepare("
        SELECT
            id_factura_ecf,
            tipo_ecf,
            estado,
            encf,
            codigo_seguridad,
            dgii_url,
            error_mensaje,
            fecha_envio,
            intentos,
            ecf_api_id
        FROM factura_ecf
        WHERE factura_id = ?
        LIMIT 1
    ");

    $stmt->bind_param('i', $facturaId);
    $stmt->execute();
    $resultado = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$resultado) {
        return ['existe' => false];
    }

    return [
        'existe' => true,
        'tipo' => $resultado['tipo_ecf'],
        'estado' => $resultado['estado'],
        'encf' => $resultado['encf'],
        'codigoSeguridad' => $resultado['codigo_seguridad'],
        'dgiiUrl' => $resultado['dgii_url'],
        'error' => $resultado['error_mensaje'],
        'fechaEnvio' => $resultado['fecha_envio'],
        'intentos' => (int)$resultado['intentos'],
        'puedeReintentar' => $resultado['intentos'] < 5 && in_array($resultado['estado'], ['PENDIENTE_CONFIGURACION', 'ERROR_PREPARACION', 'ENVIANDO'], true)
    ];
}

/**
 * Reintentar envío de factura ECF
 */
function ecf_reintentar_envio(mysqli $conexion, int $facturaId): array
{
    // Obtener estado actual
    $estado = ecf_obtener_estado_actual($conexion, $facturaId);

    if (!$estado['existe']) {
        return ['exito' => false, 'mensaje' => 'No hay registro ECF para esta factura'];
    }

    // Validar que se pueda reintentar
    if (!$estado['puedeReintentar']) {
        return [
            'exito' => false,
            'mensaje' => 'Reintentos agotados o estado no permite reintento. Estado: ' . $estado['estado'] . ' Intentos: ' . $estado['intentos']
        ];
    }

    // Validar que la factura exista y sea válida
    $stmt = $conexion->prepare("
        SELECT id_facturas, estado, rnc_comprador, razon_social_comprador, total
        FROM factura
        WHERE id_facturas = ? AND estado <> 'Anulada'
        LIMIT 1
    ");

    $stmt->bind_param('i', $facturaId);
    $stmt->execute();
    $factura = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$factura) {
        return ['exito' => false, 'mensaje' => 'Factura no encontrada o anulada'];
    }

    // Intentar envío nuevamente
    try {
        $resultado = ecf_enviar_factura($conexion, $facturaId);

        return [
            'exito' => true,
            'mensaje' => 'Reintento de envío completado',
            'estado' => $resultado['estado'],
            'encf' => $resultado['encf'] ?? null,
            'error' => $resultado['error'] ?? null
        ];
    } catch (Throwable $e) {
        error_log('Error en reintento ECF factura ' . $facturaId . ': ' . $e->getMessage());
        return [
            'exito' => false,
            'mensaje' => 'Error durante reintento: ' . $e->getMessage()
        ];
    }
}

/**
 * Obtener estadísticas de E31 vs E32
 */
function ecf_obtener_estadisticas(mysqli $conexion, $desde = null, $hasta = null): array
{
    $sql = "
        SELECT
            fe.tipo_ecf,
            fe.estado,
            COUNT(*) as cantidad
        FROM factura_ecf fe
        INNER JOIN factura f ON f.id_facturas = fe.factura_id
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

    $sql .= " GROUP BY fe.tipo_ecf, fe.estado";

    $stmt = $conexion->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);

    $stmt->execute();
    $resultados = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $estadisticas = [
        'e31' => ['total' => 0, 'aceptado' => 0, 'error' => 0, 'pendiente' => 0],
        'e32' => ['total' => 0, 'aceptado' => 0, 'error' => 0, 'pendiente' => 0],
        'fecha_desde' => $desde,
        'fecha_hasta' => $hasta
    ];

    foreach ($resultados as $fila) {
        $tipo = strtolower($fila['tipo_ecf']);
        if (!in_array($tipo, ['e31', 'e32'], true)) continue;

        $estadisticas[$tipo]['total'] += $fila['cantidad'];

        if (stripos($fila['estado'], 'Aceptado') !== false) {
            $estadisticas[$tipo]['aceptado'] += $fila['cantidad'];
        } elseif (stripos($fila['estado'], 'Error') !== false || stripos($fila['estado'], 'Rechaz') !== false) {
            $estadisticas[$tipo]['error'] += $fila['cantidad'];
        } else {
            $estadisticas[$tipo]['pendiente'] += $fila['cantidad'];
        }
    }

    return $estadisticas;
}

/**
 * Obtener alertas de ECF (errores, reintentos necesarios, etc.)
 */
function ecf_obtener_alertas(mysqli $conexion): array
{
    $alertas = [];

    // Alertas: Facturas con error
    $stmt = $conexion->prepare("
        SELECT fe.factura_id, f.numero_documento, fe.error_mensaje, fe.estado, fe.intentos
        FROM factura_ecf fe
        INNER JOIN factura f ON f.id_facturas = fe.factura_id
        WHERE (fe.estado LIKE '%Error%' OR fe.estado LIKE '%Rechaz%')
        AND fe.intentos < 5
        ORDER BY fe.fecha_envio DESC
        LIMIT 10
    ");

    $stmt->execute();
    $errores = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if ($errores) {
        $alertas['facturas_con_error'] = $errores;
    }

    // Alertas: Facturas pendiente por más de 24 horas
    $stmt = $conexion->prepare("
        SELECT fe.factura_id, f.numero_documento, fe.estado, fe.fecha_envio, fe.intentos
        FROM factura_ecf fe
        INNER JOIN factura f ON f.id_facturas = fe.factura_id
        WHERE fe.estado = 'ENVIANDO'
        AND fe.fecha_envio < DATE_SUB(NOW(), INTERVAL 1 DAY)
        ORDER BY fe.fecha_envio ASC
        LIMIT 10
    ");

    $stmt->execute();
    $pendientes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if ($pendientes) {
        $alertas['facturas_pendiente_24h'] = $pendientes;
    }

    return $alertas;
}

?>

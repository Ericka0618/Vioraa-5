<?php
/**
 * ECF DEBUG - Verifica que todas las variables de configuración de IMECF estén correctas
 * Acceso: /Viora/mantenimientos/ecf_debug.php?admin=1
 */

session_start();

// Solo admin
if (empty($_SESSION['logged_in']) || ($_GET['admin'] ?? '') !== '1') {
    http_response_code(403);
    die('Acceso denegado');
}

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/ecf_service.php';

echo "<h1>🔍 VERIFICACIÓN DE CONFIGURACIÓN ECF</h1>";
echo "<hr>";

// 1. VARIABLES DE ENTORNO
echo "<h2>1️⃣ Variables de Entorno</h2>";
$vars_requeridas = [
    'ECF_ENABLED',
    'ECF_AMBIENTE',
    'ECF_CONTRATO_VALIDADO',
    'ECF_EMISOR_CONFIRMADO',
    'ECF_BASE_URL',
    'ECF_EMISOR_RNC',
    'ECF_EMISOR_RAZON_SOCIAL',
    'ECF_EMISOR_NOMBRE_COMERCIAL',
    'ECF_EMISOR_DIRECCION',
    'ECF_EMISOR_TELEFONO',
    'ECF_EMISOR_CORREO',
    'ECF_TIPOS_AUTORIZADOS',
    'IMECF_API_KEY',
];

$config_ok = true;
foreach ($vars_requeridas as $var) {
    $valor = getenv($var);
    $status = $valor ? '✅' : '❌';
    echo "$status <strong>$var</strong>: ";

    if ($var === 'IMECF_API_KEY') {
        echo $valor ? '(configurada)' : '(FALTA)';
    } else {
        echo htmlspecialchars($valor ?? '(vacío)', ENT_QUOTES);
    }
    echo "<br>";

    if (!$valor && in_array($var, ['ECF_ENABLED', 'ECF_AMBIENTE', 'IMECF_API_KEY'])) {
        $config_ok = false;
    }
}

// 2. VALIDACIÓN DE CONFIGURACIÓN
echo "<h2>2️⃣ Validación de Configuración</h2>";
try {
    $cfg = ecf_configuracion();

    // Verificar que ECF_ENABLED sea true
    if (getenv('ECF_ENABLED') !== 'true') {
        echo "❌ <strong>ECF_ENABLED no está en 'true'</strong><br>";
        $config_ok = false;
    } else {
        echo "✅ ECF_ENABLED = true<br>";
    }

    // Verificar que sea ambiente de pruebas
    if ($cfg['ambiente'] !== 'pruebas') {
        echo "⚠️ Ambiente: " . htmlspecialchars($cfg['ambiente'] ?? '(vacío)', ENT_QUOTES) . " (debe ser 'pruebas')<br>";
    } else {
        echo "✅ Ambiente de pruebas configurado<br>";
    }

    // Verificar que contrato esté validado
    if (!$cfg['contrato_validado']) {
        echo "❌ Contrato NO validado<br>";
        $config_ok = false;
    } else {
        echo "✅ Contrato validado<br>";
    }

    // Verificar que emisor esté confirmado
    if (!$cfg['emisor_confirmado']) {
        echo "❌ Emisor NO confirmado<br>";
        $config_ok = false;
    } else {
        echo "✅ Emisor confirmado<br>";
    }

    // Verificar API Key
    if (empty($cfg['api_key'])) {
        echo "❌ IMECF_API_KEY está vacía<br>";
        $config_ok = false;
    } else {
        echo "✅ IMECF_API_KEY configurada<br>";
    }

    // Verificar URL
    if (empty($cfg['base_url']) || strpos($cfg['base_url'], 'https') !== 0) {
        echo "❌ Base URL no es HTTPS válida<br>";
        $config_ok = false;
    } else {
        echo "✅ Base URL válida: " . htmlspecialchars($cfg['base_url'], ENT_QUOTES) . "<br>";
    }

    // Verificar tipos autorizados
    if (empty($cfg['tipos_autorizados'])) {
        echo "❌ No hay tipos autorizados<br>";
        $config_ok = false;
    } else {
        echo "✅ Tipos autorizados: " . implode(', ', $cfg['tipos_autorizados']) . "<br>";
    }

    // Verificar datos del emisor
    $emisor = $cfg['emisor'];
    echo "<h3>Datos del Emisor:</h3>";

    if (empty($emisor['RNCEmisor']) || $emisor['RNCEmisor'] === '00000000000') {
        echo "❌ RNC Emisor no configurado o es placeholder (00000000000)<br>";
        $config_ok = false;
    } else {
        echo "✅ RNC: " . htmlspecialchars($emisor['RNCEmisor'], ENT_QUOTES) . "<br>";
    }

    if (empty($emisor['RazonSocialEmisor'])) {
        echo "❌ Razón social vacía<br>";
        $config_ok = false;
    } else {
        echo "✅ Razón Social: " . htmlspecialchars($emisor['RazonSocialEmisor'], ENT_QUOTES) . "<br>";
    }

    if (empty($emisor['DireccionEmisor'])) {
        echo "❌ Dirección vacía<br>";
        $config_ok = false;
    } else {
        echo "✅ Dirección: " . htmlspecialchars($emisor['DireccionEmisor'], ENT_QUOTES) . "<br>";
    }

    if (empty($emisor['CorreoEmisor'])) {
        echo "❌ Correo vacío<br>";
        $config_ok = false;
    } else {
        echo "✅ Correo: " . htmlspecialchars($emisor['CorreoEmisor'], ENT_QUOTES) . "<br>";
    }

} catch (Throwable $e) {
    echo "❌ Error en configuración: " . htmlspecialchars($e->getMessage(), ENT_QUOTES) . "<br>";
    $config_ok = false;
}

// 3. ESTADO DE LA BASE DE DATOS
echo "<h2>3️⃣ Estado de Facturas en BD</h2>";
try {
    $stmt = $conexion->prepare("
        SELECT
            estado,
            COUNT(*) as total
        FROM factura_ecf
        GROUP BY estado
        ORDER BY total DESC
    ");
    $stmt->execute();
    $resultado = $stmt->get_result();

    while ($fila = $resultado->fetch_assoc()) {
        $emoji = match($fila['estado']) {
            'ENVIANDO' => '📤',
            'Aceptado' => '✅',
            'Aceptado Condicional' => '⚠️',
            'Rechazado' => '❌',
            'PENDIENTE_CONFIGURACION' => '⏳',
            'ERROR_PREPARACION' => '🔴',
            default => '❓'
        };

        echo "$emoji {$fila['estado']}: {$fila['total']}<br>";
    }
    $stmt->close();
} catch (Throwable $e) {
    echo "⚠️ No se pudo obtener estado: " . htmlspecialchars($e->getMessage(), ENT_QUOTES) . "<br>";
}

// 4. ÚLTIMO ENVÍO
echo "<h2>4️⃣ Últimos Envíos</h2>";
try {
    $stmt = $conexion->prepare("
        SELECT
            fe.factura_id,
            fe.tipo_ecf,
            fe.estado,
            fe.encf,
            fe.error_mensaje,
            fe.fecha_envio,
            fe.intentos,
            f.numero_documento
        FROM factura_ecf fe
        JOIN factura f ON f.id_facturas = fe.factura_id
        ORDER BY fe.fecha_envio DESC
        LIMIT 5
    ");
    $stmt->execute();
    $resultado = $stmt->get_result();

    if ($resultado->num_rows === 0) {
        echo "⏳ No hay envíos registrados<br>";
    } else {
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>Factura</th><th>Tipo</th><th>Estado</th><th>eNCF</th><th>Error</th><th>Intentos</th><th>Fecha</th></tr>";

        while ($fila = $resultado->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($fila['numero_documento'], ENT_QUOTES) . "</td>";
            echo "<td>" . htmlspecialchars($fila['tipo_ecf'], ENT_QUOTES) . "</td>";
            echo "<td>" . htmlspecialchars($fila['estado'], ENT_QUOTES) . "</td>";
            echo "<td>" . htmlspecialchars($fila['encf'] ?? '-', ENT_QUOTES) . "</td>";
            echo "<td>" . htmlspecialchars($fila['error_mensaje'] ?? '-', ENT_QUOTES) . "</td>";
            echo "<td>" . htmlspecialchars($fila['intentos'], ENT_QUOTES) . "</td>";
            echo "<td>" . htmlspecialchars($fila['fecha_envio'], ENT_QUOTES) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    $stmt->close();
} catch (Throwable $e) {
    echo "⚠️ No se pudo obtener historial: " . htmlspecialchars($e->getMessage(), ENT_QUOTES) . "<br>";
}

// RESUMEN FINAL
echo "<hr>";
if ($config_ok) {
    echo "<h2 style='color: green;'>✅ CONFIGURACIÓN CORRECTA - LISTO PARA ENVIAR</h2>";
} else {
    echo "<h2 style='color: red;'>❌ FALTA CONFIGURAR VARIABLES</h2>";
    echo "<p>Próximos pasos:</p>";
    echo "<ol>";
    echo "<li>Actualizar Cloud Run con variables de entorno correctas</li>";
    echo "<li>O configurar .env si estás en desarrollo local</li>";
    echo "<li>Verificar que IMECF_API_KEY esté en Secret Manager de GCP</li>";
    echo "</ol>";
}
?>

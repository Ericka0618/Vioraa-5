<?php
/**
 * TEST ECF - Validación de Formato y Test de Envío a IMECF
 * Acceso: /Viora/mantenimientos/ecf_test.php?admin=1
 */

session_start();

if (empty($_SESSION['logged_in'])) {
    http_response_code(403);
    die('No autorizado');
}

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/ecf_service.php';

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        h1 { color: #333; }
        .section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; }
        .success { background-color: #d4edda; border-color: #c3e6cb; }
        .error { background-color: #f8d7da; border-color: #f5c6cb; }
        .info { background-color: #d1ecf1; border-color: #bee5eb; }
        code { background: #f4f4f4; padding: 2px 5px; }
        table { border-collapse: collapse; width: 100%; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        pre { background: #f4f4f4; padding: 10px; overflow-x: auto; }
    </style>
</head>
<body>
<h1>🧪 TEST ECF - Validación y Envío a IMECF</h1>
<hr>";

// 1. VERIFICAR CONFIGURACIÓN
echo "<div class='section info'>
<h2>1️⃣ Verificación de Configuración</h2>";

$cfg = ecf_configuracion();

$checks = [
    'ECF_ENABLED' => getenv('ECF_ENABLED') === 'true' ? '✅' : '❌',
    'RNC' => !empty($cfg['emisor']['RNCEmisor']) && $cfg['emisor']['RNCEmisor'] !== '00000000000' ? '✅' : '❌',
    'Razón Social' => !empty($cfg['emisor']['RazonSocialEmisor']) ? '✅' : '❌',
    'API Key' => !empty($cfg['api_key']) ? '✅' : '❌',
    'Base URL' => !empty($cfg['base_url']) ? '✅' : '❌',
];

foreach ($checks as $check => $status) {
    echo "$status <strong>$check</strong><br>";
}

echo "</div>";

// 2. MOSTRAR CONFIGURACIÓN ACTUAL
echo "<div class='section'>
<h2>2️⃣ Configuración Actual de UTESA</h2>
<table>
<tr><th>Campo</th><th>Valor</th></tr>";

$fields = [
    'RNC' => $cfg['emisor']['RNCEmisor'],
    'Razón Social' => $cfg['emisor']['RazonSocialEmisor'],
    'Nombre Comercial' => $cfg['emisor']['NombreComercial'],
    'Dirección' => $cfg['emisor']['DireccionEmisor'],
    'Teléfono' => $cfg['emisor']['TelefonoEmisor'],
    'Correo' => $cfg['emisor']['CorreoEmisor'],
    'Base URL' => $cfg['base_url'],
];

foreach ($fields as $key => $value) {
    echo "<tr><td>$key</td><td>" . htmlspecialchars($value, ENT_QUOTES) . "</td></tr>";
}

echo "</table></div>";

// 3. COMPARACIÓN CON FACTURA DE UTESA
echo "<div class='section'>
<h2>3️⃣ Comparación con Factura Real de UTESA</h2>
<table>
<tr><th>Campo</th><th>UTESA (Real)</th><th>VIORA (Esperado)</th><th>Estado</th></tr>";

$comparisons = [
    ['Empresa', 'UTESA', $cfg['emisor']['RazonSocialEmisor'], 'RazonSocialEmisor'],
    ['RNC', '132907401', $cfg['emisor']['RNCEmisor'], 'RNCEmisor'],
    ['Dirección', 'Santiago', $cfg['emisor']['DireccionEmisor'], 'DireccionEmisor'],
    ['Teléfono', '829-282-7556', $cfg['emisor']['TelefonoEmisor'], 'TelefonoEmisor'],
    ['Email', 'utesa@utesa.edu.com', $cfg['emisor']['CorreoEmisor'], 'CorreoEmisor'],
];

foreach ($comparisons as [$field, $real, $expected, $key]) {
    $match = strtolower(trim($real)) === strtolower(trim($expected)) ? '✅ Coincide' : '⚠️ Diferente';
    echo "<tr><td>$field</td><td>$real</td><td>" . htmlspecialchars($expected, ENT_QUOTES) . "</td><td>$match</td></tr>";
}

echo "</table></div>";

// 4. SIMULAR PAYLOAD E32
echo "<div class='section'>
<h2>4️⃣ Payload de Ejemplo (E32 - Consumo)</h2>
<p>Esto es lo que se enviará a IMECF:</p>";

$fechaHoy = date('d-m-Y');
$horaHoy = date('H:i:s');

$payload_ejemplo = [
    'TipoeCF' => 32,
    'Encabezado' => [
        'Emisor' => [
            'RNCEmisor' => $cfg['emisor']['RNCEmisor'],
            'RazonSocialEmisor' => $cfg['emisor']['RazonSocialEmisor'],
            'NombreComercial' => $cfg['emisor']['NombreComercial'],
            'DireccionEmisor' => $cfg['emisor']['DireccionEmisor'],
            'TelefonoEmisor' => $cfg['emisor']['TelefonoEmisor'],
            'CorreoEmisor' => $cfg['emisor']['CorreoEmisor'],
            'FechaEmision' => $fechaHoy,
        ],
        'Comprador' => [
            'RNCComprador' => null,  // E32 sin RNC (consumo)
            'RazonSocialComprador' => null,
        ],
        'Totales' => [
            'MontoGravado' => '1888.50',
            'MontoExento' => '0.00',
            'MontoNoFacturable' => '0.00',
            'TotalITBIS' => '0.00',
            'TotalRNC' => '1888.50',
        ],
    ],
    'DetallesItems' => [
        [
            'NumeroLinea' => 1,
            'CodigoProducto' => 'SRV001',
            'Descripcion' => 'Servicio de Educación',
            'Cantidad' => 1,
            'PrecioUnitario' => '1888.50',
            'MontoLineaItem' => '1888.50',
        ]
    ],
    'FechaHoraFirma' => "$fechaHoy $horaHoy",
];

echo "<pre>" . json_encode($payload_ejemplo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";
echo "</div>";

// 5. TESTING
echo "<div class='section info'>
<h2>5️⃣ Pasos para Test Completo</h2>
<ol>
    <li><strong>Verifica que el .env esté configurado correctamente</strong>
        <br>Revisa la tabla arriba. Todos deben coincidir o estar ✅
    </li>
    <li><strong>Reinicia Apache</strong>
        <br>Windows: Servicios → Apache24 → Reiniciar
        <br>Mac: <code>sudo apachectl restart</code>
        <br>Linux: <code>sudo systemctl restart apache2</code>
    </li>
    <li><strong>Crea una factura de prueba</strong>
        <br>Ve a: Facturación → Nueva Factura
        <br>Llena los datos y guarda
    </li>
    <li><strong>Revisa el Panel de Monitoreo</strong>
        <br>Ve a: <code>/Viora/mantenimientos/ecf_monitoreo.php</code>
        <br>Busca el estado: debe ser ✅ Aceptado (si IMECF_API_KEY es válida)
        <br>O ⏳ PENDIENTE_CONFIGURACION (si IMECF_API_KEY es inválida)
    </li>
    <li><strong>Revisa el Panel de Debug</strong>
        <br>Ve a: <code>/Viora/mantenimientos/ecf_debug.php?admin=1</code>
        <br>Deberías ver: ✅ CONFIGURACIÓN CORRECTA
    </li>
</ol>
</div>";

// 6. NOTAS IMPORTANTES
echo "<div class='section error'>
<h2>⚠️ Notas Importantes</h2>
<ul>
    <li><strong>IMECF_API_KEY es obligatoria</strong>
        <br>Sin ella, las facturas quedan en PENDIENTE_CONFIGURACION
    </li>
    <li><strong>El ambiente es 'pruebas'</strong>
        <br>Las facturas se envían a sandbox de IMECF, no a producción
    </li>
    <li><strong>Los eNCF generados son válidos solo en DGII</strong>
        <br>No son reutilizables entre ambientes
    </li>
    <li><strong>Máximo 5 reintentos automáticos</strong>
        <br>Después, debes reintentar manualmente desde panel
    </li>
</ul>
</div>";

// 7. RESULTADO ESPERADO
echo "<div class='section success'>
<h2>✅ Resultado Esperado Después de Test</h2>
<p>Factura creada en VIORA:</p>
<pre>
Empresa: UTESA
RNC: 132907401
Tipo: E32 (Factura de Consumo)
Estado: Aceptado ✅
eNCF: E320000XXXXX (asignado por DGII)
Código de Seguridad: M9ELG/ (similar al de la factura real)
Fecha: Hoy
</pre>
</div>";

echo "</body>
</html>";
?>

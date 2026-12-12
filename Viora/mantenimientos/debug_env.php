<?php
/**
 * DEBUG ENV - Verifica qué variables están cargadas
 * Acceso: /Viora/mantenimientos/debug_env.php?admin=1
 */

session_start();

if (empty($_SESSION['logged_in'])) {
    http_response_code(403);
    die('No autorizado');
}

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <style>
        body { font-family: monospace; margin: 20px; }
        .section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; }
        .success { background-color: #d4edda; }
        .error { background-color: #f8d7da; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        pre { background: #f4f4f4; padding: 10px; overflow-x: auto; }
    </style>
</head>
<body>
<h1>🔍 DEBUG ENV - Verificación de Variables de Entorno</h1>
<hr>";

// 1. VERIFICAR .env
echo "<div class='section'><h2>1. Archivo .env</h2>";
$env_path = __DIR__ . '/../../.env';
if (file_exists($env_path)) {
    echo "✅ .env encontrado en: $env_path<br>";
    echo "Tamaño: " . filesize($env_path) . " bytes<br>";
    echo "Readable: " . (is_readable($env_path) ? 'Sí' : 'No') . "<br>";

    echo "<h3>Contenido:</h3><pre>";
    $contenido = file_get_contents($env_path);
    echo htmlspecialchars($contenido);
    echo "</pre>";
} else {
    echo "❌ .env NO encontrado en: $env_path<br>";
}
echo "</div>";

// 2. VARIABLES CARGADAS
echo "<div class='section'><h2>2. Variables de Entorno Cargadas</h2>";

$vars_importantes = [
    'ECF_ENABLED',
    'ECF_AMBIENTE',
    'ECF_EMISOR_RNC',
    'ECF_EMISOR_RAZON_SOCIAL',
    'ECF_EMISOR_CORREO',
    'IMECF_API_KEY',
    'ECF_BASE_URL',
];

echo "<table>";
echo "<tr><th>Variable</th><th>Valor</th><th>Estado</th></tr>";

foreach ($vars_importantes as $var) {
    $valor = getenv($var);
    $status = $valor ? '✅' : '❌';
    $display = $valor ? (strlen($valor) > 50 ? substr($valor, 0, 50) . '...' : $valor) : '(vacío)';
    echo "<tr>";
    echo "<td>$var</td>";
    echo "<td><code>" . htmlspecialchars($display) . "</code></td>";
    echo "<td>$status</td>";
    echo "</tr>";
}

echo "</table></div>";

// 3. VERIFICAR CARGA MANUAL
echo "<div class='section'><h2>3. Test de Carga Manual</h2>";

// Leer .env manualmente
$env_vars = [];
if (file_exists($env_path) && is_readable($env_path)) {
    $líneas = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($líneas as $línea) {
        if (strpos(trim($línea), '#') === 0) continue;
        if (strpos($línea, '=') === false) continue;

        [$clave, $valor] = explode('=', $línea, 2);
        $clave = trim($clave);
        $valor = trim($valor);

        if (in_array($clave, $vars_importantes)) {
            $env_vars[$clave] = $valor;
        }
    }
}

echo "<table>";
echo "<tr><th>Variable</th><th>Desde .env</th><th>getenv()</th><th>Coinciden</th></tr>";

foreach ($vars_importantes as $var) {
    $desde_env = $env_vars[$var] ?? '(no encontrada)';
    $desde_getenv = getenv($var) ?: '(vacío)';
    $coinciden = ($desde_env === $desde_getenv) ? '✅' : '❌';

    echo "<tr>";
    echo "<td>$var</td>";
    echo "<td><code>" . htmlspecialchars(substr($desde_env, 0, 30)) . "</code></td>";
    echo "<td><code>" . htmlspecialchars(substr($desde_getenv, 0, 30)) . "</code></td>";
    echo "<td>$coinciden</td>";
    echo "</tr>";
}

echo "</table></div>";

// 4. VARIABLES DEL SISTEMA
echo "<div class='section'><h2>4. Todas las Variables del Sistema</h2>";
echo "<p>Total: " . count($_ENV) . " variables</p>";

echo "<h3>ECF-Relacionadas:</h3>";
echo "<table>";
echo "<tr><th>Variable</th><th>Valor</th></tr>";

foreach ($_ENV as $key => $value) {
    if (strpos($key, 'ECF') !== false || strpos($key, 'IMECF') !== false) {
        $display = strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value;
        echo "<tr>";
        echo "<td>$key</td>";
        echo "<td><code>" . htmlspecialchars($display) . "</code></td>";
        echo "</tr>";
    }
}

echo "</table></div>";

// 5. RECOMENDACIONES
echo "<div class='section error'><h2>5. Posibles Soluciones</h2>";

$problemas = [];

if (!file_exists($env_path)) {
    $problemas[] = "❌ El archivo .env no existe en: $env_path";
}

if (getenv('ECF_ENABLED') !== 'true') {
    $problemas[] = "❌ ECF_ENABLED no está en 'true'";
}

if (empty(getenv('ECF_EMISOR_RNC'))) {
    $problemas[] = "❌ ECF_EMISOR_RNC está vacío";
}

if (empty(getenv('IMECF_API_KEY'))) {
    $problemas[] = "⚠️ IMECF_API_KEY está vacía (facturas quedarán PENDIENTE_CONFIGURACION)";
}

if ($problemas) {
    echo "<ul>";
    foreach ($problemas as $p) {
        echo "<li>$p</li>";
    }
    echo "</ul>";

    echo "<h3>Soluciones:</h3>";
    echo "<ol>";
    echo "<li>Verifica que .env existe en la raíz del proyecto</li>";
    echo "<li>Comprueba que env_loader.php está siendo llamado en conexion.php</li>";
    echo "<li>Reinicia Apache: <code>net stop Apache2.4 && net start Apache2.4</code></li>";
    echo "<li>Verifica que el archivo .env tiene permisos de lectura</li>";
    echo "<li>Revisa que la ruta en env_loader.php es correcta: __DIR__ . '/../../.env'</li>";
    echo "</ol>";
} else {
    echo "<p style='color: green;'>✅ Todas las variables están configuradas correctamente</p>";
}

echo "</div>";

echo "</body></html>";
?>

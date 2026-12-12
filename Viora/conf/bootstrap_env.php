<?php
/**
 * BOOTSTRAP ECF - Cargador de .env ANTES que cualquier otra cosa
 * Este archivo se incluye lo primero en conexion.php
 */

// Detectar ruta del proyecto
$root_path = dirname(dirname(dirname(__FILE__)));
$env_file = $root_path . '/.env';

// Si existe .env, cargar variables INMEDIATAMENTE
if (file_exists($env_file) && is_readable($env_file)) {
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        // Ignorar comentarios y líneas vacías
        $trimmed = trim($line);
        if (empty($trimmed) || strpos($trimmed, '#') === 0) {
            continue;
        }

        // Buscar =
        if (strpos($line, '=') === false) {
            continue;
        }

        // Dividir
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        // Limpiar comillas
        if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
            (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
            $value = substr($value, 1, -1);
        }

        // Setear - SIEMPRE actualizar si está en .env
        if (!empty($value) && strpos($value, 'your_') === false) {
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("$key=$value");
        }
    }
}

// Funciones helper para acceder a las variables
if (!function_exists('env_get')) {
    function env_get(string $key, ?string $default = null): ?string
    {
        return $_ENV[$key] ?? getenv($key) ?: $default;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $value = env_get($key, '');
        return in_array(strtolower($value), ['true', '1', 'yes'], true) ? true : $default;
    }
}
?>

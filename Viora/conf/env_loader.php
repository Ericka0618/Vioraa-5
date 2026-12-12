<?php
/**
 * Cargador de variables de entorno desde .env
 * Se ejecuta automáticamente en conf/conexion.php
 */

function cargar_env_local(): void
{
    $env_file = __DIR__ . '/../../.env';

    if (!file_exists($env_file)) {
        return; // No hay .env, usar variables del sistema
    }

    $líneas = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($líneas as $línea) {
        // Ignorar comentarios
        if (strpos(trim($línea), '#') === 0) {
            continue;
        }

        // Parsear KEY=VALUE
        if (strpos($línea, '=') === false) {
            continue;
        }

        [$clave, $valor] = explode('=', $línea, 2);
        $clave = trim($clave);
        $valor = trim($valor);

        // Remover comillas si las tiene
        if ((strpos($valor, '"') === 0 && strrpos($valor, '"') === strlen($valor) - 1) ||
            (strpos($valor, "'") === 0 && strrpos($valor, "'") === strlen($valor) - 1)) {
            $valor = substr($valor, 1, -1);
        }

        // Solo setear si no existe
        if (!getenv($clave)) {
            putenv("$clave=$valor");
        }
    }
}

// Cargar automáticamente
cargar_env_local();
?>

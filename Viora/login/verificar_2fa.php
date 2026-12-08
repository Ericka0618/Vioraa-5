<?php

session_start();
header('Cache-Control: private, no-store');
$flujo = $_SESSION['flujo_2fa'] ?? [];
if (($flujo['proposito'] ?? '') !== 'login' || ($_SESSION['logged_in'] ?? false) === true) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/../conf/seguridad_2fa.php';
require_once __DIR__ . '/../conf/seguridad_2fa_formulario.php';
require_once __DIR__ . '/../conf/sesion_autenticada.php';

try {
    $cuenta = viora_2fa_cuenta($conexion, $flujo['uid']);
    if (!viora_2fa_flujo_valido($conexion, $cuenta, $flujo)) {
        unset($_SESSION['flujo_2fa'], $_SESSION['mensaje_2fa']);
        header('Location: login.php?error=verification_expired', true, 303);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        viora_2fa_validar_csrf();
        $accion = $_POST['accion'] ?? '';
        if ($accion === 'cancelar') {
            unset($_SESSION['flujo_2fa'], $_SESSION['mensaje_2fa']);
            header('Location: login.php', true, 303);
            exit;
        }
        if ($accion === 'reenviar') {
            viora_2fa_redirigir('verificar_2fa.php', viora_2fa_enviar($conexion, $_SESSION['flujo_2fa'], true));
        }
        if ($accion === 'verificar') {
            [$resultado, $verificada] = viora_2fa_verificar($conexion, $flujo,
                is_string($_POST['codigo'] ?? null) ? $_POST['codigo'] : '');
            if ($resultado === 'verificado') {
                header('Location: ' . viora_sesion_autenticada($verificada, true), true, 303);
                exit;
            }
            viora_2fa_redirigir('verificar_2fa.php', $resultado);
        }
        http_response_code(400);
        exit('Acción no válida.');
    }
    $datos = viora_2fa_datos_formulario($conexion, $flujo);
    $cuenta['correo'] = viora_2fa_destino($cuenta, 'login');
} catch (Throwable $error) {
    error_log('VIORA: no se pudo procesar la verificación de acceso.');
    header('Location: login.php?error=server_error', true, 303);
    exit;
}

$mensaje = $_SESSION['mensaje_2fa'] ?? '';
unset($_SESSION['mensaje_2fa']);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verificación en dos pasos | VIORA</title>
    <link rel="stylesheet" href="../estilos/login.css">
    <link rel="stylesheet" href="../estilos/seguridad.css">
    <script src="../login/seguridad_2fa.js" defer></script>
</head>
<body>
<div class="login-container seguridad-login">
    <div class="info-panel">
        <div class="brand-logo-top">VIORA</div>
        <h2>Tu propiedad,<br>en buenas manos</h2>
    </div>
    <main class="login-panel">
        <div class="brand-title">VIORA</div>
        <h1 class="welcome-title">Verificación en dos pasos</h1>
        <?php viora_2fa_dibujar_mensaje($mensaje); ?>
        <?php viora_2fa_dibujar_formulario($cuenta, $datos); ?>
    </main>
</div>
</body>
</html>

<?php

session_start();
header('Cache-Control: private, no-store');
if (($_SESSION['logged_in'] ?? false) !== true) {
    header('Location: ../login/login.php');
    exit;
}

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/../conf/seguridad_2fa.php';
require_once __DIR__ . '/../conf/seguridad_2fa_formulario.php';

$uid = (int)($_SESSION['id_usuarios'] ?? 0);
$mensaje = $_SESSION['mensaje_2fa'] ?? '';
unset($_SESSION['mensaje_2fa']);

try {
    $cuenta = viora_2fa_cuenta($conexion, $uid);
    if (!viora_2fa_permite($cuenta) || !viora_subscription_access($conexion, $uid)) {
        http_response_code(403);
        exit('Tu cuenta no tiene acceso a esta página.');
    }
    $principal = viora_2fa_es_principal($cuenta);
    $correoNuevo = viora_2fa_destino($cuenta, 'cambiar_correo');
    $proposito = 'cambiar_correo';
    $flujo = $_SESSION['flujo_2fa'] ?? null;
    if ($flujo && ($flujo['uid'] !== $uid || $flujo['proposito'] !== $proposito
        || !viora_2fa_flujo_valido($conexion, $cuenta, $flujo))) {
        unset($_SESSION['flujo_2fa']);
        $flujo = null;
        $mensaje = 'reiniciar';
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        viora_2fa_validar_csrf();
        $accion = $_POST['accion'] ?? '';
        if ($accion === 'cancelar') {
            unset($_SESSION['flujo_2fa']);
            viora_2fa_redirigir('seguridad.php', '');
        }
        if ($accion === 'iniciar' && !$flujo) {
            $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
            if ($correoNuevo === null) {
                viora_2fa_redirigir('seguridad.php', 'sin_correo');
            }
            if (!viora_clave_valida($clave, $cuenta['clave'])) {
                viora_2fa_auditar($cuenta, 'Confirmar contraseña 2FA', 'Contraseña rechazada', false);
                viora_2fa_redirigir('seguridad.php', 'clave');
            }
            $_SESSION['flujo_2fa'] = viora_2fa_iniciar($cuenta, $proposito);
            viora_2fa_redirigir('seguridad.php', viora_2fa_enviar($conexion, $_SESSION['flujo_2fa'], false));
        }
        if ($accion === 'reenviar' && $flujo) {
            viora_2fa_redirigir('seguridad.php', viora_2fa_enviar($conexion, $_SESSION['flujo_2fa'], true));
        }
        if ($accion === 'verificar' && $flujo) {
            [$resultado] = viora_2fa_verificar($conexion, $flujo,
                is_string($_POST['codigo'] ?? null) ? $_POST['codigo'] : '');
            if (in_array($resultado, ['verificado', 'reiniciar'], true)) {
                unset($_SESSION['flujo_2fa']);
            }
            viora_2fa_redirigir('seguridad.php', $resultado);
        }
        http_response_code(400);
        exit('Acción no válida. Abre nuevamente el formulario.');
    }
    if ($flujo) {
        $datos = viora_2fa_datos_formulario($conexion, $flujo);
    }
} catch (Throwable $error) {
    error_log('VIORA: no se pudo procesar la configuración de seguridad.');
    http_response_code(503);
    exit('La configuración de seguridad no está disponible en este momento.');
}

$fecha = $cuenta['modificado_en']
    ? (new DateTimeImmutable($cuenta['modificado_en'], new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('America/Santo_Domingo'))->format('d/m/Y H:i') . ' (República Dominicana)'
    : 'Sin cambios registrados';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Seguridad de la cuenta | VIORA</title>
    <link rel="stylesheet" href="../estilos/styleP.css">
    <link rel="stylesheet" href="../estilos/manuales.css">
    <link rel="stylesheet" href="../estilos/seguridad.css">
    <script src="../login/seguridad_2fa.js" defer></script>
</head>
<body>
<div class="diseño">
    <?php include __DIR__ . '/../mantenimientos/menu_lateral.php'; ?>
    <main class="contenido ayuda seguridad-cuenta">
        <h1>Seguridad de la cuenta</h1>
        <section class="ayuda-panel">
            <h2>Verificación en dos pasos</h2>
            <dl class="seguridad-estado">
                <dt>Estado</dt><dd><?= $principal ? 'Cuenta principal exenta' : 'Obligatoria' ?></dd>
                <dt>Última modificación</dt><dd><?= viora_2fa_html($fecha) ?></dd>
            </dl>
            <?php viora_2fa_dibujar_mensaje($mensaje); ?>
            <?php if ($flujo): ?>
                <h3>Confirmar correo de verificación</h3>
                <?php viora_2fa_dibujar_formulario(['correo' => $correoNuevo], $datos); ?>
            <?php elseif ($correoNuevo !== null): ?>
                <p>El correo registrado cambió. Confirma tu contraseña y el código que recibas en el nuevo buzón.</p>
                <form method="post" class="seguridad-form">
                    <input type="hidden" name="csrf_2fa" value="<?= viora_2fa_html(viora_2fa_csrf()) ?>">
                    <div class="form-group">
                        <label for="clave">Contraseña actual</label>
                        <input id="clave" name="clave" type="password" autocomplete="current-password" required>
                    </div>
                    <button class="btn-login" type="submit" name="accion" value="iniciar">
                        Verificar nuevo correo
                    </button>
                </form>
            <?php elseif ($principal): ?>
                <p>Esta cuenta inicia sesión con su usuario y contraseña. Los intentos excesivos se bloquean temporalmente y generan una alerta.</p>
            <?php else: ?>
                <p>Usa el código enviado a tu correo confirmado cada vez que inicies sesión. Para actualizarlo, contacta con administración.</p>
            <?php endif; ?>
        </section>
    </main>
</div>
</body>
</html>

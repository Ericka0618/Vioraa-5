<?php
session_start();

require_once __DIR__ . '/../conf/conexion.php';
require_once __DIR__ . '/../conf/seguridad_2fa.php';
require_once __DIR__ . '/../conf/seguridad_admin.php';
require_once __DIR__ . '/../conf/sesion_autenticada.php';

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php?error=method_not_allowed');
    exit;
}

if (($_SESSION['logged_in'] ?? false) === true) {
    header('Location: login.php');
    exit;
}
unset($_SESSION['flujo_2fa'], $_SESSION['mensaje_2fa'], $_SESSION['registro_pendiente_usuario']);

$auditLoginSuccess = false;
register_shutdown_function(static function () use (&$auditLoginSuccess): void {
    if (!$auditLoginSuccess) {
        auditoria_evento('Autenticación', 'Inicio de sesión', 'Intento sin sesión autorizada', false, [], true);
    }
});

// Protección contra fuerza bruta: validar intentos fallidos
$maxIntentos = 5;
$tiempoBloqueo = 900; // 15 minutos en segundos
$intentosFallidos = (int)($_SESSION['login_intentos_fallidos'] ?? 0);
$ultimoIntento = (int)($_SESSION['login_ultimo_intento'] ?? 0);
$ahora = time();

// Si hay bloqueo activo, rechazar
if ($intentosFallidos >= $maxIntentos && ($ahora - $ultimoIntento) < $tiempoBloqueo) {
    header('Location: login.php?error=too_many_attempts');
    exit;
}

// Limpiar intentos si pasó el tiempo de bloqueo
if (($ahora - $ultimoIntento) >= $tiempoBloqueo) {
    $_SESSION['login_intentos_fallidos'] = 0;
    $intentosFallidos = 0;
}

// Recibir datos
$user = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
$pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

if ($user === '' || $pass === '') {
    $_SESSION['login_intentos_fallidos'] = $intentosFallidos + 1;
    $_SESSION['login_ultimo_intento'] = $ahora;
    header('Location: login.php?error=empty_fields');
    exit;
}

// Buscar usuario y su rol
$stmt = $conexion->prepare("
    SELECT
        u.id_usuarios,
        u.nombre,
        u.usuario,
        u.clave,
        u.activo,
        u.estado_cuenta,
        r.nombre AS rol
    FROM usuario u
    INNER JOIN role r
        ON r.id_roles = u.id_rol
    WHERE u.usuario = ?
    LIMIT 1
");

$stmt->bind_param("s", $user);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$stmt->close();

if (!$row && filter_var($user, FILTER_VALIDATE_EMAIL)) {
    $coincidencias = $conexion->execute_query('SELECT u.id_usuarios,u.nombre,u.usuario,u.clave,
        u.activo,u.estado_cuenta,r.nombre AS rol FROM usuario u
        JOIN role r ON r.id_roles=u.id_rol JOIN persona p ON p.id_personas=u.persona_id
        WHERE p.correo=? LIMIT 2', [$user])->fetch_all(MYSQLI_ASSOC);
    $row = count($coincidencias) === 1 ? $coincidencias[0] : null;
}

// Verificar usuario
if (!$row) {
    $_SESSION['login_intentos_fallidos'] = $intentosFallidos + 1;
    $_SESSION['login_ultimo_intento'] = $ahora;
    header('Location: login.php?error=invalid_credentials');
    exit;
}

// Verificar contraseña
$principal = viora_2fa_es_principal($row);
if ($principal) {
    viora_2fa_validar_csrf();
    try {
        $resultadoPrincipal = viora_2fa_acceso_principal($conexion, $row, $user, $pass);
    } catch (Throwable $error) {
        error_log('VIORA: no se pudo comprobar el límite de la cuenta principal.');
        header('Location: login.php?error=server_error', true, 303);
        exit;
    }
    if ($resultadoPrincipal === 'bloqueado') {
        header('Location: login.php?error=too_many_attempts', true, 303);
        exit;
    }
    $claveValida = $resultadoPrincipal === 'valido';
} else {
    $claveValida = viora_clave_valida($pass, (string)$row['clave']);
}

if (!$claveValida) {
    $_SESSION['login_intentos_fallidos'] = $intentosFallidos + 1;
    $_SESSION['login_ultimo_intento'] = $ahora;
    header('Location: login.php?error=invalid_credentials');
    exit;
}

// Reanudar exclusivamente un registro pendiente, después de verificar su contraseña.
// No concede una sesión de acceso ni reactiva cuentas suspendidas.
if (trim($row['rol']) === 'Cliente' && $row['estado_cuenta'] === 'Pendiente de pago') {
    session_regenerate_id(true);
    unset($_SESSION['logged_in']);
    $_SESSION['registro_pendiente_usuario'] = (int)$row['id_usuarios'];
    header('Location: suscripcion.php');
    exit;
}

// Verificar cuenta activa
if ((int)$row['activo'] !== 1) {
    header('Location: login.php?error=inactive');
    exit;
}

// Identificar rol
$rol = trim($row['rol']);

// Los clientes deben tener la cuenta activa
if ($rol === 'Cliente') {

    if ($row['estado_cuenta'] !== 'Activo') {
        header('Location: login.php?error=subscription_required');
        exit;
    }

    // Comprobar suscripción registrada
    $consulta = $conexion->prepare("
        SELECT id_suscripcion
        FROM suscripcion
        WHERE usuario_id = ?
          AND estado = 'Activo'
          AND (fecha_proximo_pago IS NULL OR fecha_proximo_pago > UTC_TIMESTAMP())
        LIMIT 1
    ");

    $consulta->bind_param(
        "i",
        $row['id_usuarios']
    );

    $consulta->execute();
    $suscripcion = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    if (!$suscripcion) {
        session_regenerate_id(true);
        unset($_SESSION['logged_in'], $_SESSION['paypal_subscription_id']);
        $_SESSION['registro_pendiente_usuario'] = (int)$row['id_usuarios'];
        header('Location: suscripcion.php');
        exit;
    }
}

try {
    $cuenta = viora_2fa_cuenta($conexion, (int)$row['id_usuarios']);
    if (!viora_2fa_permite($cuenta) || trim($cuenta['rol']) !== $rol
        || !hash_equals($cuenta['clave'], $row['clave'])
        || !viora_subscription_access($conexion, (int)$row['id_usuarios'])) {
        header('Location: login.php?error=unauthorized');
        exit;
    }
    if (!viora_2fa_es_principal($cuenta)) {
        viora_2fa_validar_csrf();
        if (viora_2fa_destino($cuenta, 'login') === null) {
            viora_2fa_auditar($cuenta, 'Acceso sin correo de seguridad', 'Requiere actualizar el correo con administración', false);
            header('Location: login.php?error=correo_requerido', true, 303);
            exit;
        }
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('No se pudo renovar la sesión previa.');
        }
        $_SESSION = ['flujo_2fa' => viora_2fa_iniciar($cuenta, 'login')];
        $_SESSION['mensaje_2fa'] = viora_2fa_enviar($conexion, $_SESSION['flujo_2fa'], false);
        $auditLoginSuccess = true; // La solicitud del segundo factor tiene su propio evento.
        header('Location: verificar_2fa.php', true, 303);
        exit;
    }
    $destino = viora_sesion_autenticada($cuenta);
    $auditLoginSuccess = true;
    header('Location: ' . $destino);
} catch (Throwable $error) {
    unset($_SESSION['flujo_2fa'], $_SESSION['mensaje_2fa']);
    error_log('VIORA: no se pudo completar el inicio de sesión.');
    header('Location: login.php?error=server_error', true, 303);
}
exit;

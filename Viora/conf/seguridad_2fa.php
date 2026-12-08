<?php

require_once __DIR__ . '/seguridad_correo.php';
require_once __DIR__ . '/subscription_access.php';

const VIORA_2FA_TTL = 300;
const VIORA_2FA_COOLDOWN = 60;
const VIORA_2FA_FLOW_TTL = 900;

function viora_2fa_cuenta(mysqli $db, int $uid): ?array
{
    return $db->execute_query('SELECT u.id_usuarios,u.nombre,u.usuario,u.clave,u.activo,
        r.nombre AS rol,p.correo,s.correo_vinculado,s.modificado_en
        FROM usuario u JOIN role r ON r.id_roles=u.id_rol
        LEFT JOIN persona p ON p.id_personas=u.persona_id
        LEFT JOIN usuario_2fa s ON s.usuario_id=u.id_usuarios
        WHERE u.id_usuarios=? AND r.activo=1', [$uid])->fetch_assoc();
}

function viora_2fa_permite(?array $cuenta): bool
{
    return $cuenta && (int)$cuenta['activo'] === 1
        && in_array(trim($cuenta['rol']), ['Administrador', 'Cliente'], true);
}

function viora_clave_valida(string $clave, string $guardada): bool
{
    return password_get_info($guardada)['algo'] === null
        ? $guardada !== '' && hash_equals($guardada, $clave)
        : password_verify($clave, $guardada);
}

function viora_2fa_hmac(string ...$partes): string
{
    $key = base64_decode(getenv('VIORA_2FA_KEY') ?: '', true);
    if ($key === false || strlen($key) < 32) {
        throw new RuntimeException('Clave de verificación no configurada.');
    }
    return hash_hmac('sha256', json_encode($partes, JSON_THROW_ON_ERROR), $key);
}

function viora_2fa_firma(array $cuenta): string
{
    return viora_2fa_hmac('cuenta', (string)$cuenta['id_usuarios'], $cuenta['clave'],
        (string)$cuenta['correo'], trim($cuenta['rol']), (string)$cuenta['correo_vinculado'],
        (string)$cuenta['modificado_en']);
}

function viora_2fa_csrf(): string
{
    return $_SESSION['csrf_2fa'] ??= bin2hex(random_bytes(32));
}

function viora_2fa_validar_csrf(): void
{
    $token = $_POST['csrf_2fa'] ?? null;
    if (!is_string($token) || !hash_equals(viora_2fa_csrf(), $token)) {
        http_response_code(403);
        exit('La solicitud no es válida. Abre nuevamente el formulario.');
    }
}

function viora_2fa_auditar(array $cuenta, string $accion, string $resultado, bool $ok): void
{
    $actor = auditoria_contexto();
    $actor[0] = (int)$cuenta['id_usuarios'];
    $actor[1] = mb_substr($cuenta['nombre'], 0, 100);
    $actor[2] = mb_substr(trim($cuenta['rol']), 0, 60);
    $actor[3] = viora_2fa_ip();
    auditoria_evento('Seguridad', $accion, $resultado, $ok, [], false, $actor);
}

function viora_2fa_ip(): ?string
{
    $peer = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null;
    if (getenv('K_SERVICE') && $peer === '169.254.169.126') {
        // La URL directa de Cloud Run agrega la IP observada al final de la cadena.
        $forwarded = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        $client = filter_var(trim(end($forwarded)), FILTER_VALIDATE_IP);
        if ($client !== false) {
            return $client;
        }
    }
    return $peer;
}

function viora_2fa_iniciar(array $cuenta, string $proposito): array
{
    return [
        'uid' => (int)$cuenta['id_usuarios'],
        'proposito' => $proposito,
        'firma' => viora_2fa_firma($cuenta),
        'hasta' => time() + VIORA_2FA_FLOW_TTL,
        'id' => null,
    ];
}

function viora_2fa_flujo_valido(mysqli $db, ?array $cuenta, array $flujo): bool
{
    return viora_2fa_permite($cuenta)
        && in_array($flujo['proposito'], ['login', 'cambiar_correo'], true)
        && !viora_2fa_es_principal($cuenta)
        && ($flujo['proposito'] === 'login'
            || (($_SESSION['logged_in'] ?? false) === true && (int)$_SESSION['id_usuarios'] === $flujo['uid']))
        && $flujo['hasta'] > time()
        && hash_equals($flujo['firma'], viora_2fa_firma($cuenta))
        && viora_subscription_access($db, $flujo['uid']);
}

function viora_2fa_enviar(mysqli $db, array &$flujo, bool $reenvio): string
{
    $uid = $flujo['uid'];
    $proposito = $flujo['proposito'];
    $accion = $reenvio ? 'Reenviar código 2FA' : 'Solicitar código 2FA';
    $ip = inet_pton(viora_2fa_ip() ?? '0.0.0.0');
    $db->begin_transaction();
    try {
        $db->execute_query('INSERT INTO usuario_2fa_ip(ip,tocado_en) VALUES (?,UNIX_TIMESTAMP())
            ON DUPLICATE KEY UPDATE tocado_en=UNIX_TIMESTAMP()', [$ip]);
        $db->execute_query('SELECT id_usuarios FROM usuario WHERE id_usuarios=? FOR UPDATE', [$uid]);
        $cuenta = viora_2fa_cuenta($db, $uid);
        if (!viora_2fa_flujo_valido($db, $cuenta, $flujo)) {
            $db->rollback();
            return 'reiniciar';
        }
        if (viora_2fa_destino($cuenta, $proposito) === null) {
            $db->rollback();
            viora_2fa_auditar($cuenta, $accion, 'Correo de cuenta no disponible', false);
            return 'sin_correo';
        }
        $ahora = (int)$db->query('SELECT UNIX_TIMESTAMP()')->fetch_row()[0];
        $usuario = $db->execute_query('SELECT COUNT(*) AS total, MAX(generado_en) AS ultimo
            FROM usuario_2fa_desafio WHERE usuario_id=? AND generado_en > ?', [$uid, $ahora - 3600])->fetch_assoc();
        $porIp = (int)$db->execute_query('SELECT COUNT(*) FROM usuario_2fa_desafio
            WHERE ip=? AND generado_en > ?', [$ip, $ahora - 3600])->fetch_row()[0];
        if ((int)$usuario['total'] >= 5 || $porIp >= 30 || $ahora - (int)$usuario['ultimo'] < VIORA_2FA_COOLDOWN) {
            $db->rollback();
            viora_2fa_auditar($cuenta, $accion, 'Límite temporal de envíos', false);
            return (int)$usuario['total'] >= 5 || $porIp >= 30 ? 'limite' : 'espera';
        }

        $anterior = $db->execute_query('SELECT id,codigo_hmac FROM usuario_2fa_desafio
            WHERE usuario_id=? AND proposito=? ORDER BY generado_en DESC LIMIT 1', [$uid, $proposito])->fetch_assoc();
        do {
            $codigo = sprintf('%06d', random_int(0, 999999));
        } while ($anterior && hash_equals($anterior['codigo_hmac'], viora_2fa_hmac('codigo', $anterior['id'], $codigo)));
        $id = bin2hex(random_bytes(32));
        $mac = viora_2fa_hmac('codigo', $id, $codigo);
        $db->execute_query("UPDATE usuario_2fa_desafio SET estado='invalidado'
            WHERE usuario_id=? AND proposito=? AND estado IN ('enviando','pendiente')", [$uid, $proposito]);
        $db->execute_query("INSERT INTO usuario_2fa_desafio(id,usuario_id,proposito,ip,codigo_hmac,generado_en,vence_en,estado)
            VALUES (?,?,?,?,?,?,?,'enviando')", [$id, $uid, $proposito, $ip, $mac, $ahora, $ahora + VIORA_2FA_TTL]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }

    $flujo['id'] = $id;
    $entregado = viora_enviar_codigo($cuenta, $codigo, $proposito);
    $db->execute_query("UPDATE usuario_2fa_desafio SET estado=? WHERE id=? AND estado='enviando'",
        [$entregado ? 'pendiente' : 'fallo_envio', $id]);
    $vigente = $db->affected_rows === 1;
    viora_2fa_auditar($cuenta, $accion, $entregado ? 'Correo aceptado por el servidor SMTP' : 'No se pudo enviar el correo', $entregado);
    return $entregado && $vigente ? 'enviado' : ($vigente ? 'correo_fallo' : 'reemplazado');
}

function viora_2fa_verificar(mysqli $db, array $flujo, string $codigo): array
{
    $uid = $flujo['uid'];
    $proposito = $flujo['proposito'];
    $db->begin_transaction();
    try {
        $db->execute_query('SELECT id_usuarios FROM usuario WHERE id_usuarios=? FOR UPDATE', [$uid]);
        $cuenta = viora_2fa_cuenta($db, $uid);
        if (!viora_2fa_flujo_valido($db, $cuenta, $flujo)
            || ($destino = viora_2fa_destino($cuenta, $proposito)) === null) {
            $db->rollback();
            return ['reiniciar', null];
        }
        $desafio = $db->execute_query('SELECT *,UNIX_TIMESTAMP() AS ahora FROM usuario_2fa_desafio
            WHERE id=? AND usuario_id=? AND proposito=? FOR UPDATE', [$flujo['id'], $uid, $proposito])->fetch_assoc();
        $resultado = match ($desafio['estado'] ?? '') {
            'bloqueado' => 'bloqueado',
            'pendiente' => (int)$desafio['vence_en'] <= (int)$desafio['ahora'] ? 'vencido' : 'verificar',
            default => 'reemplazado',
        };
        if ($resultado === 'verificar') {
            if (preg_match('/\A[0-9]{6}\z/', $codigo)
                && hash_equals($desafio['codigo_hmac'], viora_2fa_hmac('codigo', $desafio['id'], $codigo))) {
                $db->execute_query("UPDATE usuario_2fa_desafio SET estado='usado',usado_en=UNIX_TIMESTAMP() WHERE id=?", [$desafio['id']]);
                if ($proposito === 'cambiar_correo' || $cuenta['correo_vinculado'] === null) {
                    $db->execute_query('INSERT INTO usuario_2fa(usuario_id,habilitado,modificado_en,correo_vinculado)
                        VALUES (?,1,UTC_TIMESTAMP(6),?) ON DUPLICATE KEY UPDATE
                        habilitado=1, modificado_en=UTC_TIMESTAMP(6), correo_vinculado=?', [$uid, $destino, $destino]);
                    $db->execute_query("UPDATE usuario_2fa_desafio SET estado='invalidado'
                        WHERE usuario_id=? AND estado IN ('enviando','pendiente')", [$uid]);
                }
                $resultado = 'verificado';
            } else {
                $intentos = (int)$desafio['intentos'] + 1;
                $resultado = $intentos >= 5 ? 'bloqueado' : 'incorrecto';
                $db->execute_query('UPDATE usuario_2fa_desafio SET intentos=?,estado=? WHERE id=?',
                    [$intentos, $intentos >= 5 ? 'bloqueado' : 'pendiente', $desafio['id']]);
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
    $ok = $resultado === 'verificado';
    viora_2fa_auditar($cuenta, 'Verificar código 2FA', $ok ? 'Código aceptado' : 'Código rechazado: ' . $resultado, $ok);
    if ($resultado === 'bloqueado' && isset($intentos)) {
        viora_2fa_auditar($cuenta, 'Bloquear código 2FA', 'Cinco intentos fallidos', false);
    }
    if ($ok && ($proposito === 'cambiar_correo' || $cuenta['correo_vinculado'] === null)) {
        viora_2fa_auditar($cuenta, 'Vincular correo 2FA', 'Correo confirmado', true);
    }
    return [$resultado, $cuenta];
}

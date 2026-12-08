<?php

require_once __DIR__ . '/seguridad_2fa.php';

function viora_2fa_acceso_principal(mysqli $db, array $cuenta, string $usuario, string $clave): string
{
    $ip = inet_pton(viora_2fa_ip() ?? '0.0.0.0');
    // Las IP binarias ocupan 4 o 16 bytes. Un byte identifica el límite global de la cuenta.
    $limites = ["\x01" => 10, $ip => 5];
    $ahora = time();
    $db->begin_transaction();
    try {
        $contadores = [];
        foreach ($limites as $alcance => $limite) {
            $db->execute_query('INSERT INTO usuario_2fa_ip(ip,tocado_en) VALUES (?,?)
                ON DUPLICATE KEY UPDATE tocado_en=?', [$alcance, $ahora, $ahora]);
            $estado = $db->execute_query('SELECT admin_fallos,admin_ultimo FROM usuario_2fa_ip WHERE ip=? FOR UPDATE',
                [$alcance])->fetch_assoc();
            $contadores[$alcance] = $ahora - (int)$estado['admin_ultimo'] < 900 ? (int)$estado['admin_fallos'] : 0;
            if ($contadores[$alcance] >= $limite) {
                $db->commit();
                return 'bloqueado';
            }
        }
        $valido = $usuario === 'admin' && viora_clave_valida($clave, $cuenta['clave']);
        $alertar = false;
        foreach ($limites as $alcance => $limite) {
            $fallos = $valido ? 0 : $contadores[$alcance] + 1;
            $db->execute_query('UPDATE usuario_2fa_ip SET admin_fallos=?,admin_ultimo=? WHERE ip=?',
                [$fallos, $valido ? 0 : $ahora, $alcance]);
            $alertar = $alertar || $fallos === $limite;
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
    if ($alertar) {
        viora_2fa_auditar($cuenta, 'Alerta de acceso a cuenta principal', 'Bloqueo de contraseña por intentos fallidos', false);
        error_log('VIORA seguridad: bloqueo de accesos a la cuenta principal.');
        $destino = getenv('VIORA_ADMIN_ALERT_TO') ?: (getenv('VIORA_SMTP_FROM') ?: '');
        $avisado = viora_enviar_correo($destino, 'VIORA | Alerta de acceso a la cuenta principal',
            'VIORA bloqueó temporalmente intentos de acceso a la cuenta principal por contraseñas incorrectas. '
            . 'Consulta Auditoría y Trazabilidad para revisar el evento.');
        viora_2fa_auditar($cuenta, 'Aviso de bloqueo principal', $avisado ? 'Correo aceptado por SMTP' : 'No se pudo enviar el correo de alerta', $avisado);
    }
    return $valido ? 'valido' : 'incorrecto';
}

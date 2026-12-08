<?php

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/seguridad_politica.php';

function viora_enviar_correo(string $destino, string $asunto, string $mensaje): bool
{
    try {
        if (!viora_2fa_correo_valido($destino)) {
            return false;
        }
        $dominio = strtolower(substr(strrchr($destino, '@'), 1));
        $mx = @dns_get_record($dominio, DNS_MX);
        if ($mx === false || (!$mx && !@checkdnsrr($dominio, 'A') && !@checkdnsrr($dominio, 'AAAA'))
            || ($mx && !array_filter($mx, static fn(array $registro): bool => trim($registro['target'] ?? '', '.') !== ''))) {
            return false;
        }
        $host = getenv('VIORA_SMTP_HOST');
        $user = getenv('VIORA_SMTP_USER');
        $password = getenv('VIORA_SMTP_PASSWORD');
        $from = getenv('VIORA_SMTP_FROM');
        $port = (int)(getenv('VIORA_SMTP_PORT') ?: 587);
        if (!$host || !$user || !$password || !$from || !in_array($port, [465, 587], true)) {
            return false;
        }
        require_once __DIR__ . '/vendor/autoload.php';
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->SMTPSecure = $port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $password;
        $mail->SMTPDebug = 0;
        $mail->Timeout = 8;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($from, 'VIORA');
        $mail->addAddress($destino);
        $mail->Subject = $asunto;
        $mail->Body = $mensaje;
        return $mail->send();
    } catch (Throwable $error) {
        // Los diagnósticos del transporte pueden contener el contenido enviado.
        error_log('VIORA: fallo de entrega del correo de verificación.');
        return false;
    }
}

function viora_enviar_codigo(array $cuenta, string $codigo, string $proposito): bool
{
    $destino = viora_2fa_destino($cuenta, $proposito);
    if ($destino === null) {
        return false;
    }
    $accion = $proposito === 'login' ? 'iniciar sesión' : 'confirmar el nuevo correo de verificación';
    return viora_enviar_correo($destino, 'VIORA | Código de seguridad',
        "VIORA\n\nHola, {$cuenta['nombre']}.\n\nUsa este código para $accion: $codigo\n"
        . "Vence en cinco minutos y se puede usar una sola vez.\n\n"
        . 'Si no solicitaste esta acción, ignora el mensaje, no compartas el código y contacta al soporte de VIORA.');
}

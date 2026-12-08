<?php

function viora_2fa_redirigir(string $destino, string $mensaje): never
{
    $_SESSION['mensaje_2fa'] = $mensaje;
    header('Location: ' . $destino, true, 303);
    exit;
}

function viora_2fa_datos_formulario(mysqli $db, array $flujo): array
{
    $estado = $db->execute_query('SELECT estado,vence_en FROM usuario_2fa_desafio
        WHERE id=? AND usuario_id=? AND proposito=?', [$flujo['id'], $flujo['uid'], $flujo['proposito']])->fetch_assoc();
    $tiempo = $db->execute_query('SELECT UNIX_TIMESTAMP() AS ahora,MAX(generado_en) AS ultimo
        FROM usuario_2fa_desafio WHERE usuario_id=?', [$flujo['uid']])->fetch_assoc();
    return [
        'vigencia' => ($estado['estado'] ?? '') === 'pendiente'
            ? max(0, (int)$estado['vence_en'] - (int)$tiempo['ahora']) : 0,
        'espera' => max(0, (int)$tiempo['ultimo'] + VIORA_2FA_COOLDOWN - (int)$tiempo['ahora']),
    ];
}

function viora_2fa_texto(string $mensaje): string
{
    return [
        'enviado' => 'Enviamos un código de seguridad a tu correo.',
        'correo_fallo' => 'No pudimos enviar el código. Puedes solicitar otro cuando termine la espera.',
        'sin_correo' => 'Tu cuenta no tiene un correo registrado válido. Contacta a la administración.',
        'espera' => 'Espera 60 segundos desde el último envío para pedir otro código.',
        'limite' => 'Alcanzaste el límite de envíos. Inténtalo nuevamente más tarde.',
        'bloqueado' => 'Este código se bloqueó después de cinco intentos. Solicita uno nuevo.',
        'incorrecto' => 'El código es incorrecto. Revisa el correo e inténtalo de nuevo.',
        'vencido' => 'El código venció. Solicita uno nuevo.',
        'reemplazado' => 'Este código ya no está disponible. Solicita uno nuevo.',
        'reiniciar' => 'La verificación terminó o los datos de tu cuenta cambiaron. Empieza nuevamente.',
        'clave' => 'La contraseña no coincide.',
        'verificado' => 'Guardamos el cambio de seguridad.',
        'error' => 'La verificación no está disponible en este momento. Intenta nuevamente.',
    ][$mensaje] ?? '';
}

function viora_2fa_html(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function viora_2fa_dibujar_mensaje(string $mensaje): void
{
    if ($mensaje !== '') {
        $correcto = in_array($mensaje, ['enviado', 'verificado'], true);
        echo '<p class="seguridad-aviso' . ($correcto ? ' seguridad-aviso-exito' : '')
            . '" role="' . ($correcto ? 'status' : 'alert') . '">' . viora_2fa_html(viora_2fa_texto($mensaje)) . '</p>';
    }
}

function viora_2fa_dibujar_formulario(array $cuenta, array $datos): void
{
    [$local, $dominio] = explode('@', (string)$cuenta['correo'], 2) + ['', ''];
    $correo = $dominio === '' ? 'Correo sin registrar' : mb_substr($local, 0, 1) . '•••@' . $dominio;
    $csrf = viora_2fa_html(viora_2fa_csrf());
    ?>
    <p class="seguridad-destino"><?= viora_2fa_html($correo) ?></p>
    <div data-verificacion data-vigencia="<?= $datos['vigencia'] ?>" data-espera="<?= $datos['espera'] ?>">
        <p class="seguridad-tiempo" data-expiracion>
            <?= $datos['vigencia'] > 0 ? 'Tiempo restante del código: ' . gmdate('i:s', $datos['vigencia']) : 'Código sin vigencia. Puedes solicitar otro.' ?>
        </p>
        <?php if ($datos['vigencia'] > 0): ?>
        <form method="post" class="seguridad-form">
            <input type="hidden" name="csrf_2fa" value="<?= $csrf ?>">
            <div class="form-group">
                <label for="codigo">Código de seis dígitos</label>
                <input type="text" name="codigo" id="codigo" inputmode="numeric" autocomplete="one-time-code"
                    pattern="[0-9]{6}" maxlength="6" required>
            </div>
            <button class="btn-login" type="submit" name="accion" value="verificar">Verificar código</button>
        </form>
        <?php endif; ?>
        <form method="post" class="seguridad-reenvio">
            <input type="hidden" name="csrf_2fa" value="<?= $csrf ?>">
            <button class="seguridad-enlace" type="submit" name="accion" value="reenviar" data-reenviar>Reenviar código</button>
            <span data-espera-texto></span>
        </form>
    </div>
    <form method="post">
        <input type="hidden" name="csrf_2fa" value="<?= $csrf ?>">
        <button class="seguridad-enlace" type="submit" name="accion" value="cancelar">
            <?= ($_SESSION['flujo_2fa']['proposito'] ?? '') === 'login' ? 'Volver al inicio de sesión' : 'Cancelar cambio' ?>
        </button>
    </form>
    <?php
}

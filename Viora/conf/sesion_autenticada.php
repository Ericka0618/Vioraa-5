<?php

require_once __DIR__ . '/seguridad_politica.php';

function viora_sesion_autenticada(array $cuenta, bool $segundoFactor = false): string
{
    if (!$segundoFactor && !viora_2fa_es_principal($cuenta)) {
        throw new LogicException('Falta verificar el segundo factor.');
    }
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('No se pudo renovar la sesión.');
    }
    $rol = trim($cuenta['rol']);
    $_SESSION = [
        'logged_in' => true,
        'id_usuarios' => (int)$cuenta['id_usuarios'],
        'nombre_usuario' => $cuenta['nombre'],
        'usuario' => $cuenta['usuario'],
        'rol' => $rol,
    ];
    auditoria_evento('Autenticación', 'Inicio de sesión', 'Sesión autorizada', true,
        [['usuario', (string)$cuenta['id_usuarios']]], false, auditoria_contexto());
    return $rol === 'Cliente' ? '../mantenimientos/catalogo.php' : 'principal.php';
}

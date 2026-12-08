<?php

function viora_2fa_es_principal(array $cuenta): bool
{
    return trim($cuenta['rol'] ?? '') === 'Administrador';
}

function viora_2fa_correo_valido(?string $correo): bool
{
    if ($correo === null || strlen($correo) > 120 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $dominio = strtolower(substr(strrchr($correo, '@'), 1));
    return str_contains($dominio, '.')
        && !preg_match('/(?:^|\.)(?:example\.(?:com|net|org|edu)|example|test|invalid|localhost|local|home\.arpa)\z/i', $dominio);
}

function viora_2fa_destino(array $cuenta, string $proposito): ?string
{
    if (viora_2fa_es_principal($cuenta)) {
        return null;
    }
    $registrado = $cuenta['correo'] ?? null;
    $vinculado = $cuenta['correo_vinculado'] ?? null;
    $destino = match ($proposito) {
        'login' => $vinculado ?? $registrado,
        'cambiar_correo' => $vinculado && strcasecmp($registrado ?? '', $vinculado) !== 0 ? $registrado : null,
        default => null,
    };
    return viora_2fa_correo_valido($destino) ? $destino : null;
}

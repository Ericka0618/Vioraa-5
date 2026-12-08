-- Aplicar después del respaldo. Solo se amplían tablas de seguridad existentes.
ALTER TABLE usuario_2fa ADD COLUMN correo_vinculado VARCHAR(120) NULL;

ALTER TABLE usuario_2fa_desafio
    MODIFY COLUMN proposito ENUM('login','activar','desactivar','cambiar_correo') NOT NULL;

ALTER TABLE usuario_2fa_ip
    ADD COLUMN admin_fallos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN admin_ultimo BIGINT UNSIGNED NOT NULL DEFAULT 0;

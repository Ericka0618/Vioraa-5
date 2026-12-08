CREATE TABLE IF NOT EXISTS usuario_2fa (
    usuario_id BIGINT NOT NULL PRIMARY KEY,
    habilitado TINYINT(1) NOT NULL,
    modificado_en DATETIME(6) NOT NULL,
    correo_vinculado VARCHAR(120) NULL,
    CONSTRAINT fk_usuario_2fa_usuario FOREIGN KEY (usuario_id) REFERENCES usuario(id_usuarios) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuario_2fa_ip (
    ip VARBINARY(16) NOT NULL PRIMARY KEY,
    tocado_en BIGINT UNSIGNED NOT NULL,
    admin_fallos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    admin_ultimo BIGINT UNSIGNED NOT NULL DEFAULT 0,
    INDEX (tocado_en)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuario_2fa_desafio (
    id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    usuario_id BIGINT NOT NULL,
    proposito ENUM('login','activar','desactivar','cambiar_correo') NOT NULL,
    ip VARBINARY(16) NOT NULL,
    codigo_hmac CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    generado_en BIGINT UNSIGNED NOT NULL,
    vence_en BIGINT UNSIGNED NOT NULL,
    intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    estado ENUM('enviando','pendiente','invalidado','fallo_envio','bloqueado','usado') NOT NULL,
    usado_en BIGINT UNSIGNED NULL,
    INDEX (usuario_id, generado_en),
    INDEX (ip, generado_en),
    INDEX (generado_en),
    CONSTRAINT fk_usuario_2fa_desafio_usuario FOREIGN KEY (usuario_id) REFERENCES usuario(id_usuarios) ON DELETE CASCADE
) ENGINE=InnoDB;

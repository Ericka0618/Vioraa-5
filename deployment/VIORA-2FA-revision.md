# VIORA · Corrección del 404 de Seguridad de la cuenta

7 de diciembre de 2026 · República Dominicana

## Causa confirmada

Cloud Run dirige el 100 % del tráfico público de `viora` a `viora-00036-hem`. Apache ejecuta la aplicación desde `/var/www/html`. A las 21:02:06 (hora de República Dominicana), el registro de Apache para esa revisión indicó `script '/var/www/html/configuracion/seguridad.php' not found or unable to stat` y Cloud Run registró HTTP 404.

El archivo local existe en `Viora/configuracion/seguridad.php`. Los enlaces de ambos roles usan ese mismo nombre, incluidas las minúsculas. Docker copia `Viora/` al DocumentRoot y el inventario de carga incluye la pantalla, la ruta de verificación y el archivo de dependencias. La revisión pública tiene el digest `sha256:abc8621986e19a66f82177f3bb1c483c704d842f05a8d0d76d86d3c7e788e450`, anterior a las imágenes que contienen 2FA.

## Cambios

- `deployment/cloudbuild-verify.yaml` comprueba que la imagen incluya pantallas, dependencias, estilos y JavaScript de 2FA. Verifica las dos redirecciones de acceso anónimo y el HTTP 403 de la ruta interna de PHPMailer.
- `Viora/conf/seguridad_2fa.php` usa la dirección de cliente que el proxy conocido de la URL directa de Cloud Run agrega al final de la cadena de red. En conexiones directas conserva la IP del socket. La corrección se aplica a la cuota de envíos y a la auditoría de 2FA.
- `deployment/VIORA-2FA-operacion.md` documenta el ingreso de Cloud Run y los datos de correo necesarios.
- `deployment/test-2fa.py` usa el bucle de eventos por selector para que el receptor SMTP de pruebas cierre sus conexiones TLS en Windows.

## Base de datos

Cloud SQL ejecuta MySQL 8.0. La consulta de producción se abrió en una transacción de solo lectura. Confirmó la tabla de sesiones compartidas y el identificador de usuario tipo BIGINT. Las tres tablas de 2FA siguen pendientes de migración en producción.

En la base aislada `viora_audit_qa`, el respaldo `1796691788034` terminó correctamente antes de importar `2fa-up.sql`. La migración agregó `usuario_2fa`, `usuario_2fa_desafio` y `usuario_2fa_ip`. Durante QA se agregaron dos cuentas sintéticas para comprobar los permisos de administrador y cliente.

## Correo

La revisión pública carece de las variables `VIORA_SMTP_HOST`, `VIORA_SMTP_PORT`, `VIORA_SMTP_FROM`, `VIORA_SMTP_USER`, `VIORA_SMTP_PASSWORD` y `VIORA_2FA_KEY`. La candidata utiliza una clave HMAC de QA de Secret Manager. Para verificar la recepción real hacen falta un servidor SMTP, un remitente verificado, referencias con versiones del usuario y contraseña SMTP y buzones autorizados para los dos roles.

En Cloud Run, vincula usuario, contraseña y HMAC desde Secret Manager y define host, puerto y remitente como variables del servicio. PHPMailer exige TLS. Usa 587 con STARTTLS o 465 con TLS implícito. [Guía de operación](VIORA-2FA-operacion.md)

## Validación

Las 55 pruebas locales cubrieron acceso de ambos roles, activación y desactivación, entrega mediante SMTP de QA, código correcto, incorrecto, expirado y reutilizado, reenvío, bloqueo, fallo SMTP, CSRF y acceso directo. La prueba concurrente confirmó que un código solo abre una sesión. [Resultados locales](2fa-evidencias/resultados.json)

La imagen de Cloud Build superó las comprobaciones de archivos, sintaxis PHP y Apache, extensiones, arranque y controles HTTP. Su digest es `sha256:4645f5d267c57bc9ff8249c1f030ffd4a73ca37a1ff3a46464e9ba76da74dc7c`. [Compilación](https://console.cloud.google.com/cloud-build/builds;region=us-central1/b5e736b2-fc62-4629-9035-18c0e57d1811?project=1055595302579)

## Revisiones de Cloud Run

| Revisión | Tráfico de servicio | Ruta de validación |
| --- | ---: | --- |
| `viora-audit-qa-qa-2fa-review-ip` | 0 % | [Seguridad de la cuenta en QA](https://qa-2fa-review---viora-audit-qa-6ikx2ezlba-uc.a.run.app/configuracion/seguridad.php) |
| `viora-audit-qa-qa-2fa-peer-ip` | 0 % | [Seguridad de la cuenta en la segunda revisión](https://qa-2fa-peer---viora-audit-qa-6ikx2ezlba-uc.a.run.app/configuracion/seguridad.php) |

Las URLs de QA requieren identidad IAM autorizada. Una vez superado ese ingreso, VIORA responde HTTP 302 hacia el inicio de sesión cuando falta sesión de la aplicación. Con sesión válida, la pantalla responde HTTP 200 para ambos roles.

El tráfico normal de QA conserva `viora-audit-qa-00006-hxf`. Producción conserva el 100 % en `viora-00036-hem`. La URL pública sigue respondiendo HTTP 404 mientras el tráfico se dirija a esa revisión.

## Pruebas en Cloud Run

- Ambos roles abrieron Seguridad de la cuenta y su módulo correspondiente. La sesión se regeneró al acceder y el cierre eliminó el acceso desde ambas revisiones.
- Se preparó el estado inicial activo de 2FA únicamente para las dos cuentas sintéticas, para probar el acceso cuando falta SMTP. La segunda revisión reconoció el desafío iniciado en la primera. El acceso directo y el POST sin CSRF quedaron bloqueados. Cancelar en una revisión cerró el desafío en la otra.
- Cloud SQL conservó el HMAC y el estado de fallo de envío sin marcar los códigos como usados. Auditoría atribuyó ambos fallos a las cuentas de prueba. La cuota derivó la IP del ingreso y descartó direcciones inyectadas en la cabecera de prueba.
- Las cuentas sintéticas se desactivaron al terminar. El envío externo con recepción y la activación o desactivación completa en Cloud Run quedan pendientes de configurar el relay y los buzones autorizados. La promoción pública requiere completar esas validaciones y obtener autorización explícita.

[Resultados de Cloud Run](2fa-evidencias/revision-qa-pruebas.json)

### Capturas

- [Cloud Run · Configuración del administrador](2fa-evidencias/cloud-seguridad-admin.png)
- [Cloud Run · Configuración del cliente](2fa-evidencias/cloud-seguridad-cliente.png)
- [Cloud Run · Verificación con la entrega indisponible](2fa-evidencias/cloud-desafio-sin-smtp.png)
- [QA local · Verificación con código emitido](2fa-evidencias/verificacion-escritorio.png)

# Operación de la verificación en dos pasos de VIORA

## Activar y desactivar

1. Inicia sesión y abre **Configuración → Seguridad de la cuenta**.
2. Consulta el estado y la fecha de la última modificación. Selecciona **Activar verificación** o **Desactivar verificación**.
3. Introduce la contraseña actual. VIORA envía un código al correo registrado en la ficha de persona vinculada a la cuenta.
4. Introduce los seis dígitos y selecciona **Verificar código**. La pantalla confirma el cambio.
5. Con 2FA activada, al volver a iniciar sesión se pide un código de acceso nuevo después de validar la contraseña. Puedes entrar con tu usuario o con un correo vinculado a una sola cuenta.

Si el correo falta o es incorrecto, actualiza la ficha de la persona de la cuenta mediante la administración. Configuración y verificación respetan los permisos del rol y el estado de suscripción. El acceso a Auditoría y Trazabilidad corresponde al administrador.

## Configuración del entorno

| Variable | Valor |
| --- | --- |
| `VIORA_2FA_KEY` | Clave aleatoria de al menos 32 bytes codificada en Base64. Usar la misma versión en las instancias de cada ambiente. |
| `VIORA_SMTP_HOST` | Host del relay SMTP autorizado. |
| `VIORA_SMTP_PORT` | `587` para STARTTLS, o `465` para TLS implícito. |
| `VIORA_SMTP_FROM` | Remitente verificado por el proveedor. |
| `VIORA_SMTP_USER` | Usuario de la credencial SMTP. |
| `VIORA_SMTP_PASSWORD` | Contraseña o token SMTP del proveedor. |
| `DB_SESSION_ENABLED` | `true` en Cloud Run. Requiere la tabla `viora_runtime_sessions` existente. |

PHP necesita OpenSSL y PHPMailer. El contenedor instala la versión fijada en `Viora/conf/composer.lock`. Para XAMPP o PHP local, ejecuta `composer --working-dir=Viora/conf install --no-dev` y exporta las variables al proceso que sirve la aplicación. Usa HTTPS en QA.

En Cloud Run, crea secretos separados por ambiente para HMAC, usuario SMTP y contraseña SMTP. Concede `roles/secretmanager.secretAccessor` de cada secreto a la cuenta que ejecuta el servicio y vincula versiones numéricas a las tres variables. Define host, puerto y remitente como variables normales. Entrega los valores por Secret Manager, fuera del código y de la conversación. [Configuración de secretos en Cloud Run](https://docs.cloud.google.com/run/docs/configuring/services/secrets)

En la URL directa de Cloud Run, la cuota usa la dirección que el proxy de plataforma agrega al final de `X-Forwarded-For` cuando Apache identifica al proxy conocido. En conexiones directas usa `REMOTE_ADDR`. Valida la atribución desde dos redes si se incorpora otro balanceador o se cambia la topología de ingreso.

## Migración y publicación

1. En QA, verifica el esquema, la tabla de sesiones y la auditoría. Toma un respaldo de la base antes de importar [2fa-up.sql](2fa-up.sql). Valida las tres tablas y repite la importación para comprobar que sea idempotente.
2. Despliega la imagen candidata en un servicio HTTPS autenticado, con base y correo de pruebas. Verifica acceso de ambos roles, correo recibido, fallo de entrega, auditoría y balanceo entre dos instancias con las mismas sesiones y la misma clave HMAC. La imagen incluye PHPMailer y utiliza las variables y los secretos descritos arriba.
3. Tras la autorización explícita de producción, registra la revisión actual y crea un respaldo nuevo de Cloud SQL. Aplica [2fa-up.sql](2fa-up.sql) con la cuenta de migración antes de desplegar la imagen. Usa la configuración actual de Cloud SQL, volúmenes y cuenta de servicio al crear una revisión candidata con cero tráfico. Usa una etiqueta para validarla con una cuenta autorizada de cada rol.
4. Promueve la candidata cuando estén verificados el correo, las sesiones, los límites de envío y el acceso por rol. Comprueba de nuevo el flujo público mediante HTTPS.
5. Para una incidencia durante la promoción, devuelve el tráfico a la revisión previa y conserva las tablas para investigar y recuperar preferencias. Aplica [2fa-down.sql](2fa-down.sql) solo después de retirar todas las revisiones que las usan y exportar el estado de 2FA. Revierte la migración únicamente si se autoriza perder las preferencias y desafíos activos.

El código caduca a los cinco minutos. El manejo operativo puede depurar registros de desafíos y filas de control IP con más de siete días, en lotes y durante mantenimiento de la base. La consulta de eventos históricos usa la retención de Auditoría y Trazabilidad.

## URLs

- Configuración probada en QA local: `https://127.0.0.1:8447/configuracion/seguridad.php`
- Verificación probada en QA local: `https://127.0.0.1:8448/login/verificar_2fa.php`
- [Configuración en la revisión privada de Cloud Run](https://qa-2fa-review---viora-audit-qa-6ikx2ezlba-uc.a.run.app/configuracion/seguridad.php). Requiere identidad IAM y sesión VIORA de QA.
- Ruta prevista en producción tras la aprobación: `https://viora-1055595302579.us-central1.run.app/configuracion/seguridad.php`

Las direcciones locales corresponden a los servidores temporales que levanta `python deployment/test-2fa.py`. Las pruebas usan un receptor de correo de QA con autenticación y STARTTLS, y crean cuentas sintéticas. La dirección prevista de producción requiere el despliegue autorizado para servir 2FA.

# VIORA · Preparación del despliegue de 2FA

7 de diciembre de 2026 · República Dominicana

La [validación final](VIORA-validacion-final.md) documenta la revisión posterior `viora-2fa-final`, las correcciones adicionales y la condición fiscal para publicar. Este documento conserva el historial de la preparación de Gmail y la migración.

## Estado

| Componente | Resultado |
| --- | --- |
| Imagen | Imagen ya validada, reutilizada por su digest `sha256:4645f5d267c57bc9ff8249c1f030ffd4a73ca37a1ff3a46464e9ba76da74dc7c`. Incluye PHPMailer. |
| Cloud Run | Revisión `viora-2fa-gmail-candidate`, sin tráfico ni etiqueta pública. Conserva la configuración de Cloud SQL, sesiones compartidas y volúmenes del servicio. Tiene `smtp.gmail.com:587` y las referencias SMTP y HMAC. |
| Producción | `viora-00036-hem` recibe el 100 %. En la prueba pública salud, login y registro respondieron 200, mientras catálogo y auditoría redirigieron al login. Seguridad de la cuenta respondió 404. |
| HMAC | `viora-2fa-key:1`, generada con 32 bytes aleatorios y codificada en Base64. La cuenta de servicio `viora-production@viora-514300.iam.gserviceaccount.com` tiene acceso al secreto. QA conserva su clave independiente. |
| Cloud SQL | Migración aplicada a las 22:09:41 del 7 de diciembre, hora de República Dominicana. Se crearon exclusivamente `usuario_2fa`, `usuario_2fa_desafio` y `usuario_2fa_ip`. Las tres tablas comenzaron vacías y 2FA sigue desactivada para las cuentas existentes. |
| Respaldo | `1796692608544` de la instancia `viora-staging-db`, confirmado `SUCCESSFUL`. Terminó a las 21:18:09 del 7 de diciembre, hora de República Dominicana. |
| Correo | La API confirmó `viora-smtp-user:1` y `viora-smtp-password:1` habilitados. La cuenta de servicio tiene acceso. La verificación de recepción en QA se registra por separado. |
| Pruebas | 55 comprobaciones en laboratorio, 29 comprobaciones iniciales en Cloud Run QA y 36 comprobaciones de regresión tras conectar Gmail. Recepción real, activación e inicio confirmados para ambos roles. Desactivación confirmada en el cliente y pendiente en el administrador con Gmail. |

[Informe de QA y capturas](VIORA-2FA-revision.md) · [Pruebas locales](2fa-evidencias/resultados.json) · [Pruebas de Cloud Run](2fa-evidencias/revision-qa-pruebas.json) · [Evidencia de la preparación de Gmail](2fa-evidencias/gmail-preflight.json)

[Códigos recibidos y consumidos por ambos roles](2fa-evidencias/gmail-recepcion-roles.json) · [Evidencia de la migración de producción](2fa-evidencias/migracion-2fa-produccion.json)

## Habilitar el correo transaccional

1. Inicia sesión en la cuenta de Gmail que enviará los códigos. En **Cuenta de Google → Seguridad → Verificación en dos pasos**, actívala si hace falta. Después abre **Contraseñas de aplicaciones** y genera una para **VIORA SMTP**. Usa la contraseña de aplicación de 16 caracteres. Si la opción no aparece, revisa si la política de la cuenta permite contraseñas de aplicación. [Contraseñas de aplicaciones de Google](https://support.google.com/mail/answer/185833?hl=es)
2. En **Secret Manager** del proyecto `viora-514300`, abre [viora-smtp-user](https://console.cloud.google.com/security/secret-manager/secret/viora-smtp-user/versions?project=viora-514300), elige **Añadir versión** y guarda la dirección completa de esa cuenta Gmail. La misma dirección se vinculará como `VIORA_SMTP_FROM`, por lo que basta registrarla una vez.
3. Abre [viora-smtp-password](https://console.cloud.google.com/security/secret-manager/secret/viora-smtp-password/versions?project=viora-514300), elige **Añadir versión** y guarda la contraseña de aplicación sin los espacios que Google usa para mostrarla. Confirma únicamente que ambas versiones quedaron habilitadas. La clave HMAC de producción se administra por separado. [Secret Manager en Cloud Run](https://docs.cloud.google.com/run/docs/configuring/services/secrets)
4. Los buzones autorizados ya quedaron registrados y verificados en el campo **Correo** de las fichas vinculadas a las dos cuentas sintéticas de la base aislada de QA. Ambas cuentas permanecen inactivas hasta iniciar las pruebas. El remitente se configura en Secret Manager. Los códigos se introducen en el formulario de VIORA y se ocultan en las capturas conservadas.

El relay acordado es `smtp.gmail.com:587`. PHPMailer exige STARTTLS en ese puerto. Al quedar habilitadas las versiones, vincula `VIORA_SMTP_USER` y `VIORA_SMTP_FROM` al secreto del usuario Gmail y `VIORA_SMTP_PASSWORD` al de la contraseña de aplicación. La cuenta de servicio ya tiene acceso a los secretos. Mantén `VIORA_2FA_KEY` vinculada al secreto propio de cada entorno y `DB_SESSION_ENABLED=true`.

En la última comprobación del proyecto `viora-514300`, la API devolvió HTTP 200 y estado `ENABLED` para las versiones 1 de los dos secretos SMTP y para la clave HMAC de producción. [Comprobación de Secret Manager](2fa-evidencias/gmail-versiones-api.json) · [Referencias de la candidata de producción](2fa-evidencias/gmail-candidata-produccion.json)

Las revisiones de QA `viora-audit-qa-qa-2fa-review-gmail` y `viora-audit-qa-qa-2fa-peer-gmail` vinculan el relay de Gmail y conservan una clave HMAC distinta de producción. Ambos roles recibieron y validaron los códigos de activación y de inicio de sesión. El cliente completó también la desactivación y el cierre de sesión. El código de acceso emitido al reabrir la prueba de desactivación del administrador expiró sin confirmarse. La cuenta sintética quedó inactiva. El reenvío sí se verificó en laboratorio y con la integración de Gmail se observó que una nueva solicitud invalidó el desafío de activación anterior. Pasaron 16 comprobaciones HTTP en ambas revisiones y 20 pruebas de regresión con sesiones autenticadas de administrador y cliente. [Prueba asistida](2fa-evidencias/gmail-qa-real.json) · [Comprobaciones HTTP](2fa-evidencias/gmail-regresion-http.json) · [Regresión autenticada](2fa-evidencias/gmail-regresion-roles.json)

## Migración, publicación y reversión

1. Termina las pruebas de correo real en QA privada. Registra la recepción y el resultado de activación, inicio de sesión, reenvío, caducidad, uso único, bloqueo y desactivación para ambos roles. Repite entre revisiones que compartan la base y la clave de QA.
2. La autorización de migración ya se concedió con la condición de que la recepción real en QA sea exitosa. Con esa condición cumplida y un respaldo reciente en estado `SUCCESSFUL`, conecta a `viora_production` mediante Cloud SQL Auth Proxy con la cuenta autorizada. Confirma `SELECT DATABASE()` antes de aplicar [2fa-up.sql](2fa-up.sql). El script crea tres tablas vacías. El código interpreta la ausencia de una preferencia como 2FA desactivada, por lo que las cuentas existentes conservan su acceso. Comprueba que las tres tablas existen, que las preferencias parten vacías y que la revisión activa conserva la comprobación de salud.
3. Crea una revisión de producción con la misma imagen, referencias SMTP y los valores de producción, primero sin tráfico. Valida con cuentas autorizadas. Con autorización expresa para publicar, dirige el tráfico a la revisión validada y comprueba la [URL pública de Seguridad de la cuenta](https://viora-1055595302579.us-central1.run.app/configuracion/seguridad.php), el ingreso sin sesión y los dos menús.
4. Si hay que revertir el tráfico después de publicar 2FA, conserva los datos y elige una revisión validada que aplique la preferencia guardada. `viora-2fa-gmail-candidate` incluye el segundo factor y las mismas referencias de Gmail y HMAC. El servicio debe conservar una revisión con 2FA desde el primer cambio de tráfico público.

```powershell
gcloud.cmd run services update-traffic viora --project=viora-514300 --region=us-central1 --to-revisions=viora-2fa-gmail-candidate=100
```

La revisión `viora-00036-hem` solo autentica con contraseña. Si hay cuentas inscritas y ninguna revisión compatible está disponible, el acceso debe permanecer bloqueado para esas cuentas hasta restaurar una revisión segura. Una reversión del esquema con [2fa-down.sql](2fa-down.sql) elimina preferencias y desafíos. Requiere una autorización aparte y un respaldo, una vez retiradas todas las revisiones que dependen de esas tablas.

## Cobertura de regresión

Las pruebas locales verificaron registro, acceso y salida, reanudación del plan PayPal, catálogo, solicitudes, contratos, facturas, cuentas por cobrar, consulta fiscal en la base local, historial del chatbot, reportes y trazabilidad. Las pruebas en Cloud Run QA confirmaron ambos roles, sesiones compartidas y bloqueo ante SMTP indisponible. Quedan pendientes en la revisión final las transacciones externas de PayPal, la emisión externa e-CF y las respuestas de Gemini. El enlace de recuperación de contraseña sigue apuntando a `#` en la aplicación existente, por lo que no hay un flujo de recuperación que pueda validarse.

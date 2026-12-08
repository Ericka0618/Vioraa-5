# VIORA · Verificación en dos pasos obligatoria

## Acceso y correos

- Cada inicio de sesión autorizado requiere contraseña y un código de seis dígitos enviado por Gmail. El código dura cinco minutos, se consume al usarse y se bloquea al quinto intento fallido.
- La única excepción es el usuario cuyo nombre registrado es exactamente `admin` y cuyo ID coincide con `VIORA_PRIMARY_ADMIN_ID=1` en producción. Cinco fallos desde una IP o diez acumulados bloquean temporalmente el acceso por quince minutos. Auditoría registra el evento y el envío del aviso al buzón operativo configurado como remitente.
- Las cuentas sin una dirección válida deben solicitar la corrección a administración. El operador verifica la identidad a través del procedimiento vigente, revisa que la persona esté asociada a la cuenta correcta en **Configuración → Usuarios** y actualiza su ficha en **Clientes**. El siguiente inicio de sesión exige un código en esa dirección. La corrección queda en trazabilidad.
- Tras confirmar un correo, el sistema conserva ese destino de seguridad aunque cambie o se borre la dirección de la ficha. Para sustituirlo, el titular inicia sesión usando el buzón ya confirmado y luego verifica su contraseña y el código del nuevo correo en **Seguridad de la cuenta**. Si pierde acceso al buzón confirmado, el caso requiere revisión de seguridad. El procedimiento de corrección de ficha por sí solo no cambia el segundo factor.
- El cambio de revisión exige volver a iniciar sesión. El registro y los pasos de suscripción conservan sus estados y las rutas protegidas requieren una sesión autorizada. Los permisos de los roles siguen vigentes.

## Cloud Run y Cloud SQL

`viora-2fa-obligatoria` usa las referencias existentes de Gmail, Secret Manager y Cloud SQL. La migración amplía únicamente las tres tablas de 2FA. El respaldo de producción `1796699649356` se verificó antes de aplicarla. [Evidencia de la migración](2fa-evidencias/politica-migracion-prod.json)

Una corrección de producción debe conservar la política obligatoria y sus tablas. La revisión anterior se conserva para diagnóstico. Asignarle tráfico restauraría la política opcional y podría admitir sesiones anteriores al cambio.

## Evidencias

- [Pruebas de acceso, expiración y aceptación por Gmail en QA](2fa-evidencias/politica-qa.json).
- [Código controlado, bloqueo, auditoría, no desactivación y cierre de sesión en QA](2fa-evidencias/politica-qa-controlada.json).
- [Pruebas por rol y corrección de correo en QA](2fa-evidencias/politica-qa-roles.json).
- [Vista previa de producción con 0 % del tráfico](2fa-evidencias/politica-produccion-preview.json).
- [Publicación al 100 % y respuestas de producción](2fa-evidencias/politica-produccion-publicar.json).
- [Registros posteriores a la publicación](2fa-evidencias/politica-produccion-monitoreo.json).
- [Captura de la redirección pública desde Seguridad](2fa-evidencias/politica-produccion-redireccion.png) y [Seguridad con 2FA obligatoria para un cliente en QA](2fa-evidencias/politica-qa-obligatoria-cliente.png).

## Validación con códigos reales en producción

- Un administrador y un cliente temporales, creados sin inscripción previa, recibieron automáticamente sus códigos de Gmail en el primer inicio de sesión. Cloud SQL registró los códigos como consumidos y Auditoría confirmó los inicios de sesión de ambos roles. La cuenta de administrador también completó un segundo inicio con un código real. [Auditoría y consumo](2fa-evidencias/politica-produccion-gmail-auditoria.json)
- La cuenta principal `admin` con ID 1 inició sesión con contraseña y accedió a Seguridad de la cuenta sin que se generara un desafío. El administrador temporal sí tuvo que completar la verificación. [Prueba de la cuenta principal](2fa-evidencias/politica-produccion-principal.json)
- En la cuenta temporal de administrador, la ruta de Seguridad impidió el acceso previo al código y rechazó con HTTP 400 la solicitud de desactivación con un token CSRF válido. Se comprobaron las pantallas de usuarios, roles, clientes, propiedades, auditoría, reportes, solicitudes, contratos, mantenimiento, facturación y cuentas por cobrar. Para el cliente se comprobó la consulta de propiedades. Auditoría registró actividad del chatbot en ambos roles. [Pruebas posteriores al inicio](2fa-evidencias/politica-produccion-gmail-admin-validado.json) · [Auditoría por rol](2fa-evidencias/politica-produccion-gmail-auditoria.json)
- Ambas cuentas quedaron desactivadas y sus sesiones se revocaron. La suscripción interna de prueba se canceló sin llamar a PayPal ni generar cobros. La revisión `viora-2fa-obligatoria` conserva el 100 % del tráfico. [Limpieza comprobada](2fa-evidencias/politica-produccion-gmail-limpieza.json)

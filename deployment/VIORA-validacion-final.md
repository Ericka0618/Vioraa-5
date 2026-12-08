# VIORA · Publicación y validación final

7 de diciembre de 2026, hora de República Dominicana

## Estado del servicio

| Componente | Estado |
| --- | --- |
| Producción pública | `viora-2fa-final` recibe el **100 %** del tráfico desde las 22:42:58 del 7 de diciembre, hora de República Dominicana. [Evidencia de publicación](2fa-evidencias/publicacion-2fa-final.json) |
| Revisión final | `viora-2fa-final` reutiliza la implementación de 2FA y las referencias de Gmail, Secret Manager, Cloud SQL y sesiones compartidas. Se retiraron las etiquetas públicas de 11 revisiones anteriores a 2FA y se conservaron las revisiones. [Comprobación de etiquetas](2fa-evidencias/etiquetas-2fa-seguras.json) |
| Imagen | `sha256:7f53f558c2ee9356cb63cf477bd2921dbbda316afa0b96cc2fa1e0e8670cbecc`. [Compilación verificada](https://console.cloud.google.com/cloud-build/builds;region=us-central1/014264b0-ba35-4626-83bb-3bd258ff78c5?project=1055595302579) |
| Cloud SQL | Se conservaron las tablas y datos de 2FA ya migrados. Las tres tablas y las sesiones compartidas son InnoDB. Se comprobó que las preferencias y desafíos referencian `usuario`. El respaldo `1796692608544` está confirmado. [Comprobación de Cloud SQL](2fa-evidencias/cloudsql-integridad-final.json) |
| Seguridad de la cuenta | El 404 público quedó resuelto. La [URL pública de Seguridad](https://viora-1055595302579.us-central1.run.app/configuracion/seguridad.php) responde 302 hacia el inicio de sesión a visitantes anónimos y 200 a los dos roles autenticados. [Pruebas públicas con sesión](2fa-evidencias/produccion-2fa-y-gemini.json) |
| Supervisión | Después de cambiar el tráfico, salud, inicio de sesión y registro respondieron HTTP 200; las rutas de cuenta y administración redirigieron a visitantes anónimos. Los archivos internos de PHPMailer respondieron HTTP 403. [Verificación pública](2fa-evidencias/publicacion-2fa-final.json) |
| Condición fiscal | La publicación fue autorizada con e-CF deshabilitado. La revisión activa tiene `ECF_ENABLED=false` y carece de credencial fiscal. La facturación interna sigue disponible. El sandbox autorizado queda pendiente para validar firma y envío. |

La [supervisión posterior al despliegue](2fa-evidencias/supervision-posdespliegue.json) confirmó el 100 % en la revisión final, cero respuestas HTTP 5xx registradas en la ventana observada de 20 minutos y el recorrido HTTP 302 → 200 desde Seguridad de la cuenta al inicio de sesión.

## Correcciones y pruebas de 2FA

- Gmail entregó códigos reales de activación e inicio de sesión a las cuentas de administrador y cliente. Se verificó el acceso entre revisiones de Cloud Run y la desactivación con un código nuevo para ambos roles. [Recepción de ambos roles](2fa-evidencias/gmail-recepcion-roles.json) · [Desactivación del administrador](2fa-evidencias/qa-final-admin-desactivacion.json) · [Flujo del cliente](2fa-evidencias/gmail-qa-real.json)
- En Cloud Run se comprobó para ambos roles el bloqueo tras cinco intentos, el reenvío por Gmail y el rechazo tras dejar transcurrir el vencimiento real. Cloud SQL conservó los desafíos bloqueados y vencidos sin marcar consumo. El rechazo del uso repetido del mismo código se verificó en las pruebas locales; los códigos de Gmail aceptados figuran como consumidos en las pruebas reales. [Controles probados en Cloud Run](2fa-evidencias/qa-final-limites-gmail.json) · [Pruebas locales](2fa-evidencias/resultados.json)
- Corregí los enlaces de **Usuarios** y **Roles** que usaban mayúsculas incorrectas en Linux, así como la URL AJAX de Roles. Eliminé la salida previa al inicio de sesión en esas páginas y añadí validación CSRF a sus operaciones AJAX. Las dos pantallas quedaron accesibles al administrador y restringidas para el cliente. [Regresión final en QA](2fa-evidencias/regresion-modulos-final.json)
- Verifiqué la revisión final exacta mediante una etiqueta temporal sin cambiar el tráfico de la URL pública. Los accesos autenticados usaron cuentas sintéticas dedicadas, luego desactivadas. [Resultados de la vista previa](2fa-evidencias/candidata-produccion-final-validacion.json)
- En la URL pública se comprobaron 12 rutas del administrador y 8 del cliente, incluidas las restricciones de acceso a administración y auditoría para el cliente. Las dos cuentas sintéticas recibieron y usaron un código de Gmail para activar 2FA y otro para iniciar sesión. Cloud SQL confirmó el consumo y la auditoría registró dos inicios autorizados por rol. Las cuentas de prueba quedaron desactivadas. [Consumo de códigos y auditoría en producción](2fa-evidencias/2fa-publico-consumo-final.json)
- Durante el ensayo se detectó una coincidencia con un correo existente. Se retiraron las direcciones coincidentes de las fichas recién creadas para la prueba sin modificar perfiles previos. El reintento aisló el destinatario con una variante de Gmail que entrega en el mismo buzón autorizado. [Variantes de direcciones de Gmail](https://support.google.com/a/users/answer/9282734?hl=en)

## Integraciones y regresión

| Área | Resultado verificado |
| --- | --- |
| PayPal | En la URL pública, VIORA registró un cliente de prueba y mantuvo la cuenta pendiente con HTTP 409 cuando Sandbox devolvió `APPROVAL_PENDING`. Se confirmó que no se registró ningún pago. El webhook y la conciliación programada se verificaron antes de publicar. La evidencia histórica de Sandbox cubre pago, activación, devolución, cancelación y eventos firmados. No se observó un nuevo ciclo mensual durante estas pruebas. [Prueba pública de PayPal](2fa-evidencias/paypal-publico-final.json) · [Configuración de PayPal](2fa-evidencias/paypal-configuracion-final.json) |
| Gemini | Respuesta real HTTP 200 en la URL pública con administrador y cliente. Se recuperó el historial de ambas conversaciones desde VIORA. Las preguntas se limitaron a ejemplos ficticios, sin datos de clientes. [Pruebas públicas con sesión](2fa-evidencias/produccion-2fa-y-gemini.json) |
| Facturación y cuentas por cobrar | 35 pruebas locales de HTTP cubrieron generación, cálculo, filtros, PDF, permisos, CSRF, pagos parciales y completos, y protección frente a sobrepago. La facturación fiscal permaneció deshabilitada durante estas pruebas. [Pruebas de facturación](2fa-evidencias/ecf-fiscal-local-final.json) |
| e-CF | La integración existente usa IMECF. El endpoint público de lectura respondió HTTP 200. En la prueba local se comprobó que el modo deshabilitado no emite comprobantes, que las consultas muestran el estado local y que los reintentos y notas de crédito exigen CSRF. Faltan la credencial y el emisor habilitado para un sandbox confirmado. No se firmaron ni emitieron comprobantes ante IMECF o DGII. [Configuración fiscal existente](ECF_CONFIGURACION.md) |
| Módulos del administrador | El administrador accedió a usuarios, roles, propiedades, solicitudes, contratos, mantenimientos, facturación, cobros y reportes. Auditoría exportó PDF y Excel filtrados y Reportes generó, persistió y descargó un PDF en QA. [32 comprobaciones autenticadas](2fa-evidencias/regresion-modulos-final.json) |
| Módulos del cliente | Se verificó acceso al catálogo, solicitudes, propiedades, facturas y reparaciones. Auditoría y administración de usuarios rechazaron el acceso del cliente. [32 comprobaciones autenticadas](2fa-evidencias/regresion-modulos-final.json) |
| Notificaciones | Se verificó el correo de seguridad real mediante Gmail. Las pruebas de pantallas cubren el panel y reparaciones; no se verificó un canal externo adicional de notificaciones de negocio. |
| Recuperación de contraseña | El enlace existente apunta a `#`. VIORA carece de un flujo de recuperación en esta revisión. Se conserva el alcance anterior, que excluye reconstruir esa función. |

## Capturas

- [Producción pública · administrador](2fa-evidencias/publico-administrador-seguridad.png)
- [Producción pública · cliente](2fa-evidencias/publico-cliente-seguridad.png)
- [Cloud Run QA · desactivación de 2FA del administrador](2fa-evidencias/qa-final-admin-desactivada-gmail.png)
- [Cloud Run QA · desactivación de 2FA del cliente](2fa-evidencias/gmail-qa-cliente-desactivada.png)

## Reversión y requisito externo

Si es necesario revertir después de publicar, `viora-2fa-gmail-candidate` conserva la aplicación de 2FA y sus referencias a Gmail y HMAC. Desde que 2FA reciba tráfico público, la reversión debe usar una revisión que aplique el segundo factor. Se preservan las tablas de 2FA al mover tráfico. [Guía de reversión](VIORA-2FA-produccion.md)

El paso externo pendiente requiere la URL de un sandbox reconocido por IMECF o DGII, la credencial en Secret Manager, el emisor/RNC de pruebas habilitado y la configuración de firma (certificado de pruebas o firma administrada por el proveedor). La documentación de DGII requiere un emisor habilitado para el ambiente de pruebas. [Ambientes de prueba de DGII](https://dgii.gov.do/cicloContribuyente/facturacion/comprobantesFiscalesElectronicosE-CF/Preguntas%20frecuentes/T%C3%A9cnicas/Preguntas%20T%C3%A9cnicas%20e-CF.pdf)

La última consulta no encontró referencias fiscales en el catálogo accesible de Secret Manager ni credenciales fiscales inyectadas en la revisión candidata. La consulta de renovación de PayPal, realizada en modo de solo lectura contra el Sandbox, confirmó que la suscripción histórica de prueba está cancelada y no mostró un ciclo recurrente nuevo. [Evidencia de la consulta de PayPal](2fa-evidencias/paypal-lectura-renovaciones.json)

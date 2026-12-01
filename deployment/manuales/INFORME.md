# Cobertura y verificación de Manuales y ayuda

## Matriz de cobertura

| Área | Cliente | Administración | Evidencia y alcance |
| --- | --- | --- | --- |
| Acceso y salida | Inicio, errores, registro y cierre | Inicio y Panel general | Acceso real de ambos roles, credenciales inválidas y registro con redirección |
| PayPal | Plan, activación, pendientes y reanudación | Consulta de cuenta y reporte de suscripciones | Registro local confirmado. El catálogo se verificó con una cuenta de prueba ya activa. El ciclo de aprobación del comprador en Sandbox queda por verificar |
| Catálogo y propiedad | Filtros, ficha, alquiler, compra, visita y propiedad aprobada | Apartamentos, precios, imágenes, disponibilidad y publicación | Capturas de catálogo, ficha, formulario de visita, envío de alquiler y publicación administrativa |
| Solicitudes | Estado y seguimiento | Detalle, aprobación, rechazo y desactivación | Envío y paso a Contratos después de una aprobación con datos locales |
| Contratos | Propiedad asignada y acceso al PDF mediante enlace facilitado por administración | Alta desde aprobación, PDF, fechas y vigencia | Formulario y confirmación real al guardar un PDF ficticio. El cliente puede abrir un PDF propio con enlace facilitado por administración |
| Reparaciones y mantenimiento | Registro, resultado y seguimiento | Atención de casos y programación de áreas comunes | Solicitud ficticia registrada. Se capturaron el formulario, resultado y vistas administrativas. El formulario cliente recibe descripción escrita |
| Facturas y cobros | Filtros, detalle, saldos y documentos propios | Facturación mensual, pagos, clientes, vencimientos, saldos y cobros | Factura interna y abono registrados en QA, con capturas del formulario, PDF, saldo e historial |
| e-CF y notas de crédito | Información fiscal del documento cuando exista | Revisión de tipos, estados, reenvío y notas condicionadas a la configuración | La factura de QA mostró PENDIENTE_CONFIGURACION. Las notas y el reenvío dependen de habilitación, tipo autorizado y estado fiscal del documento |
| Registros | — | Condominios, edificios, apartamentos, personas, clientes, usuarios y roles | Listados y formularios reales. Se verificaron alta, guardado, validación, edición, desactivación y reactivación en Condominios |
| Conceptos de facturación | Consulta de líneas propias | Selección y revisión de conceptos en Facturación Mensual | El menú revisado carece de un mantenimiento independiente de conceptos |
| Reportes | — | 30 reportes BI, indicadores, filtros, historial y exportación | Se generaron 30 resultados desde la interfaz con la fuente de demostración y se incluyen ejemplos de cada uno |
| IA | Uso del asistente, preguntas y lectura de respuestas | Consultas administrativas, reportes y PDF | Se recibieron respuestas reales de Gemini en ambos roles sobre datos QA. Una respuesta omitió Mis Facturas y una consulta de ingresos devolvió un reporte distinto. Las instrucciones muestran cómo contrastar resultados |
| Trazabilidad | — | Historial, filtros, responsables, cambios, seguimiento y exportación | Capturas administrativas de historial, filtros y detalle |
| Configuración y perfil | Ayuda y cierre de sesión | Ayuda, roles, usuarios y auditoría | El menú cliente revisado carece de edición de perfil y cambio de contraseña. El formulario público muestra «¿Olvidaste tu contraseña?», cuyo enlace apunta a # y carece de flujo de recuperación |

## Pruebas

La verificación usó Chromium en Windows, PHP 8.3 y una copia local desechable de una base de QA. Se utilizaron dos cuentas ficticias de rol administrador y cliente. La revisión incluyó consulta desde el menú, filtro sin tildes, destino del índice, respuestas protegidas, visor integrado, pantalla completa, comparación byte a byte de descarga frente al PDF servido, impresión A4 y vista móvil.

Las 53 comprobaciones de Chromium pasaron. Se verificaron los recursos protegidos durante las pruebas locales. Cloud Build validó la sintaxis PHP y la configuración de Apache de la imagen. Los casos individuales están en [resultados-pruebas.json](resultados-pruebas.json). La ventana de impresión se verificó como acción del navegador y se generó una salida A4 headless. Las impresoras físicas y los visores de PDF de Safari o dispositivos iOS no formaron parte de la prueba.

Se comprobó que las 27 páginas del Manual de usuario y las 91 del Manual de administrador son A4 vertical, llevan pie con número y tienen contenido. La salida de revisión está en [resultados-pdf.json](resultados-pdf.json). Se renderizaron las páginas como hojas de contacto para revisar cortes, páginas en blanco, contraste y contenido de las figuras. Los enlaces del índice se resolvieron hacia los procedimientos de ambos manuales. Las evidencias de las sesiones y los visores están en [evidencias](evidencias/).

En Cloud Run respondieron HTTP 200 salud, inicio de sesión y registro. Reportes y auditoría redirigieron al inicio de sesión con HTTP 302 como visitante. Antes del despliegue la ruta de los manuales devolvía HTTP 404. Las comprobaciones posteriores se registran en el apartado de publicación.

## Archivos creados o modificados

| Ruta | Cambio |
| --- | --- |
| `Viora/mantenimientos/menu_lateral.php` | Enlace a Manuales y ayuda en ambos roles |
| `Viora/configuracion/manuales.php` | Tarjetas, lector, visor, impresión y servicio protegido de recursos |
| `Viora/configuracion/manuales.js` | Búsqueda, pantalla completa e impresión |
| `Viora/estilos/manuales.css` | Diseño de escritorio, móvil e impresión |
| `Viora/conf/manuales/{usuario,administrador}/` | Paquetes protegidos de contenido, PDF y capturas |
| `.dockerignore` y `.gcloudignore` | Exclusión de editables, herramientas y evidencias del contexto de despliegue |
| `deployment/manuales/` | Fuente, plantilla, ficha, catálogo, dependencias, capturador, generador, automatización de pruebas, imágenes y documentación |

## Límites de la entrega

- La cobertura visual incluye pantallas principales, formularios, resultados, validaciones y respuestas de Gemini. Algunas variantes de edición, baja y validación de campos aún carecen de una secuencia visual individual.
- Las capturas fiscales representan el entorno de prueba con emisión deshabilitada. La habilitación y los tipos autorizados de Cloud Run requieren una validación administrativa separada.
- La comprobación local de PayPal cubrió el registro y la pantalla del plan. Quedan pendientes una sesión de comprador en Sandbox y una captura de la confirmación del pago de prueba.
- El logo tipográfico y la imagen de portada proceden de la marca que VIORA utiliza en su pantalla de acceso.

## Entrega 1.1

| Manual | Páginas | Procedimientos | Capturas únicas |
| --- | ---: | ---: | ---: |
| [Usuario](entrega/Manual_de_Usuario_VIORA.pdf) | 27 | 16 | 18 |
| [Administrador](entrega/Manual_de_Administrador_VIORA.pdf) | 91 | 62 | 82 |

Se conservó la base de los manuales y se ajustó la plantilla A4 para reunir más instrucciones y capturas en la misma página. Se revisaron los 118 folios de la edición final, sus índices y la numeración. Las copias libres se guardaron en `deployment/manuales/entrega` y se excluyeron del despliegue. Las copias que sirven los controladores viajan dentro de `Viora/conf/manuales`.

La segunda revisión del código verificó que el PDF de contrato tiene una ruta con control de titular, pero carece de enlace en el menú del cliente. Perfil y contraseña solo tienen operaciones administrativas en usuarios y clientes. El enlace público de recuperación carece de flujo. El concepto de pago aparece como entidad de datos y auditoría, sin un mantenimiento independiente accesible desde el menú de la aplicación. Estas comprobaciones no introdujeron cambios de negocio.

## Publicación y límites de verificación

La integración fiscal se verificó únicamente para el estado pendiente de configuración en QA. Se conservaron las integraciones de producción y no se ejecutaron migraciones. Las cuentas de QA conservadas ya no inician sesión con los dos roles en producción. Se continuó con las pruebas disponibles según la indicación recibida. Las pruebas autenticadas de ambos roles se realizaron en QA local.

El flujo de comprador Sandbox sigue pendiente por falta de cuenta de comprador autorizada. La cuenta VIORA pendiente llegó a la página de selección del plan, y la revisión no ejecutó ningún cobro.

Cloud Build terminó con éxito en la compilación `471cbe86-b4ea-46ea-add6-bdf15404e74c`. La revisión `viora-00036-hem` sirve el 100 % del tráfico y su configuración de ejecución coincide con la de `viora-00033-xot`, que queda disponible para revertir. La aplicación pública devuelve HTTP 200 en salud e inicio de sesión. La ruta de Manuales y ayuda responde HTTP 302 hacia el inicio de sesión a visitantes sin sesión. Las rutas de archivos protegidos bajo `conf` respondieron HTTP 403. La copia independiente del PDF administrativo quedó fuera de la imagen y respondió HTTP 404 en su ruta de repositorio.

- [Módulo en producción](https://viora-1055595302579.us-central1.run.app/configuracion/manuales.php)
- [19 comprobaciones de la candidata](resultados-candidata.json) y [19 comprobaciones en producción](resultados-produccion.json)
- [Evidencia de QA con administrador](evidencias/admin-tarjetas.png) y [evidencia de QA con cliente](evidencias/cliente-tarjetas.png)
- [Datos de la compilación y revisión](despliegue.json)

## Estado final de la solicitud

| Requisito | Estado |
| --- | --- |
| Conservar manuales, código y pruebas | Base conservada y ampliada |
| Completar cada secuencia visual | Ampliada para los flujos descritos en la matriz. Algunas variantes secundarias quedan pendientes |
| Presentación, índices y numeración | Revisados en las 118 páginas finales |
| PayPal Sandbox | Verificados registro de QA y llegada al plan. Aprobación y activación por pago pendientes |
| Gemini | Verificadas cinco respuestas reales desde ambos roles. Se identificaron errores de orientación y de selección de reporte |
| e-CF | Validado el estado pendiente con factura interna en QA. Emisión externa, notas fiscales y reenvío sin ejecutar |
| Funciones señaladas como ausentes | Verificadas en las rutas y controles del proyecto |
| Compilación y despliegue | Verificados con tráfico público en la nueva revisión |
| Pruebas autenticadas en producción | Pendientes por falta de cuentas autorizadas vigentes. Se validaron ambos roles localmente |
| PDF independientes, fuentes e informe | Entregados dentro del proyecto |

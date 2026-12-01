# Manuales y ayuda de VIORA

## Entrega y mantenimiento

- [Manual de usuario, fuente](usuario.txt) y [Manual de administrador, fuente](administrador.txt)
- [Ficha de versión](fichas.json), [catálogo de reportes](reportes-catalogo.json) y [plantilla PDF](plantilla.html)
- [Capturas anotadas de cliente](capturas/usuario/) y [capturas anotadas de administración](capturas/administrador/)
- [Informe y matriz de cobertura](INFORME.md), [resultado de pruebas](resultados-pruebas.json) y [evidencia visual](evidencias/)

La fuente de cada procedimiento empieza por `#identificador|Título`. Las primeras tres líneas contienen objetivo, ruta y requisitos. Las líneas intermedias describen los pasos en orden. Las dos últimas líneas de texto corresponden al resultado y a los errores. Una línea `@nombre|Descripción` añade la imagen `capturas/<manual>/<nombre>.png`.

### Regenerar los PDF y los archivos de aplicación

Desde la raíz del repositorio usa Python 3.10 o posterior y un Chromium local. En la opción `--browser` especifica la ruta al ejecutable cuando difiera del valor predeterminado de Chrome en Windows.

```powershell
python -m pip install -r deployment/manuales/requirements.txt
python deployment/manuales/generar.py
```

Edita los procedimientos y las imágenes, actualiza la versión y la fecha en `fichas.json` y vuelve a ejecutar el generador. El comando produce los dos PDF independientes en [entrega](entrega/). El directorio padre deniega el acceso por Apache y queda excluido del contexto de Cloud Build. La opción `--salida` permite generar copias fuera del proyecto. En `Viora/conf/manuales` escribe los mismos PDF, el contenido web y las imágenes en archivos PHP con guardia de acceso. El generador obtiene la cantidad de páginas directamente del PDF y la incluye en las tarjetas.

Si cambia el catálogo BI, actualiza `reportes-catalogo.json` desde la raíz con PHP y vuelve a tomar las capturas del catálogo.

```powershell
php -r "require 'Viora/mantenimientos/reportes_catalogo.php'; echo json_encode(array_values(bi_catalogo()), JSON_PRETTY_PRINT);" |
  Set-Content -Encoding utf8 deployment/manuales/reportes-catalogo.json
```

### Capturar pantallas y volver a ejecutar las pruebas

Usa una base local desechable con el esquema desplegado, datos ficticios, reportes BI de demostración y un cliente activo con contrato, factura y suscripción de prueba. El script de capturas de detalle utiliza un inmueble ficticio disponible `DEMO-210`. Usa una copia de QA porque los recorridos guardan registros ficticios, incluidas altas y solicitudes. Ejecuta la aplicación en `http://127.0.0.1:18120` con PHP 8.3, las extensiones de la aplicación y las integraciones de cobro y fiscales deshabilitadas. Proporciona las cuatro variables de sesión de pruebas `VIORA_QA_ADMIN_USER`, `VIORA_QA_ADMIN_PASSWORD`, `VIORA_QA_CLIENTE_USER` y `VIORA_QA_CLIENTE_PASSWORD` en el proceso que ejecute los comandos.

```powershell
python deployment/manuales/capturar.py --reportes
python deployment/manuales/capturar.py --detalles
python deployment/manuales/capturar-operaciones.py
python deployment/manuales/generar.py
python deployment/manuales/verificar.py
```

Revisa las capturas nuevas antes de publicarlas. La herramienta señala controles visibles y cubre los campos de contraseña y cédula. Usa exclusivamente registros ficticios, también en resultados, auditoría y reportes.

### Servir en Cloud Run

El Dockerfile ya copia `Viora/` dentro de la imagen. Los recursos compilados viajan con cada revisión, y Apache deniega el acceso directo al directorio `conf`. En el entorno de PHP local los mismos archivos también devuelven 404 si se solicitan fuera del controlador autorizado. El controlador consulta el rol activo de la cuenta antes de devolver un manual, PDF o captura.

Incluye `Viora/conf/manuales/` en el cambio que se construya. Los editables, capturas originales y evidencias quedan fuera del contexto de despliegue. Tras actualizar una revisión, repite la comprobación de roles, lector, visor, PDF e imágenes con las cuentas autorizadas de esa revisión.

El flujo de publicación por capas está en [publicar.py](publicar.py). Construye con Cloud Build sobre el digest de la revisión que sirve producción, incorpora solo el módulo, despliega una candidata sin tráfico y verifica que el entorno de ejecución de ambas revisiones coincida. Los PDF independientes están bajo `deployment/manuales/entrega`.

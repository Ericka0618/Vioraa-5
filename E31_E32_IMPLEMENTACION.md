# Guía de Implementación E31/E32 - VIORA

**Fecha:** 11 Diciembre 2026  
**Estado:** Implementación Completada - Lista para Configuración

## 📋 Resumen de Cambios

Se ha optimizado la infraestructura de facturación electrónica (E31/E32) para que sea **100% funcional** con validaciones mejoradas, monitoreo y funcionalidad de reintentos.

### ✅ Archivos Creados/Mejorados

1. **ecf_e31_e32_mejorado.php** (NUEVO)
   - Validaciones mejoradas de RNC según DGII
   - Validaciones de razón social
   - Función de determinación de tipo E31/E32
   - Obtener estado actual de ECF
   - Reintentos de envío
   - Estadísticas de E31 vs E32
   - Sistema de alertas

2. **ecf_api.php** (NUEVO)
   - API REST para gestión ECF
   - Endpoints: estado, reintentar, estadísticas, alertas
   - Protección con autenticación admin
   - Respuestas JSON estructuradas

3. **ecf_monitoreo.php** (NUEVO)
   - Panel de administración para monitoreo
   - Visualización de estadísticas E31/E32
   - Sistema de alertas
   - Tabla de facturas con filtros
   - Botones de reintento
   - Visualización de errores

4. **guardar_factura.php** (MEJORADO)
   - Integración con validaciones mejoradas
   - Mejores mensajes de error
   - Validación de RNC y razón social antes de guardar

5. **facturacion.php** (MEJORADO)
   - Formulario mejorado con ayuda visual
   - Distinción clara entre E31 y E32
   - Información sobre requisitos

6. **facturacion.js** (MEJORADO)
   - Validación en tiempo real de RNC
   - Validación en tiempo real de razón social
   - Mensajes de feedback visual
   - Indicadores de tipo de factura

## 🎯 Funcionalidades Implementadas

### 1. Validaciones Mejoradas de E31/E32

**E31 (Crédito Fiscal):**
- RNC obligatorio: 9 dígitos (persona) u 11 dígitos (empresa)
- Razón social: Obligatoria, 3-150 caracteres
- Validación de caracteres especiales
- Rechazo de RNC inválidos

**E32 (Factura de Consumo):**
- Sin RNC requerido
- Para totales >= RD$250,000: RNC obligatorio
- Validación de regla de negocio

### 2. Interfaz de Usuario

**Validación en Tiempo Real:**
- Mientras escribe RNC, ve si es válido
- Validación de razón social
- Indicadores ✓/✗ visuales
- Colores: Verde (válido), Rojo (error)

**Ayuda Contextual:**
- Explicación clara de E31 vs E32
- Requisitos específicos
- Formato esperado

### 3. API de Gestión ECF

```bash
# Obtener estado de una factura
GET /ecf_api.php?accion=estado_factura&id=123

# Reintentar envío
GET /ecf_api.php?accion=reintentar_factura&id=123

# Obtener estadísticas
GET /ecf_api.php?accion=estadisticas&desde=2026-12-01&hasta=2026-12-31&tipo=E31

# Obtener alertas
GET /ecf_api.php?accion=alertas
```

### 4. Panel de Monitoreo

Acceso: `/Viora/mantenimientos/ecf_monitoreo.php`

Características:
- Dashboard con estadísticas (E31 total, E31 aceptadas, E31 con error, etc.)
- Sistema de alertas automáticas
- Tabla filtrable de facturas
- Botones para reintentar envíos
- Visualización de eNCF
- Contador de intentos

### 5. Reintentos Automáticos

- Máximo 5 intentos por factura
- Se reintenta automáticamente en casos de error temporal
- Bloqueo de duplicados con lock MySQL
- Registro detallado de cada intento

## ⚙️ Configuración Requerida

Para activar E31/E32 en producción, necesitas:

### 1. Variables de Entorno

En `.env` o Secret Manager (GCP):

```bash
# Habilitar ECF
ECF_ENABLED=true

# API IMECF
ECF_BASE_URL=https://ecf-platform.imendozasoftware.com/api  # Ajusta según IMECF
IMECF_API_KEY=tu_api_key_aqui

# Ambiente
ECF_AMBIENTE=produccion  # o 'prueba'

# Datos del Emisor (que emite las facturas)
ECF_EMISOR_RNC=101234567
ECF_EMISOR_RAZON_SOCIAL=TU EMPRESA S.A.
ECF_EMISOR_NOMBRE_COMERCIAL=Tu Empresa
ECF_EMISOR_DIRECCION=Calle Principal 123
ECF_EMISOR_TELEFONO=809-123-4567
ECF_EMISOR_CORREO=info@tuempresa.com

# Tipos autorizados por IMECF
ECF_TIPOS_AUTORIZADOS=31,32,34  # E31, E32, E34

# Validación de contrato y emisor
ECF_CONTRATO_VALIDADO=true
ECF_EMISOR_CONFIRMADO=true
```

### 2. Validar Credenciales IMECF

1. Obtener API Key de IMECF
2. Validar que el RNC del emisor esté registrado
3. Probar conexión en Sandbox primero
4. Pasar a producción

### 3. Crear .env desde .env.example

```bash
cp .env.example .env
# Editar .env con valores reales
```

## 🧪 Testing

### 1. Test Local

```php
// Validar RNC
$resultado = ecf_validar_rnc_dgii('101234567');
var_dump($resultado);  // ['valido' => true, 'rnc' => '101234567']

// Validar Razón Social
$resultado = ecf_validar_razon_social('MI EMPRESA S.A.');
var_dump($resultado);  // ['valido' => true, 'razonSocial' => 'MI EMPRESA S.A.']

// Determinar tipo
$resultado = ecf_tipo_e31_e32('101234567', 'MI EMPRESA S.A.', 100000);
var_dump($resultado);  // ['tipo' => 'E31', 'rnc' => '101234567', 'razonSocial' => 'MI EMPRESA S.A.']
```

### 2. Test en Interfaz

1. Ir a `/Viora/mantenimientos/facturacion.php`
2. Crear factura con RNC → Deberá ser E31
3. Crear factura sin RNC → Deberá ser E32
4. Ver validaciones en tiempo real
5. Generar factura y validar en base de datos

### 3. Test API

```bash
# Obtener estado
curl "http://localhost/Viora/mantenimientos/ecf_api.php?accion=estado_factura&id=1"

# Reintentar
curl "http://localhost/Viora/mantenimientos/ecf_api.php?accion=reintentar_factura&id=1"

# Estadísticas
curl "http://localhost/Viora/mantenimientos/ecf_api.php?accion=estadisticas"
```

### 4. Test Panel Monitoreo

1. Ir a `/Viora/mantenimientos/ecf_monitoreo.php`
2. Ver dashboard de estadísticas
3. Usar filtros
4. Validar alertas
5. Intentar reintentar una factura

## 🔄 Flujo de Facturación E31/E32

```
1. Admin crea factura
   ↓
2. Sistema detecta tipo:
   - ¿Tiene RNC? → E31
   - ¿No tiene RNC pero total < RD$250k? → E32
   - ¿No tiene RNC pero total >= RD$250k? → Error
   ↓
3. Validaciones mejoradas
   - RNC: 9 u 11 dígitos, no todos ceros
   - Razón social: 3-150 caracteres, sin especiales
   ↓
4. Envío a IMECF (si ECF_ENABLED=true)
   - Payload construido correctamente
   - Lock MySQL previene duplicados
   - Reintentos automáticos (hasta 5)
   ↓
5. Resultado guardado en factura_ecf
   - Estado: Aceptado, Rechazado, Error, etc.
   - eNCF: Número de registro de DGII
   - Código de seguridad
   - URL de DGII (si aplica)
   ↓
6. Monitoreo
   - Dashboard muestra estado
   - Alertas para errores
   - Opción de reintentar manualmente
```

## 📊 Estadísticas Disponibles

```php
$stats = ecf_obtener_estadisticas($conexion);
// Resultado:
[
    'e31' => [
        'total' => 150,
        'aceptado' => 148,
        'error' => 2,
        'pendiente' => 0
    ],
    'e32' => [
        'total' => 300,
        'aceptado' => 295,
        'error' => 5,
        'pendiente' => 0
    ]
]
```

## 🚨 Alertas Automáticas

El sistema genera alertas para:

1. **Facturas con Error** - Estado contiene "Error" o "Rechaz"
2. **Pendiente por +24h** - Enviadas hace más de 24 horas sin confirmación
3. **Reintentos Agotados** - 5 intentos completados sin éxito

## 📱 Integración Mobile

La interfaz es responsive:
- ✓ Desktop (1024px+)
- ✓ Tablet (768px-1023px)
- ✓ Mobile (<768px)

## 🔒 Seguridad

- ✓ Protección CSRF en formularios
- ✓ Validación de roles (solo admin)
- ✓ Sanitización de entrada
- ✓ HTTPS requerido para ECF
- ✓ API Key en Secret Manager (no en código)

## 📞 Próximos Pasos

1. **Obtener credenciales IMECF**
   - Contactar a IMECF/DGII
   - Validar RNC del emisor
   - Obtener API Key

2. **Configurar variables de entorno**
   - Crear `.env` desde `.env.example`
   - Setear ECF_ENABLED=true
   - Cargar credenciales en Secret Manager (GCP)

3. **Testing en Sandbox**
   - Cambiar ECF_BASE_URL a Sandbox
   - Cambiar ECF_AMBIENTE=prueba
   - Crear facturas de prueba
   - Validar en panel de monitoreo

4. **Migración a Producción**
   - Cambiar ECF_BASE_URL a Producción
   - Cambiar ECF_AMBIENTE=produccion
   - Revalidar credenciales
   - Deploy en Cloud Run

5. **Monitoreo Continuo**
   - Revisar panel diariamente
   - Responder alertas
   - Mantener trazabilidad

## 📚 Referencias

- Archivo de auditoría: `E31_E32_AUDIT.md`
- Especificaciones ECF: Revisar documentación IMECF
- Base de datos: Tablas `factura_ecf` y `factura_ecf_nota`

---

**Estado:** ✅ Implementación Completada
**Próximo:** Esperar Documentación IMECF para validaciones específicas

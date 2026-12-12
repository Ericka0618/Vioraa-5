# Auditoría E31/E32 - Estado Actual VIORA

**Fecha:** 11 Diciembre 2026  
**Estado:** Infraestructura implementada, pero ECF_ENABLED=false

## ✅ LO QUE YA EXISTE

### 1. Base de Datos
- ✅ Tabla `factura` con columnas: `rnc_comprador`, `razon_social_comprador`
- ✅ Tabla `factura_ecf` con estado, encf, código de seguridad, URL DGII
- ✅ Tabla `factura_ecf_nota` para notas de crédito (E34)
- ✅ SQL de migración: `migracion_e31_e34.sql`

### 2. Lógica de Negocio
- ✅ Detección automática: E31 (con RNC) vs E32 (sin RNC)
- ✅ Función `ecf_tipo_factura()`: Determina tipo según RNC comprador
- ✅ Validación de RNC: `ecf_rnc_normalizar()` (9 u 11 dígitos)
- ✅ Obligatoriedad: Si hay RNC, es obligatoria razón social

### 3. Funciones ECF Implementadas
- ✅ `ecf_enviar_factura()`: Envoltura con lock MySQL (evita duplicados)
- ✅ `ecf_enviar_factura_interno()`: Construye payload y envía
- ✅ `ecf_construir_payload()`: Genera JSON/XML para IMECF
- ✅ `ecf_emitir_nota_credito()`: Soporte E34 (anulación/corrección)
- ✅ `ecf_calcular_totales()`: ITBIS línea por línea (cumple DGII)
- ✅ `ecf_bloque_emisor()`, `ecf_bloque_comprador()`, etc.

### 4. Interfaz de Usuario
- ✅ Formulario de facturación en `facturacion.php`
  - Campo: RNC o cédula del comprador (opcional)
  - Campo: Razón social del comprador (obligatoria si RNC)
  - Ayuda: "Si se indica RNC → E31; si no → E32"
- ✅ JavaScript en `facturacion.js`: Valida y envía datos
- ✅ Token CSRF: Protección contra ataques

### 5. Guardado de Factura
- ✅ `guardar_factura.php`:
  - Recibe `rnc_comprador` y `razon_social_comprador`
  - Valida período, contrato, conceptos
  - Calcula totales e ITBIS
  - Llama a `ecf_enviar_factura()`
  - Retorna resultado ECF (estado, encf, error)

### 6. Validaciones ECF
- ✅ Archivo `ecf_validacion.php` (cargado en `guardar_factura.php`)
- ✅ CSRF protection con token de sesión
- ✅ Reintentos automáticos con estado ENVIANDO
- ✅ Error handling con estados claros

## ⚠️ LO QUE FALTA O ESTÁ DESHABILITADO

### 1. CONFIGURACIÓN PRINCIPAL
- ❌ `ECF_ENABLED=false` en `.env.example`
- ❌ No hay valores configurados para:
  - `ECF_BASE_URL`: URL de plataforma IMECF
  - `IMECF_API_KEY`: Token de API de IMECF
  - `ECF_AMBIENTE`: Producción vs Prueba
  - Datos del emisor (RNC, razón social, etc.)

### 2. DOCUMENTACIÓN DE ESPECIFICACIONES
- ❌ No hay mapeo explícito a requerimientos DGII
- ❌ No se conocen detalles específicos de:
  - Campos requeridos/opcionales en E31 vs E32
  - Validaciones de RNC (¿qué rango de valores?)
  - Códigos de estado específicos de DGII
  - Límites de intentos/reintentos

### 3. TESTING & VALIDACIÓN
- ❌ No hay tests unitarios para E31/E32
- ❌ No hay fixture de facturas de prueba
- ❌ No se ha probado en Sandbox/Producción IMECF
- ❌ No se valida respuesta de DGII completa

### 4. MONITOREO & AUDITORÍA
- ❌ No hay alertas si E31/E32 fallan
- ❌ No hay dashboard de estado ECF
- ❌ No hay estadísticas (% éxito, % E31 vs E32)
- ❌ No hay logs centralizados de reintentos

### 5. CONSULTA DE FACTURAS
- ✅ Existe `ecf_consultar.php`, pero:
  - ❌ No integrado en interfaz principal
  - ❌ No muestra estado DGII en lista de facturas
  - ❌ No permite reintentar manualmente

## 📋 REQUERIMIENTOS PARA "100% FUNCIONAL"

Basado en patrón típico DGII E31/E32:

```
E31 (Crédito Fiscal):
- Comprador: Persona Jurídica
- RNC: 9 dígitos (identificador único)
- Razón Social: Obligatoria (empresa)
- Uso: Deducción fiscal del comprador
- Requisito: Siempre incluir RNC + Razón Social

E32 (Factura de Consumo):
- Comprador: Persona Natural o sin registrar
- RNC: Optional o no requerido
- Uso: Consumidor final
- Requisito: Ningún campo fiscal obligatorio
```

## 🎯 PLAN DE OPTIMIZACIÓN

1. **Habilitar ECF** (30 min)
   - Cargar documentación IMECF
   - Configurar `ECF_ENABLED=true`
   - Validar credenciales IMECF

2. **Validar Especificaciones** (1 hora)
   - Verificar mapeo de campos E31/E32
   - Revisar códigos de estado DGII
   - Validar límites y formatos

3. **Mejorar Validaciones** (1 hora)
   - Validar RNC format según DGII
   - Validar razón social (máx caracteres, caracteres especiales)
   - Agregar validaciones de negocio

4. **Implementar Consultas** (1 hora)
   - Integrar ECF status en lista de facturas
   - Crear botón "Reintentar" para fallos
   - Mostrar ENCF cuando esté disponible

5. **Testing & Monitoreo** (2 horas)
   - Crear script de test E31/E32
   - Validar en Sandbox IMECF
   - Setup alertas de errores

## 📞 PRÓXIMO PASO

Esperar documentación IMECF (acceso a URL) para:
- Verificar especificaciones técnicas exactas
- Validar mapeos de campos
- Confirmar códigos de estado
- Implementar optimizaciones específicas


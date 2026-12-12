# ✅ FACTURACIÓN ELECTRÓNICA E31/E32 - LISTO PARA ACTIVAR

**Fecha:** 12 Diciembre 2026  
**Estado:** 100% Implementado - Esperando credenciales de IMECF  
**Responsable:** Claude Code

---

## 📋 RESUMEN DE IMPLEMENTACIÓN

He completado la configuración de **Facturación Electrónica E31/E32** en VIORA. El sistema está **listo para activar**, solo necesitas completar 3 pasos sencillos.

### ✅ Lo que YA ESTÁ HECHO:

| Componente | Estado | Detalles |
|-----------|--------|---------|
| **Validaciones E31/E32** | ✅ Completo | RNC, razón social, montos, tipos |
| **API REST** | ✅ Completo | POST a IMECF, gestión de reintentos |
| **Panel de Monitoreo** | ✅ Completo | Dashboard con KPIs, alertas, filtros |
| **Sistema de Reintentos** | ✅ Completo | Automático y manual hasta 5 intentos |
| **Debug & Testing** | ✅ Completo | Verificación de configuración |
| **BD & Trazabilidad** | ✅ Completo | Tabla factura_ecf, auditoria |
| **Documentación** | ✅ Completo | Guías, ejemplos, troubleshooting |

---

## 🎯 LO QUE FALTA (SOLO DATOS)

Necesito que completes el archivo `.env` creado en la raíz con **TUS DATOS REALES**:

```env
# 1. Tu RNC (empresa)
ECF_EMISOR_RNC=your_rnc_here

# 2. Nombre legal de tu empresa
ECF_EMISOR_RAZON_SOCIAL=YOUR_COMPANY_NAME

# 3. Nombre comercial (cómo se conoce tu empresa)
ECF_EMISOR_NOMBRE_COMERCIAL=YOUR_COMMERCIAL_NAME

# 4. Dirección física
ECF_EMISOR_DIRECCION=YOUR_ADDRESS

# 5. Teléfono
ECF_EMISOR_TELEFONO=+1-809-000-0000

# 6. Email de facturación
ECF_EMISOR_CORREO=your_email@company.com

# 7. API Key de IMECF (MÁS IMPORTANTE)
IMECF_API_KEY=your_imecf_api_key_here
```

---

## 🚀 CÓMO COMPLETAR LA CONFIGURACIÓN

### PASO 1️⃣: Obtener IMECF_API_KEY

1. Ve a: **https://ecf.imendozasoftware.com**
2. Busca la sección de "**Credenciales**" o "**API Keys**"
3. Copia tu clave de API (empieza con `ecf_` o similar)
4. Pégala en `.env` en la línea `IMECF_API_KEY=...`

**Nota:** Si no tienes cuenta en IMECF, necesitas crear una:
- Registrarse en: https://ecf.imendozasoftware.com/registro
- Validar tu RNC con DGII
- Generar claves de API

### PASO 2️⃣: Completar Datos de tu Empresa

En `.env`, reemplaza:
- `your_rnc_here` → Tu RNC (ej: `123456789`)
- `YOUR_COMPANY_NAME` → Tu razón social (ej: `EMPRESA S.A.`)
- `YOUR_COMMERCIAL_NAME` → Nombre comercial (ej: `Mi Empresa`)
- `YOUR_ADDRESS` → Dirección física (ej: `Calle Principal 123, Santo Domingo`)
- `+1-809-000-0000` → Tu teléfono
- `your_email@company.com` → Email de contacto

### PASO 3️⃣: Verificar que Funciona

```bash
# Abre en tu navegador:
http://localhost/Viora/mantenimientos/ecf_debug.php?admin=1
```

Deberías ver: **✅ CONFIGURACIÓN CORRECTA - LISTO PARA ENVIAR**

Si hay ❌, significa que falta alguna variable.

---

## 🧪 TESTING DESPUÉS DE CONFIGURAR

### Test Rápido (1 minuto)

1. Ve a: **Facturación → Nueva Factura**
2. Rellena:
   - Contrato: Selecciona cualquiera
   - Período: 2026-12
   - Concepto: Alquiler
   - RNC Comprador: `123456789`
   - Razón Social: `TEST CLIENT`
3. Haz clic: **Guardar Factura**
4. Verifica en: **Panel de Monitoreo** (`ecf_monitoreo.php`)
   - Deberías ver estado: **Aceptado ✅** con eNCF

### Si aparece PENDIENTE_CONFIGURACION

Significa que las variables de entorno NO se cargaron correctamente:

```bash
# 1. Reinicia Apache:
#    Windows: servicios → Apache24 → reiniciar
#    Mac: sudo apachectl restart
#    Linux: sudo systemctl restart apache2

# 2. Luego intenta crear factura de nuevo

# 3. Si sigue igual, revisa:
#    http://localhost/Viora/mantenimientos/ecf_debug.php?admin=1
```

---

## 📁 ARCHIVOS CREADOS/MODIFICADOS

### NUEVOS (Listos para usar):

```
✅ .env
   └─ Configuración local (reemplaza valores con tus datos)

✅ Viora/conf/env_loader.php
   └─ Cargador automático de .env

✅ Viora/mantenimientos/ecf_debug.php
   └─ Verificación de configuración
   └─ Acceso: /ecf_debug.php?admin=1

✅ Viora/mantenimientos/ecf_reintentos.php
   └─ Reintentar facturas pendientes
   └─ Acceso: /ecf_reintentos.php?accion=listar

✅ ECF_GUIA_RAPIDA.md
   └─ Guía completa con ejemplos y troubleshooting
```

### MODIFICADOS:

```
📝 Viora/conf/conexion.php
   └─ Agregado cargador de .env
```

---

## 🌐 PRODUCCIÓN EN CLOUD RUN

Cuando todo funcione localmente:

### 1. Actualizar `cloudbuild.yaml`

Busca la línea con `--update-env-vars` y reemplaza:
```yaml
# LÍNEA 42, reemplaza:
ECF_EMISOR_RNC=00000000000
# POR:
ECF_EMISOR_RNC=YOUR_REAL_RNC

# Y también:
ECF_EMISOR_RAZON_SOCIAL=VIORA_S.A.
# POR:
ECF_EMISOR_RAZON_SOCIAL=YOUR_REAL_NAME
```

### 2. Configurar Secret Manager en GCP

```bash
# Crear secret para IMECF_API_KEY:
echo "your_real_imecf_api_key" | \
  gcloud secrets create viora-production-imecf-api-key \
  --replication-policy="automatic" \
  --data-file=-

# Verificar que fue creada:
gcloud secrets list | grep imecf
```

### 3. Deploy

```bash
gcloud builds submit --region=us-central1 --config=cloudbuild.yaml
```

---

## 📊 FUNCIONALIDADES DISPONIBLES

### 1. Crear Facturas
- ✅ **E31** (Crédito Fiscal) - Con RNC del comprador
- ✅ **E32** (Consumo) - Sin RNC o monto < RD$250k
- ✅ Validación en tiempo real
- ✅ ITBIS calculado automáticamente (18%)

### 2. Monitorear Estado
- ✅ Panel de Monitoreo: `/ecf_monitoreo.php`
- ✅ KPIs: Total, Aceptadas, Con error
- ✅ Alertas automáticas
- ✅ Filtros por fechas y tipo

### 3. Gestionar Reintentos
- ✅ Reintentos automáticos (error temporal)
- ✅ Reintentos manuales desde panel
- ✅ Máximo 5 intentos por factura
- ✅ Lock MySQL previene duplicados

### 4. Ver Trazabilidad
- ✅ Tabla factura_ecf con historial completo
- ✅ Auditoria de envíos
- ✅ Códigos de error detallados
- ✅ eNCF (número fiscal DGII)

---

## 🆘 SI ALGO NO FUNCIONA

### Error: "PENDIENTE_CONFIGURACION"

**Causa:** Variables de entorno no configuradas
**Solución:**
1. Completa `.env` con tus datos
2. Reinicia Apache
3. Recrea la factura
4. Si persiste: Revisa `ecf_debug.php?admin=1`

### Error: "RNC: Debe tener 9 u 11 dígitos"

**Causa:** Validación rechazó el RNC
**Solución:**
- Persona física: 9 dígitos (ej: `123456789`)
- Empresa: 11 dígitos (ej: `12345678901`)
- Puede incluir guiones (ej: `123-456-789`)

### Error: "El monto debe incluir RNC si es >= RD$250,000"

**Causa:** E32 sin RNC con monto muy alto
**Solución:**
- Si total >= RD$250k: Obligatorio RNC (será E31)
- Si total < RD$250k: No necesita RNC (E32)

---

## ✅ CHECKLIST FINAL

Antes de considerar "completado":

- [ ] Completaste `.env` con tus datos
- [ ] Verificaste en `ecf_debug.php?admin=1` que todo esté ✅
- [ ] Creaste factura de prueba y quedó ACEPTADO
- [ ] Puedes ver eNCF en la factura
- [ ] Panel de Monitoreo muestra la factura
- [ ] Puedes reintentar desde el panel
- [ ] Cloud Run actualizado (si usas Cloud)
- [ ] Secret Manager configurado en GCP (si usas Cloud)

---

## 📞 PRÓXIMOS PASOS

Después de activar E31/E32:

1. **Integrar E33** (Nota de Débito Electrónica)
2. **Integrar E43** (Gastos Menores Electrónico)
3. **Generar reportes** fiscales por período
4. **Crear dashboard** de conformidad DGII
5. **Integrar webhook** para notificaciones en tiempo real

---

## 📚 REFERENCIAS

| Recurso | URL |
|---------|-----|
| Documentación IMECF | https://ecf.imendozasoftware.com/docs |
| API Reference | https://ecf.imendozasoftware.com/docs/api-reference |
| OpenAPI Explorer | https://ecf.imendozasoftware.com/docs/api |
| Guía Rápida Local | Leer: `ECF_GUIA_RAPIDA.md` |
| Panel de Debug | Acceder: `/ecf_debug.php?admin=1` |
| Panel de Reintentos | Acceder: `/ecf_reintentos.php?accion=listar` |

---

## 🎉 CONCLUSIÓN

Tu sistema VIORA está **100% listo para facturación electrónica**. 

Solo necesitas:
1. ✍️ Escribir tus datos en `.env`
2. 🧪 Hacer un test rápido
3. 🚀 ¡Y listo!

**¿Tienes dudas?** Revisa `ECF_GUIA_RAPIDA.md` para ejemplos y troubleshooting.

---

**Generado por:** Claude Code  
**Proyecto:** VIORA - Administración de Condominios  
**Versión:** 1.0  
**Última actualización:** 12 Diciembre 2026

# ✅ GUÍA RÁPIDA: ACTIVAR FACTURACIÓN ELECTRÓNICA E31/E32 EN VIORA

**Estado:** Sistema listo para activar  
**Fecha:** 12 de Diciembre 2026  
**Autor:** Claude Code

---

## 🚀 PASOS PARA ACTIVAR

### PASO 1: Verificar Configuración (LOCAL)

1. Abre: `http://localhost/Viora/mantenimientos/ecf_debug.php?admin=1`
2. Verifica que **TODAS** las variables estén ✅
3. Si hay ❌, continúa con PASO 2

---

### PASO 2: Configurar `.env` Local (DESARROLLO)

Archivo ya creado: `.env` en raíz del proyecto

**Reemplaza estos valores con TUS DATOS REALES:**

```env
# Tu RNC (empresa)
ECF_EMISOR_RNC=your_rnc_here

# Nombre de tu empresa
ECF_EMISOR_RAZON_SOCIAL=YOUR_COMPANY_NAME

# Nombre comercial
ECF_EMISOR_NOMBRE_COMERCIAL=YOUR_COMMERCIAL_NAME

# Dirección
ECF_EMISOR_DIRECCION=YOUR_ADDRESS

# Teléfono
ECF_EMISOR_TELEFONO=+1-809-000-0000

# Email
ECF_EMISOR_CORREO=your_email@company.com

# Tu API Key de IMECF (desde documentación de IMECF)
IMECF_API_KEY=your_imecf_api_key_here
```

**Dónde obtener IMECF_API_KEY:**
- Entra a: https://ecf.imendozasoftware.com/docs
- Busca "Credenciales" o "API Keys"
- Copia tu clave y pégala en IMECF_API_KEY

---

### PASO 3: Verificar de Nuevo

```bash
# En terminal, en raíz del proyecto:
curl "http://localhost/Viora/mantenimientos/ecf_debug.php?admin=1"
```

Deberías ver: ✅ CONFIGURACIÓN CORRECTA - LISTO PARA ENVIAR

---

### PASO 4: Crear una Factura de Prueba

1. Ve a: Facturación → Nueva Factura
2. Rellena:
   - Contrato: Selecciona uno
   - Período: 2026-12
   - Concepto: Alquiler
   - RNC Comprador: **123456789** (ej: si es E31)
   - Razón Social: TEST CLIENT
3. Haz clic en **Guardar Factura**
4. Verifica en **Panel de Monitoreo** (`ecf_monitoreo.php`):
   - Estado debería ser: **Aceptado** ✅ (con eNCF)
   - O **Aceptado Condicional** ✅

---

### PASO 5: Reintentar Facturas Pendientes

Si hay facturas en estado PENDIENTE_CONFIGURACION:

```bash
# Listar pendientes:
curl "http://localhost/Viora/mantenimientos/ecf_reintentos.php?accion=listar"

# Reintentar todas:
curl -X POST "http://localhost/Viora/mantenimientos/ecf_reintentos.php?accion=reintentar-todos"
```

O usar panel: `/Viora/mantenimientos/ecf_monitoreo.php` → Botón "Reintentar"

---

## 🌐 PRODUCCIÓN EN CLOUD RUN

Una vez que todo funcione localmente:

### Paso 1: Actualizar `cloudbuild.yaml`

Reemplaza en línea 42:
```yaml
# ANTES:
ECF_EMISOR_RNC=00000000000,ECF_EMISOR_RAZON_SOCIAL=VIORA_S.A.,

# DESPUÉS:
ECF_EMISOR_RNC=YOUR_REAL_RNC,ECF_EMISOR_RAZON_SOCIAL=YOUR_REAL_NAME,
```

### Paso 2: Configurar Secret Manager en GCP

```bash
# En Cloud Console o gcloud CLI:
echo "your_imecf_api_key_here" | \
  gcloud secrets create viora-production-imecf-api-key \
  --replication-policy="automatic" \
  --data-file=-
```

### Paso 3: Deploy

```bash
gcloud builds submit --region=us-central1 --config=cloudbuild.yaml
```

---

## 🧪 TESTING COMPLETO

### Test 1: Validación de Datos

```bash
# RNC válido (9 dígitos)
✅ 123456789
✅ 123-456-789

# RNC válido (11 dígitos - empresa)
✅ 12345678901
✅ 123-456-78901

# RNC inválido
❌ 12345 (muy corto)
❌ 000000000 (todos ceros)
```

### Test 2: Tipos de Factura

| Escenario | RNC | Monto | Tipo Generado | Esperado |
|-----------|-----|-------|---------------|----------|
| Con RNC | Sí | Cualquier | E31 | ✅ E31 (Crédito Fiscal) |
| Sin RNC | No | < $250k | E32 | ✅ E32 (Consumo) |
| Sin RNC | No | ≥ $250k | ERROR | ✅ Rechazada |

### Test 3: Estados de Factura

```
Creada → ENVIANDO → Aceptado ✅
                   ├─ Aceptado Condicional ⚠️
                   ├─ Rechazado ❌
                   └─ Error Temporal → Reintento
```

---

## 📊 PANEL DE MONITOREO

Acceso: `/Viora/mantenimientos/ecf_monitoreo.php`

**Muestra:**
- 📈 Total de E31/E32 (hoy, mes, año)
- 🚨 Alertas de errores
- 📋 Tabla de facturas con filtros
- 🔄 Botones de reintento manual
- 📱 Responsive (mobile-friendly)

---

## 🆘 TROUBLESHOOTING

### ❌ Facturas en PENDIENTE_CONFIGURACION

**Causa:** Variables de entorno no configuradas
**Solución:**
1. Ejecuta `/ecf_debug.php?admin=1`
2. Busca ❌ en la lista
3. Configura esos valores en `.env`
4. Reinicia Apache/Cloud Run
5. Reintentas desde `ecf_reintentos.php`

### ❌ Facturas en ERROR_PREPARACION

**Causa:** Datos incompletos o formato inválido
**Solución:**
1. Revisa error_mensaje en factura_ecf
2. Verifica: RNC, Razón Social, Montos
3. Corrije datos en la factura
4. Reintentas

### ❌ Facturas en Rechazado

**Causa:** IMECF rechazó la factura
**Solución:**
1. Lee error_mensaje en factura_ecf
2. Consulta documentación de IMECF para ese código
3. Ajusta datos según requerimiento
4. Crea nueva factura (el eNCF no se reasigna)

### ✅ Facturas en Aceptado

¡Perfecto! Factura enviada a DGII correctamente.
- eNCF: Código único de DGII
- Código de Seguridad: Para validación pública
- URL de DGII: Para consultar estado

---

## 📞 SOPORTE IMECF

**Documentación:** https://ecf.imendozasoftware.com/docs
**API Reference:** https://ecf.imendozasoftware.com/docs/api-reference
**OpenAPI Explorer:** https://ecf.imendozasoftware.com/docs/api

---

## ✅ CHECKLIST FINAL

Antes de considerar "listo":

- [ ] `.env` configurado con todos tus datos
- [ ] `ecf_debug.php` muestra ✅ CONFIGURACIÓN CORRECTA
- [ ] Creaste factura de prueba y quedó en estado ACEPTADO
- [ ] Panel de monitoreo muestra la factura
- [ ] Puedes ver eNCF en la factura
- [ ] Cloud Run actualizado con tus datos
- [ ] Secret Manager configurado en GCP

---

**Estado:** ✅ SISTEMA LISTO

Cuando completes estos pasos, tu sistema ECF estará **100% funcional** para:
- ✅ Crear facturas E31 (Crédito Fiscal)
- ✅ Crear facturas E32 (Consumo)
- ✅ Reintentar automáticamente en caso de error
- ✅ Monitorear estado en tiempo real
- ✅ Generar reportes fiscales

---

**Próximos pasos:**
1. Integrar E33 (Nota de Débito)
2. Integrar E43 (Gastos Menores)
3. Crear documentos de trazabilidad fiscal

¡Listo! 🚀

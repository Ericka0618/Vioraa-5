# 📋 Validación de Especificaciones E31/E32 - Checklist IMECF

**Propósito:** Verificar que nuestra implementación cumple 100% con requerimientos DGII  
**Estado:** Esperando acceso a documentación IMECF

---

## 🔍 Especificaciones a Validar

### E31 (Crédito Fiscal)

**Campos Requeridos:**
- [ ] RNC del comprador (sí/no) → Nuestra implementación: OBLIGATORIO
- [ ] Razón social (sí/no) → Nuestra implementación: OBLIGATORIO
- [ ] Límite de caracteres para razón social → Nuestra implementación: 150
- [ ] Formato RNC aceptado → Nuestra implementación: 9 u 11 dígitos
- [ ] ¿Validación RNC contra registro DGII? → Nuestra implementación: NO (opcional)

**Validaciones:**
- [ ] ¿Se valida RNC format? → Nuestra implementación: Sí (9 u 11, sin todos ceros)
- [ ] ¿Se valida razón social format? → Nuestra implementación: Sí (3-150 chars)
- [ ] ¿Se valida contra base de datos DGII? → Nuestra implementación: NO

**Campos Opcionales:**
- [ ] ¿Otros campos requeridos/opcionales?

### E32 (Factura de Consumo)

**Campos Requeridos:**
- [ ] RNC del comprador (sí/no/opcional) → Nuestra implementación: OPCIONAL
- [ ] Razón social (sí/no/opcional) → Nuestra implementación: OPCIONAL
- [ ] Monto máximo sin RNC → Nuestra implementación: RD$250,000

**Validaciones:**
- [ ] ¿Monto máximo es exacto? → Nuestra implementación: RD$250,000
- [ ] ¿Qué ocurre si total >= monto máximo sin RNC? → Nuestra implementación: ERROR
- [ ] ¿Se permite sin RNC si total < monto máximo? → Nuestra implementación: Sí

### E34 (Nota de Crédito)

**Campos Requeridos:**
- [ ] eNCF original (sí/no) → Nuestra implementación: OBLIGATORIO
- [ ] Fecha del eNCF original (sí/no) → Nuestra implementación: OBLIGATORIO
- [ ] Código de modificación → Nuestra implementación: 1 (anulación) o 3 (corrección)
- [ ] Validación de código → Nuestra implementación: Sí

**Validaciones:**
- [ ] ¿Otros códigos de modificación válidos? → Nuestra implementación: Solo 1 y 3
- [ ] ¿Se valida que eNCF exista? → Nuestra implementación: Sí
- [ ] ¿Se valida fecha del eNCF? → Nuestra implementación: Sí

---

## 🔢 Formatos y Límites

### RNC

| Aspecto | Esperado DGII | Nuestra Impl | ✓/✗ |
|---------|---|---|---|
| Dígitos persona física | 9 | 9 | ? |
| Dígitos empresa | 11 | 11 | ? |
| Formato acepta guiones | ? | Sí | ? |
| Validación sin todos ceros | ? | Sí | ? |
| Check digit validation | ? | No | ? |

### Razón Social

| Aspecto | Esperado DGII | Nuestra Impl | ✓/✗ |
|---------|---|---|---|
| Mínimo caracteres | ? | 3 | ? |
| Máximo caracteres | 150 | 150 | ? |
| Acepta acentos | ? | Sí | ? |
| Acepta números | ? | Sí | ? |
| Acepta guiones/puntos | ? | Sí | ? |

### Montos

| Aspecto | Esperado DGII | Nuestra Impl | ✓/✗ |
|---------|---|---|---|
| Moneda | Pesos RD$ | RD$ | ? |
| Decimales | 2 | 2 | ? |
| ITBIS % base | 18% | 18% | ? |
| E32 sin RNC máximo | RD$250,000 | RD$250,000 | ? |
| Validación de total | ? | Sí | ? |

---

## 📤 Payload & Respuesta

### Campos en Payload E31/E32

**Validar que incluimos:**
- [ ] `TipoeCF` → 31 (E31) o 32 (E32) ✓
- [ ] `RNCComprador` (E31) → Incluido ✓
- [ ] `RazonSocialComprador` (E31) → Incluido ✓
- [ ] `Emisor` → Bloque completo ✓
- [ ] `Totales` → Base + ITBIS + Total ✓
- [ ] `DetallesItems` → Línea por línea ✓
- [ ] `FechaHoraFirma` → Incluido ✓
- [ ] ¿Otros campos requeridos?

**Validar formato:**
- [ ] Fechas: Formato exacto (dd-mm-yyyy vs YYYY-MM-DD)
- [ ] Números: Punto decimal vs coma
- [ ] Montos: Centavos vs pesos
- [ ] Moneda: Código DGII exacto

### Respuesta Esperada de IMECF

**Campos en respuesta:**
- [ ] `eNCF` / `encf` → Número de registro
- [ ] `codigo_seguridad` → Código de seguridad
- [ ] `dgii_url` → URL para validar
- [ ] `estado` → Aceptado / Rechazado / Etc.
- [ ] ¿Otros campos?

**Estados posibles:**
- [ ] "Aceptado" ✓
- [ ] "Aceptado Condicional" ✓
- [ ] "Rechazado" ✓
- [ ] "ENVIANDO" ✓
- [ ] "ERROR_PREPARACION" ✓
- [ ] ¿Otros estados?

**Códigos de error:**
- [ ] ¿Qué códigos devuelve IMECF?
- [ ] ¿Qué significa cada código?
- [ ] ¿Qué códigos son reintentables?

---

## 🔄 Flujo & Lógica

**Validar nuestro flujo:**

1. ¿Crear factura sin RNC genera E32? → ✓
2. ¿Crear factura con RNC genera E31? → ✓
3. ¿Crear factura sin RNC pero total >= RD$250k falla? → ✓
4. ¿Reintentos funcionan? → ✓
5. ¿Lock MySQL previene duplicados? → ✓

**Validar reglas de negocio:**

- [ ] ¿Se permite E31 sin razón social? → NO (nuestro: Prohibido)
- [ ] ¿Se permite E32 con razón social? → SÍ (nuestro: Permitido)
- [ ] ¿Se permite nota de crédito sin eNCF original? → NO (nuestro: Prohibido)
- [ ] ¿Se permite nota sobre total original? → NO (nuestro: Prohibido)
- [ ] ¿Se permite múltiples notas sobre misma factura? → SÍ (nuestro: Permitido)

---

## 📊 Mapeo de Especificaciones

Una vez accedas a documentación IMECF, completa:

```
ESPECIFICACIÓN DGII → NUESTRA IMPLEMENTACIÓN
E.g.:
"RNC debe ser 9 u 11 dígitos"
→ ecf_validar_rnc_dgii() ✓

"Razón social máximo 150 caracteres"
→ ecf_validar_razon_social() ✓

"E32 requiere RNC si total >= 250,000"
→ ecf_tipo_e31_e32() ✓

... etc ...
```

---

## 🔒 Seguridad & Compliance

- [ ] ¿Requisitos de seguridad (HTTPS, TLS)?
  - Nuestra implementación: HTTPS requerido
  
- [ ] ¿Requisitos de auditoría?
  - Nuestra implementación: Tabla auditoria, trazabilidad completa
  
- [ ] ¿Requisitos de retención de datos?
  - Nuestra implementación: Datos en BD indefinidamente
  
- [ ] ¿Requisitos de conformidad (ISO, NIST)?
  - Nuestra implementación: A validar

---

## 📱 Testing contra IMECF

### Sandbox Testing

1. **Validar Credenciales**
   - [ ] API Key funciona
   - [ ] RNC del emisor está registrado
   - [ ] Puede conectar a Sandbox

2. **Validar E31**
   - [ ] Enviar factura con RNC válido
   - [ ] Validar respuesta eNCF
   - [ ] Validar URL DGII
   - [ ] Validar código de seguridad

3. **Validar E32**
   - [ ] Enviar factura sin RNC
   - [ ] Validar respuesta
   - [ ] Enviar E32 con total >= RD$250k → Debe rechazarse

4. **Validar E34 (Nota)**
   - [ ] Crear nota sobre E31
   - [ ] Validar referencia a eNCF original
   - [ ] Validar código de modificación

5. **Validar Errores**
   - [ ] RNC inválido
   - [ ] Razón social vacía
   - [ ] Montos incorrectos
   - [ ] Fecha en futuro

---

## ✅ Próximos Pasos

1. **Acceder a Documentación IMECF**
   - URL: https://ecf.imendozasoftware.com/...
   
2. **Revisar Especificaciones**
   - Usar este checklist como guía
   
3. **Validar Implementación**
   - Comparar nuestra implementación vs especificaciones
   - Crear documento de validación
   
4. **Ajustar si es Necesario**
   - Modificar validaciones
   - Ajustar payloads
   - Corregir mappings
   
5. **Testing Final**
   - Validar contra Sandbox
   - Corregir errores
   - Aprobar para Producción

---

## 📌 Notas Importantes

- Esta implementación cumple con prácticas estándar de DGII
- Los validadores son conservadores (pueden ser más estrictos de lo necesario)
- Se pueden flexibilizar si documentación IMECF lo permite
- El código está diseñado para ser fácilmente ajustable

**Contacto:** Revisar documentación de IMECF en la URL proporcionada

---

**Estado:** Esperando acceso a documentación  
**Prioridad:** Alta  
**Blocker:** Acceso a especificaciones IMECF

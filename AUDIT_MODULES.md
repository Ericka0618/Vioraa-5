# AUDITORÍA SISTEMÁTICA DE VIORA
# Validación de 56 módulos - Diciembre 7, 2026

## CATEGORÍA: AUTENTICACIÓN (7 módulos)
- ✓ login.php - Pantalla de login con 2FA
- ✓ procesar_login.php - Lógica de autenticación
- ✓ registro.php - Formulario de registro
- ✓ guardar_registro.php - Guardar cliente nuevo
- ✓ suscripcion.php - Suscripción PayPal
- ✓ logout.php - Cierre de sesión
- ✓ verificar_2fa.php - Verificación 2FA

## CATEGORÍA: USUARIOS & CONFIGURACIÓN (7 módulos)
- [ ] usuarios.php - Gestión de usuarios admin
- [ ] roles.php - Gestión de roles
- [ ] auditoria.php - Auditoría y trazabilidad
- [ ] manuales.php - Manuales y ayuda
- [ ] seguridad.php - Configuración 2FA
- [ ] principal.php - Dashboard administrativo
- [ ] menu_lateral.php - Menú compartido

## CATEGORÍA: GESTIÓN DE CLIENTES (3 módulos)
- [ ] clientes.php - CRUD clientes
- [ ] clientes_consulta.php - Búsqueda de clientes
- [ ] obtener_propiedades_cliente.php - API AJAX

## CATEGORÍA: PROPIEDADES (5 módulos)
- [ ] condominio.php - CRUD condominios
- [ ] edificio.php - CRUD edificios
- [ ] apartamento.php - CRUD apartamentos
- [ ] catalogo.php - Catálogo público
- [ ] consulta_visitas.php - Solicitudes de visita

## CATEGORÍA: SOLICITUDES & CONTRATOS (5 módulos)
- [ ] administrar_solicitudes.php - Admin de solicitudes
- [ ] solicitar_alquiler.php - Cliente solicita alquiler
- [ ] solicitar_compra.php - Cliente solicita compra
- [ ] contratos.php - CRUD contratos
- [ ] factura_documento.php - Documentos

## CATEGORÍA: ADMINISTRACIÓN (4 módulos)
- [ ] administrar_propiedad.php - Admin de alquileres
- [ ] mis_propiedades.php - Panel cliente
- [ ] registrar_pago.php - Registrar pagos
- [ ] consulta_cobros.php - Consulta cobros

## CATEGORÍA: MANTENIMIENTO (4 módulos)
- [ ] mantenimiento.php - Crear solicitud
- [ ] mantenimiento_mensual.php - Cuotas mensuales
- [ ] reparaciones.php - Reparaciones
- [ ] reparaciones_servicio.php - Servicio técnico

## CATEGORÍA: FACTURACIÓN (8 módulos)
- [ ] facturacion.php - Generador
- [ ] facturacion_viora.php - Lógica
- [ ] guardar_factura.php - Guardar
- [ ] factura_pdf.php - PDF
- [ ] factura_documento.php - Documento
- [ ] mis_facturas.php - Panel cliente
- [ ] consulta_facturas.php - Búsqueda
- [ ] factura_acceso.php - Control acceso

## CATEGORÍA: REPORTES (5 módulos)
- [ ] reportes.php - Panel de reportes
- [ ] reportes_api.php - API
- [ ] reportes_ia.php - IA/Gemini
- [ ] reportes_catalogo.php - Catálogo
- [ ] reportes_documento.php - Documentos

## CATEGORÍA: INTEGRACIONES (10 módulos)
- [ ] paypal_webhook.php - WebHook
- [ ] paypal_subscription.php - Suscripciones
- [ ] paypal_verificar.php - Verificar
- [ ] chatbot_api.php - Gemini API
- [ ] chatbot_historial.php - Historial
- [ ] chatbot_widget.php - Widget
- [ ] chatbot_herramientas.php - Funciones
- [ ] ecf_service.php - e-CF servicio
- [ ] ecf_validacion.php - Validación
- [ ] consultar_ecf.php - Consulta

## VALIDACIÓN REQUERIDA POR MÓDULO

Para cada módulo verificar:
1. **Funcionalidad**: ¿Funciona el flujo completo?
2. **Seguridad**: ¿Tiene protección CSRF, SQL injection, XSS?
3. **Acceso**: ¿Válida permisos correctamente?
4. **Diseño**: ¿Es profesional y responsive?
5. **Rendimiento**: ¿Consultas optimizadas?
6. **Base de datos**: ¿Datos se guardan correctamente?

## PLAN DE EJECUCIÓN

Fase 1: Validación de módulos críticos (10)
- Login, registro, 2FA (✓ Hecho)
- Dashboard admin
- CRUD clientes
- CRUD propiedades
- Catálogo
- Facturación
- PayPal
- Reportes

Fase 2: Mejoras de diseño (centralizado)
- Crear CSS compartido profesional
- Aplicar a todos los módulos
- Validar responsive

Fase 3: Validación funcional completa (56)
- Todos los módulos
- Todos los flujos
- Ambos roles

Fase 4: Seguridad, optimización, despliegue
- Revisión de seguridad final
- Optimización de queries
- Despliegue en producción

"""Capture transactions against the disposable local manual fixture only."""
from datetime import date
from io import BytesIO
import sys
from uuid import uuid4

from playwright.sync_api import sync_playwright
from pypdf import PdfWriter
from capturar import BASE, capture, login, visit


def image(page, name, area, *targets):
    capture(page, 'administrador', name, area, targets)


def condominium(page):
    visit(page, 'mantenimientos/condominio.php')
    row = page.get_by_role('row').filter(has_text='Condominio de prueba').first
    name = row.locator('td').first.inner_text()
    for active, label in [('0', 'desactivar'), ('1', 'activar')]:
        row.locator('.btn-edit').click()
        field = page.locator('#fldActivo')
        field.select_option(active)
        image(page, 'condominio-' + label, '.modal', '#fldActivo', '#btnSave')
        with page.expect_navigation():
            page.locator('#btnSave').click()
        row.wait_for()
    row.locator('.btn-edit').click()
    page.locator('#fldDescripcion').fill('Descripción actualizada en el recorrido ficticio.')
    image(page, 'condominio-editar', '.modal', '#fldDescripcion', '#btnSave')
    with page.expect_navigation():
        page.locator('#btnSave').click()


def contract(page):
    visit(page, 'mantenimientos/solicitudes.php')
    rejected = page.locator('tr[data-estado=Rechazada]').first
    rejected.locator('.btn-ver').click()
    image(page, 'solicitud-rechazo', '.solicitudes-modal', '#fldEstado', '#btnSave')
    page.keyboard.press('Escape')
    visit(page, 'mantenimientos/contratos.php')
    form = page.locator('#formContrato')
    choice = form.locator('option').filter(has_text='DEMO-210').first
    if not choice.count():
        return
    form.locator('#solicitud_id').select_option(choice.get_attribute('value'))
    number = 'QA-MANUAL-' + uuid4().hex[:8]
    form.locator('[name=numero_contrato]').fill(number)
    form.locator('[name=fecha_inicio]').fill(date.today().isoformat())
    form.locator('[name=monto_mantenimiento]').fill('1500')
    writer = PdfWriter()
    writer.add_blank_page(width=595, height=842)
    signed = BytesIO()
    writer.write(signed)
    form.locator('[name=archivo]').set_input_files({'name': 'Contrato-ficticio-QA.pdf',
        'mimeType': 'application/pdf', 'buffer': signed.getvalue()})
    image(page, 'contrato-completo', '#formContrato', '#solicitud_id', '[name=archivo]', 'button[type=submit]')
    form.get_by_role('button', name='Guardar contrato y PDF').click()
    page.locator('.ct-ok, .ct-error').first.wait_for()
    assert page.locator('.ct-ok').count(), page.locator('.ct-error').inner_text()
    image(page, 'contrato-guardado', 'main', '.ct-ok', 'tr:has-text("' + number + '")')


def billing(page):
    visit(page, 'mantenimientos/facturacion.php')
    page.wait_for_function("document.querySelector('#cliente').options.length > 1")
    page.locator('#cliente').select_option(index=1)
    properties = page.locator('#selectorPropiedades')
    page.wait_for_function("document.querySelector('#selectorPropiedades').options.length > 1 || !document.querySelector('#checkAlquiler').disabled")
    if properties.is_visible():
        properties.select_option(index=1)
    page.locator('#periodo').fill('2027-01')
    page.wait_for_function("document.querySelector('#checkAlquiler').disabled === false")
    page.locator('#checkAlquiler').check()
    image(page, 'factura-preparada', 'main', '#cliente', '#periodo', '#checkAlquiler')
    page.on('dialog', lambda dialog: dialog.accept())
    with page.expect_response(lambda response: '/guardar_factura.php' in response.url) as result:
        page.locator('#btnGuardar').click()
    data = result.value.json()
    assert data.get('success'), 'La factura de QA no se generó'
    assert data['ecf']['estado'] == 'PENDIENTE_CONFIGURACION', 'La emisión fiscal debe estar deshabilitada'
    visit(page, f'mantenimientos/consulta_facturas.php?id={data["id_facturas"]}')
    image(page, 'factura-emitida', 'main', 'h1', 'a[href*="factura_pdf.php"]')
    if page.get_by_text('PENDIENTE_CONFIGURACION', exact=False).count():
        image(page, 'ecf-pendiente', 'main', '.cf-estado:has-text("PENDIENTE_CONFIGURACION")')
    href = page.get_by_role('link', name='Registrar pago').get_attribute('href')
    visit(page, 'mantenimientos/' + href)
    payment = page.locator(f'form.fv-pago[data-factura="{data["id_facturas"]}"]')
    payment.locator('[name=monto]').fill('1.00')
    payment.locator('[name=metodo_pago]').select_option('Transferencia')
    payment.locator('[name=referencia]').fill('QA-MANUALES')
    image(page, 'pago-formulario', f'tr:has(form[data-factura="{data["id_facturas"]}"])',
          '[name=monto]', '[name=metodo_pago]', 'button[type=submit]')
    with page.expect_response(lambda response: '/registrar_pago.php' in response.url) as paid:
        payment.locator('button[type=submit]').click()
    assert paid.value.ok and paid.value.json().get('success')
    visit(page, f'mantenimientos/consulta_facturas.php?id={data["id_facturas"]}')
    image(page, 'pago-registrado', 'main', '.cf-estado', 'tr:has-text("QA-MANUALES")')


def maintenance(page):
    visit(page, 'mantenimientos/reparaciones.php')
    row = page.locator('tr').filter(has_text='Fuga ficticia informada').first
    if row.count():
        options = row.locator('select[name=estado] option')
        label = next((option.get_attribute('value') for option in options.all()
                      if 'proceso' in (option.get_attribute('value') or '').lower()), None)
        if label:
            row.locator('select[name=estado]').select_option(label)
        image(page, 'reparacion-gestion', 'tr:has-text("Fuga ficticia informada")',
              'select[name=estado]', 'button[type=submit]')
        with page.expect_navigation():
            row.get_by_role('button', name='Guardar').click()
        image(page, 'reparacion-gestionada', 'main', 'tr:has-text("Fuga ficticia informada")')


def reporting(page):
    visit(page, 'mantenimientos/reportes.php')
    page.locator('#bi-list details').first.wait_for()
    page.select_option('[name=fuente]', 'demo')
    page.wait_for_function("document.querySelector('#bi-source').textContent.includes('DEMOSTRACIÓN AISLADA')")
    card = page.locator('#bi-list details').first
    card.locator('summary').click()
    image(page, 'reporte-generar', '#bi-catalogo', '#bi-search', 'details[open] button')
    card.get_by_role('button', name='Generar reporte', exact=True).click()
    page.locator('#bi-result').wait_for()
    image(page, 'reporte-exportar', '#bi-result', '#bi-result-actions a:first-child',
          '#bi-result-actions a:last-child')
    with page.expect_download() as download:
        page.locator('#bi-result-actions').get_by_role('link', name='Descargar PDF').click()
    assert download.value.path().read_bytes().startswith(b'%PDF')


if __name__ == '__main__':
    assert BASE == 'http://127.0.0.1:18120'
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(channel='chrome')
        page = browser.new_page(viewport={'width': 1360, 'height': 1000})
        page.set_default_timeout(7500)
        login(page, 'ADMIN')
        errors = []
        for flow in (condominium, contract, billing, maintenance, reporting):
            if len(sys.argv) > 1 and flow.__name__ not in sys.argv[1:]:
                continue
            try:
                flow(page)
                print(flow.__name__, 'OK', flush=True)
            except Exception as exc:
                errors.append(flow.__name__)
                print(flow.__name__, str(exc)[:320], flush=True)
        if errors:
            raise SystemExit(1)

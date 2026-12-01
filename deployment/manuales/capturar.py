"""Capture real VIORA screens using synthetic accounts on a local test server."""
import argparse
import json
import os
from pathlib import Path
from uuid import uuid4

from PIL import Image, ImageDraw, ImageFont
from playwright.sync_api import sync_playwright

HERE = Path(__file__).resolve().parent
BASE = 'http://127.0.0.1:18120'
ADMIN = {
    'panel': 'login/principal.php', 'condominios': 'mantenimientos/condominio.php',
    'edificios': 'mantenimientos/edificio.php', 'apartamentos': 'mantenimientos/apartamento.php',
    'clientes': 'mantenimientos/clientes.php', 'usuarios': 'configuracion/usuarios.php',
    'roles': 'configuracion/roles.php', 'solicitudes': 'mantenimientos/solicitudes.php',
    'visitas': 'mantenimientos/consulta_visitas.php', 'contratos': 'mantenimientos/contratos.php',
    'vencimientos': 'mantenimientos/vencimiento_contratos.php',
    'mensual': 'mantenimientos/mantenimiento_mensual.php', 'reparaciones': 'mantenimientos/reparaciones.php',
    'facturacion': 'mantenimientos/facturacion.php', 'facturas': 'mantenimientos/consulta_facturas.php',
    'saldos': 'mantenimientos/cxc_clientes.php', 'consulta-clientes': 'mantenimientos/clientes_consulta.php',
    'cobros': 'mantenimientos/consulta_cobros.php', 'auditoria': 'configuracion/auditoria.php',
    'reportes': 'mantenimientos/reportes.php', 'catalogo-admin': 'mantenimientos/catalogo.php',
}
CUSTOMER = {
    'catalogo': 'catalogo.php', 'solicitudes': 'administrar_solicitudes.php',
    'propiedad': 'administrar_propiedad.php', 'facturas': 'mis_facturas.php',
    'reparacion': 'solicitar_reparacion.php',
}
FORMS = {'condominios', 'edificios', 'apartamentos', 'clientes', 'usuarios', 'roles'}


def capture(page, role, name, region, targets):
    area = page.locator(region).filter(visible=True).first
    area.scroll_into_view_if_needed()
    box = area.bounding_box()
    output = HERE / 'capturas' / role / f'{name}.png'
    output.parent.mkdir(parents=True, exist_ok=True)
    coordinates = []
    for selector in targets:
        target = area.locator(selector).filter(visible=True).first
        if target.count():
            bounds = target.bounding_box()
            if bounds and bounds['height'] < 260:
                coordinates.append(bounds)
    mask = page.locator('input[type=password], input[name=cedula]').filter(visible=True)
    area.screenshot(path=output, animations='disabled', mask=[mask], mask_color='#d9e9e1')
    with Image.open(output) as original:
        image = original.convert('RGB')
    if region in {'main', '#bi-result'} and image.height > 1000:
        image = image.crop((0, 0, image.width, 1000))
    draw = ImageDraw.Draw(image)
    font = ImageFont.load_default(size=15)
    for number, target in enumerate(coordinates, 1):
        x = max(0, target['x'] - box['x'] - 2)
        y = max(0, target['y'] - box['y'] - 2)
        right = min(image.width - 1, x + target['width'] + 4)
        bottom = min(image.height - 1, y + target['height'] + 4)
        if right <= x or bottom <= y:
            continue
        draw.rectangle((x, y, right, bottom), outline='#b33519', width=3)
        if x > 35 and y > 25:
            draw.line((x - 27, y - 20, x, y), fill='#b33519', width=3)
            draw.polygon([(x, y), (x - 11, y - 2), (x - 4, y - 10)], fill='#b33519')
        badge_x = max(12, x - 7)
        badge_y = max(12, y - 7)
        draw.ellipse((badge_x-11, badge_y-11, badge_x+11, badge_y+11), fill='#a22c14')
        draw.text((badge_x, badge_y), str(number), font=font, anchor='mm', fill='white')
    image.save(output, optimize=True)


def visit(page, path):
    response = page.goto(f'{BASE}/{path}', wait_until='domcontentloaded')
    assert response.ok and page.url.split('?')[0].endswith(path.split('?')[0]), (path, response.status, page.url)


def login(page, role):
    visit(page, 'login/login.php')
    page.locator('#username').fill(os.environ[f'VIORA_QA_{role}_USER'])
    page.locator('#password').fill(os.environ[f'VIORA_QA_{role}_PASSWORD'])
    page.locator('button[type=submit]').first.click()
    page.wait_for_url('**/' + ('principal.php' if role == 'ADMIN' else 'catalogo.php'))


def registration(page):
    visit(page, 'login/registro.php')
    capture(page, 'usuario', 'registro', '.login-container', ['#nombres', '#correo', '#usuario', 'button[type=submit]'])
    suffix = uuid4().hex[:8]
    password = uuid4().hex
    fields = {'nombres': 'Registro', 'apellidos': 'Demostración', 'cedula': f'997-{int(suffix, 16) % 10000000:07d}-0',
              'correo': f'{suffix}@example.invalid', 'telefono': '809-000-0000', 'direccion': 'Ambiente de pruebas',
              'usuario': f'ManualQA{suffix}', 'clave': password, 'confirmar_clave': password}
    for name, value in fields.items():
        page.locator(f'[name={name}]').fill(value)
    page.locator('[name=terminos]').check()
    page.locator('button[type=submit]').first.click()
    page.wait_for_url('**/suscripcion.php')
    capture(page, 'usuario', 'registro-confirmado', '.login-container', ['.welcome-title', '.plan-title', '.plan-price'])


def reports(page):
    visit(page, 'mantenimientos/reportes.php')
    page.locator('#bi-list details').first.wait_for()
    page.select_option('[name=fuente]', 'demo')
    page.wait_for_function("document.querySelector('#bi-source').textContent.includes('DEMOSTRACIÓN AISLADA')")
    titles = []
    for number in range(1, 31):
        if number % 5 == 1 and number > 1:
            page.locator('#bi-pages').get_by_role('button', name=f'Página {(number-1)//5+1}', exact=True).click()
        card = page.locator('#bi-list details').nth((number-1) % 5)
        card.locator('summary').click()
        with page.expect_response(lambda response: 'accion=generar' in response.url, timeout=60000) as generated:
            card.get_by_role('button', name='Generar reporte', exact=True).click()
        assert generated.value.ok, number
        result = generated.value.json()['reporte']
        page.wait_for_function("(name) => document.querySelector('#bi-result-title').textContent === name", arg=result['nombre'])
        capture(page, 'administrador', f'reporte-{number:02}', '#bi-result',
                ['#bi-result-title', '#bi-result-actions', '#bi-result-table thead'])
        titles.append({'id': number, 'titulo': result['nombre']})
    (HERE / 'reportes-capturados.json').write_text(json.dumps(titles, ensure_ascii=False, indent=2), encoding='utf-8')


def customer_details(page):
    visit(page, 'mantenimientos/catalogo.php')
    capture(page, 'usuario', 'catalogo', 'main', ['h1', '#filtroOperacion', '[data-ficha]'])
    card = page.locator('[data-ficha]').first
    if card.count():
        card.click()
        capture(page, 'usuario', 'ficha', '.ficha', ['#fichaPrecio', '#fichaAcciones button'])
        page.locator('#fichaAcciones button').first.click()
        capture(page, 'usuario', 'visita-formulario', '#solicitudFondo .solicitud-caja',
                ['#solFecha', '#solHora', '#solGuardar'])
        page.locator('#cerrarSolicitud').click()
        page.locator('#fichaAcciones').get_by_role('button', name='Rentar', exact=True).click()
        capture(page, 'usuario', 'alquiler-formulario', '#solicitudFondo .solicitud-caja',
                ['#solObservaciones', '#solGuardar'])
        page.locator('#solObservaciones').fill('Solicitud ficticia para el manual VIORA.')
        with page.expect_response(lambda response: response.request.method == 'POST'
                                  and response.url.endswith('/catalogo.php')) as submitted:
            page.locator('#solGuardar').click()
        if submitted.value.ok:
            visit(page, 'mantenimientos/administrar_solicitudes.php')
            capture(page, 'usuario', 'solicitud-enviada', 'main', ['h1', 'tbody tr'])
    visit(page, 'mantenimientos/mis_facturas.php')
    detail = page.locator('a[href^="mis_facturas.php?id="]').first
    if detail.count():
        detail.click()
        capture(page, 'usuario', 'factura-detalle', 'main', ['h1', 'a[href*="factura_pdf.php"]'])
    visit(page, 'mantenimientos/solicitar_reparacion.php')
    property_field = page.locator('#apartamento_id')
    if property_field.count() and property_field.locator('option').count() > 1:
        property_field.select_option(index=1)
        page.locator('#ubicacion').fill('Cocina de la propiedad de prueba')
        page.locator('#descripcion').fill('Fuga ficticia informada para documentar el formulario.')
        capture(page, 'usuario', 'reparacion-formulario', 'main form',
                ['#apartamento_id', '#descripcion', 'button[type=submit]'])
        page.locator('main form button[type=submit]').click()
        page.get_by_text('Fuga ficticia informada para documentar el formulario.', exact=False).first.wait_for()
        capture(page, 'usuario', 'reparacion-enviada', 'main', ['h1', '#titulo-mis-solicitudes'])


def admin_details(page):
    visit(page, 'mantenimientos/solicitudes.php')
    request_row = page.locator('tr[data-estado=Pendiente]').filter(has_text='DEMO-210').first
    if request_row.count():
        request_row.locator('.btn-ver').click()
        page.locator('#fldEstado').select_option('Aprobada')
        capture(page, 'administrador', 'solicitud-aprobar', '.solicitudes-modal', ['#fldEstado', '#btnSave'])
        page.locator('#btnSave').click()
        page.wait_for_url('**/contratos.php?solicitud=*')
        capture(page, 'administrador', 'contrato-formulario', '#formContrato',
                ['#solicitud_id', '#monto', '[name=archivo]', 'button[type=submit]'])
    visit(page, 'mantenimientos/condominio.php')
    page.locator('#btnNuevo').click()
    page.locator('#fldNombre').fill('   ')
    page.locator('#fldDireccion').fill('Dirección ficticia')
    page.locator('#btnSave').click()
    capture(page, 'administrador', 'condominio-validacion', '.modal', ['#msgError'])
    name = f'Condominio de prueba {uuid4().hex[:6]}'
    page.locator('#fldNombre').fill(name)
    page.locator('#btnSave').click()
    row = page.get_by_role('row').filter(has_text=name)
    row.wait_for()
    capture(page, 'administrador', 'condominio-guardado', 'main', [f'tr:has-text("{name}")'])
    visit(page, 'mantenimientos/reportes.php')
    page.get_by_text('Completar gastos, inversiones y datos de propiedades', exact=True).click()
    capture(page, 'administrador', 'bi-registro', '#bi-registro',
            ['[name=tipo_registro]', '[name=condominio]', 'button[type=submit]'])
    visit(page, 'configuracion/auditoria.php')
    capture(page, 'administrador', 'auditoria-filtros', 'form.bi-filters',
            ['[name=desde]', '[name=estado]', 'button'])
    event = page.get_by_role('link', name='Ver detalles', exact=True).first
    event.click()
    capture(page, 'administrador', 'auditoria-detalle', 'main', ['h1', 'dl dt'])

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--browser', default='C:/Program Files/Google/Chrome/Application/chrome.exe')
    parser.add_argument('--reportes', action='store_true')
    parser.add_argument('--detalles', action='store_true')
    parser.add_argument('--cliente', action='store_true')
    args = parser.parse_args()
    errors = []
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=args.browser)
        page = browser.new_page(viewport={'width': 1360, 'height': 1000})
        if args.detalles:
            login(page, 'CLIENTE')
            customer_details(page)
            page = browser.new_page(viewport={'width': 1360, 'height': 1000})
            login(page, 'ADMIN')
            admin_details(page)
            return
        visit(page, 'login/login.php')
        capture(page, 'usuario', 'acceso', '.login-container', ['#username', '#password', 'button[type=submit]'])
        page.locator('#username').fill('usuario-inexistente-qa')
        page.locator('#password').fill('clave-no-válida-qa')
        page.locator('button[type=submit]').first.click()
        page.wait_for_url('**/login.php?error=invalid_credentials')
        capture(page, 'usuario', 'error-acceso', '.login-container', ['#errorMessage'])
        registration(page)
        login(page, 'CLIENTE')
        for name, path in CUSTOMER.items():
            try:
                visit(page, 'mantenimientos/' + path)
                capture(page, 'usuario', name, 'main', ['h1', 'form input:not([type=hidden]), form select', 'thead'])
                if name == 'catalogo':
                    page.locator('#cb-abrir').click()
                    capture(page, 'usuario', 'asistente', '#cb-ventana', ['#cb-entrada', '#cb-enviar'])
                    page.locator('#cb-cerrar').click()
            except Exception as exc:
                print(f'{name}: {exc}', flush=True)
                errors.append(name)
        if args.cliente:
            browser.close()
            if errors:
                raise SystemExit(1)
            return
        page = browser.new_page(viewport={'width': 1360, 'height': 1000})
        page.set_default_timeout(6000)
        login(page, 'ADMIN')
        for name, path in ADMIN.items():
            try:
                visit(page, path)
                capture(page, 'administrador', name, 'main', ['h1', '#btnNuevo, form select, form input:not([type=hidden])', 'thead'])
                if name in FORMS:
                    page.locator('#btnNuevo').click()
                    capture(page, 'administrador', name + '-formulario', '.modal',
                            ['input:not([type=hidden]):not([type=password]), select', '#btnSave'])
            except Exception as exc:
                print(f'{name}: {exc}', flush=True)
                errors.append(name)
        if args.reportes:
            reports(page)
        browser.close()
    print('\n'.join(errors))
    if errors:
        raise SystemExit(1)


if __name__ == '__main__':
    main()

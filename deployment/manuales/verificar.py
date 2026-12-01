"""Verify the help module with authenticated, isolated QA accounts."""
from argparse import ArgumentParser
from io import BytesIO
import json

from playwright.sync_api import sync_playwright
from pypdf import PdfReader
from capturar import BASE, HERE, login

ENDPOINT = BASE + '/configuracion/manuales.php'
ACTIONS = ('leer', 'visor', 'pdf', 'descargar', 'imprimir', 'imagen')


def url(role, action):
    return f'{ENDPOINT}?manual={role}&vista={action}'


def main():
    parser = ArgumentParser()
    parser.add_argument('--browser', default='C:/Program Files/Google/Chrome/Application/chrome.exe')
    args = parser.parse_args()
    results = []
    evidence = HERE / 'evidencias'
    evidence.mkdir(exist_ok=True)

    def verify(label, condition):
        results.append({'prueba': label, 'resultado': bool(condition)})
        if not condition:
            raise AssertionError(label)

    with sync_playwright() as automation:
        browser = automation.chromium.launch(executable_path=args.browser)
        guest = browser.new_context()
        for action in ACTIONS:
            response = guest.request.get(url('administrador', action), max_redirects=0)
            verify(f'Anónimo sin acceso a {action}', response.status == 302)
        for private_file in ('contenido', 'documento', 'auditoria'):
            response = guest.request.get(f'{BASE}/conf/manuales/administrador/{private_file}.php')
            verify(f'Archivo directo {private_file} devuelve 404 sin contenido',
                   response.status == 404 and not response.body())
        for actor, roles in [('ADMIN', ['usuario', 'administrador']), ('CLIENTE', ['usuario'])]:
            page = browser.new_page(viewport={'width': 1440, 'height': 1000})
            errors = []
            page.on('pageerror', lambda error: errors.append(str(error)))
            login(page, actor)
            configuration = page.locator('summary').filter(has_text='Configuración')
            configuration.click()
            page.get_by_role('link', name='Manuales y ayuda', exact=True).click()
            page.wait_for_url(ENDPOINT)
            page.locator('.ayuda-tarjetas article').first.wait_for()
            verify(f'{actor} abre Configuración → Manuales y ayuda',
                   page.url == ENDPOINT and page.locator('.ayuda-tarjetas article').count() == len(roles))
            page.screenshot(animations='disabled', path=evidence / f'{actor.lower()}-tarjetas.png')
            if actor == 'CLIENTE':
                for action in ACTIONS:
                    verify(f'Cliente bloqueado en {action} administrativo',
                           page.request.get(url('administrador', action)).status == 403)
                verify('Cliente bloqueado en acceso directo de archivo administrativo',
                       page.request.get(f'{BASE}/conf/manuales/administrador/documento.php').status == 404)
            for manual in roles:
                suffix = f'{actor}/{manual}'
                page.goto(url(manual, 'leer'))
                search = page.locator('#ayuda-buscar')
                search.fill('facturacion' if manual == 'administrador' else 'reparacion')
                visible = page.locator('[data-ayuda-capitulo]:visible')
                verify(f'{suffix} filtro sin tildes devuelve subconjunto',
                       0 < visible.count() < page.locator('[data-ayuda-capitulo]').count())
                first_link = page.locator('[data-ayuda-indice]:visible a').first
                link = first_link.get_attribute('href')
                first_link.click()
                verify(f'{suffix} ancla del índice', page.url.endswith(link))
                search.fill('')
                imgs = page.locator('main img').evaluate_all('(imgs) => [...new Set(imgs.map(img => img.src))]')
                verify(f'{suffix} capturas protegidas accesibles',
                       bool(imgs) and all(page.request.get(img).headers.get('content-type') == 'image/png' for img in imgs))
                png_404 = page.request.get(url(manual, 'imagen') + '&id=inexistente')
                verify(f'{suffix} imagen inexistente', png_404.status == 404)
                page.goto(url(manual, 'visor'))
                frame = page.locator('#ayuda-pdf')
                verify(f'{suffix} iframe PDF apunta al documento protegido',
                       frame.is_visible() and frame.get_attribute('src').endswith('vista=pdf'))
                page.locator('#ayuda-pantalla').click()
                page.wait_for_function("document.fullscreenElement?.id === 'ayuda-pdf'")
                verify(f'{suffix} pantalla completa', True)
                page.evaluate('document.exitFullscreen()')
                page.screenshot(animations='disabled', path=evidence / f'{actor.lower()}-{manual}-visor.png')
                inline = page.request.get(url(manual, 'pdf'))
                pdf = PdfReader(BytesIO(inline.body()))
                verify(f'{suffix} PDF íntegro y con índice interno',
                       inline.ok and inline.headers['content-disposition'].startswith('inline')
                       and len(pdf.pages) > 0 and any('/Dest' in ann.get_object() for pg in pdf.pages for ann in pg.get('/Annots', [])))
                with page.expect_download() as download:
                    page.get_by_role('link', name='Descargar PDF').click()
                verify(f'{suffix} descarga binariamente idéntica al PDF visible',
                       download.value.path().read_bytes() == inline.body()
                       and download.value.suggested_filename.endswith('_VIORA.pdf'))
                page.goto(url(manual, 'imprimir'))
                page.wait_for_function("Array.from(document.images).every(img => img.complete && img.naturalWidth)")
                page.evaluate('window.print = () => { window.printRequested = true; };')
                page.locator('#ayuda-imprimir').click()
                printed = PdfReader(BytesIO(page.pdf(format='A4', prefer_css_page_size=True)))
                verify(f'{suffix} acción de impresión y salida A4',
                       page.evaluate('window.printRequested') and len(printed.pages) > 0
                       and abs(float(printed.pages[0].mediabox.width) - 595) < 2)
            page.set_viewport_size({'width': 390, 'height': 844})
            landing = '/login/principal.php' if actor == 'ADMIN' else '/mantenimientos/catalogo.php'
            page.goto(BASE + landing)
            page.locator('summary').filter(has_text='Configuración').click()
            page.get_by_role('link', name='Manuales y ayuda', exact=True).click()
            page.wait_for_url(ENDPOINT)
            page.locator('.ayuda-tarjetas article').first.wait_for()
            verify(f'{actor} navegación móvil por Configuración', page.url == ENDPOINT)
            verify(f'{actor} tarjetas en 390 px sin desbordamiento',
                   page.evaluate('document.documentElement.scrollWidth <= innerWidth'))
            page.screenshot(animations='disabled', path=evidence / f'{actor.lower()}-movil.png', full_page=True)
            page.get_by_role('link', name='Consultar manual').first.click()
            verify(f'{actor} lector móvil sin desbordamiento',
                   page.evaluate('document.documentElement.scrollWidth <= innerWidth'))
            verify(f'{actor} sin excepciones JavaScript', not errors)
            page.close()
        browser.close()
    (HERE / 'resultados-pruebas.json').write_text(json.dumps(results, ensure_ascii=False, indent=2), encoding='utf-8')
    print(f'{len(results)} comprobaciones superadas')


if __name__ == '__main__':
    main()

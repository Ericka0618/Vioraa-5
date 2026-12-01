"""Use the configured Gemini integration with fictitious data in local QA."""
import capturar
from playwright.sync_api import sync_playwright

capturar.BASE = 'http://127.0.0.1:18121'


def ask(page, form, field, prompt):
    field.fill(prompt)
    with page.expect_response(lambda response: 'chatbot_api.php' in response.url
                              and response.request.method == 'POST'
                              and prompt in response.request.post_data, timeout=90000) as result:
        form.locator('button[type=submit]').click()
    response = result.value
    print('Gemini HTTP', response.status, flush=True)
    data = response.json()
    assert response.ok and data.get('respuesta')
    return data


with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome')
    for role, manual in [('CLIENTE', 'usuario'), ('ADMIN', 'administrador')]:
        page = b.new_page(viewport={'width': 1360, 'height': 1000})
        capturar.login(page, role)
        if role == 'CLIENTE':
            page.locator('#cb-abrir').click()
            for slug, example in [('solicitud', '¿Cómo puedo solicitar una propiedad?'),
                                  ('facturas', '¿Cómo puedo consultar mis facturas?')]:
                ask(page, page.locator('#cb-formulario'), page.locator('#cb-entrada'), example)
                page.locator('#cb-mensajes').get_by_text(example, exact=True).wait_for()
                capturar.capture(page, manual, 'gemini-' + slug, '#cb-ventana', ['#cb-mensajes', '#cb-entrada'])
        else:
            capturar.visit(page, 'mantenimientos/reportes.php')
            page.select_option('[name=fuente]', 'demo')
            page.wait_for_function("document.querySelector('#bi-source').textContent.includes('DEMOSTRACIÓN AISLADA')")
            for slug, text in [('rentabilidad', 'Genera un reporte de las zonas con mayor rentabilidad con datos de demostración'),
                               ('ocupacion', '¿Cuáles son los condominios con mayor ocupación? Usa solo demostración'),
                               ('ingresos', 'Genera un reporte de ingresos mensuales por alquiler en PDF con datos de demostración')]:
                ask(page, page.locator('#bi-chat-form'), page.locator('#bi-question'), text)
                capturar.capture(page, manual, 'gemini-' + slug, '.bi-ai', ['#bi-chat', '#bi-question'])
        page.close()
    b.close()

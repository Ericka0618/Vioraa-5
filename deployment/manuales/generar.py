"""Build both printable PDFs and the protected application package from the editable manuals."""
from argparse import ArgumentParser
import base64
from html import escape
from io import BytesIO
import json
from pathlib import Path
import re

from PIL import Image
from playwright.sync_api import sync_playwright
from pypdf import PdfReader

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
PACKAGE = ROOT / 'Viora/conf/manuales'
GUARD = "<?php\nif (!defined('VIORA_MANUAL_AUTORIZADO')) { http_response_code(404); exit; }\n"


def read_json(path):
    return json.loads(path.read_text(encoding='utf-8-sig'))


def procedure(title, identifier, content, images):
    fields = dict(zip(('objetivo', 'ruta', 'requisitos'), content[:3], strict=True))
    return dict(fields, id=identifier, titulo=title, pasos=content[3:-2],
                resultado=content[-2], errores=content[-1], capturas=images)


def load(role):
    raw = (HERE / f'{role}.txt').read_text(encoding='utf-8-sig').strip()
    chapters, captions = [], {}
    for block in re.split(r'^#', raw, flags=re.M)[1:]:
        heading, *lines = [line.strip() for line in block.splitlines() if line.strip()]
        identifier, title = heading.split('|', 1)
        assert re.fullmatch(r'[a-z0-9-]+', identifier) and not any(c['id'] == identifier for c in chapters)
        text, images = [], []
        for line in lines:
            if line.startswith('@'):
                image, caption = line[1:].split('|', 1)
                assert re.fullmatch(r'[a-z0-9-]+', image)
                images.append(image)
                captions.setdefault(image, caption)
            else:
                text.append(line)
        assert len(text) >= 6, title
        chapters.append(procedure(title, identifier, text, images))
    if role == 'administrador':
        catalog = read_json(HERE / 'reportes-catalogo.json')
        insert_at = next(i for i, chapter in enumerate(chapters) if chapter['id'] == 'auditoria')
        for report in catalog:
            number = report['id']
            identifier = f'reporte-{number:02}'
            title = report['nombre']
            captions[identifier] = 'Resultado real de VIORA con fuente de demostración. El recorte muestra el inicio del resultado.'
            content = [
                report['descripcion'],
                f'Reportes → {report["categoria"]} → {title}.',
                'Elegir fechas y fuente de datos antes de generar.',
                'Busca el nombre del reporte y abre su ficha. Genera el reporte con los filtros seleccionados.',
                'Confirma el período y lee las columnas y la variable que representa el gráfico cuando aparezca.',
                'Usa Abrir PDF o Descargar PDF en el resultado si necesitas conservarlo.',
                'Queda disponible el resultado con sus filtros y notas.',
                'Si el resultado está vacío, revisa filtros y cobertura de la fuente. Una fila sin información requiere revisar el dato de origen.',
            ]
            chapters.insert(insert_at, procedure(title, identifier, content, [identifier]))
            insert_at += 1
    return chapters, captions


def markup(chapters, captions, pictures):
    items, sections = [], []
    for number, chapter in enumerate(chapters, 1):
        title = escape(chapter['titulo'])
        identifier = chapter['id']
        items.append(f'<li><a href="#{identifier}">{title}</a></li>')
        context = ''.join(f'<p><b>{label}</b> · {escape(chapter[key])}</p>' for key, label in
                          [('objetivo', 'Objetivo'), ('ruta', 'Ruta de acceso'), ('requisitos', 'Requisitos previos')])
        steps = ''.join(f'<li>{escape(text)}</li>' for text in chapter['pasos'])
        figures = []
        for name in chapter['capturas']:
            data = base64.b64encode(pictures[name]).decode('ascii')
            with Image.open(BytesIO(pictures[name])) as image:
                tall = image.height > image.width * .82
            caption = escape(captions[name])
            figures.append(f'<figure class="{"tall" if tall else ""}"><img src="data:image/png;base64,{data}" '
                           f'alt="{caption}"><figcaption>{caption}</figcaption></figure>')
        sections.append(f"""<section class="procedure" id="{identifier}">
            <div class="kicker">VIORA · Procedimiento {number:02}</div>
            <h2>{number}. {title}</h2><div class="context">{context}</div>
            <h3>Pasos</h3><ol class="steps">{steps}</ol>
            {''.join(figures[:-1])}
            <div class="procedure-end">{''.join(figures[-1:])}
            <div class="result"><p><b>Resultado esperado</b> · {escape(chapter['resultado'])}</p>
            <p><b>Posibles errores</b> · {escape(chapter['errores'])}</p></div></div></section>""")
    return ''.join(items), ''.join(sections)


def php_content(data, decode_json=False):
    encoded = base64.b64encode(data).decode('ascii')
    decoded = f"base64_decode('{encoded}', true)"
    expression = 'json_decode(' + decoded + ', true, 512, JSON_THROW_ON_ERROR)' if decode_json else decoded
    return GUARD + f'return {expression};\n'


def main():
    parser = ArgumentParser()
    parser.add_argument('--browser', default='C:/Program Files/Google/Chrome/Application/chrome.exe')
    parser.add_argument('--salida', type=Path, default=HERE / 'entrega', help='Carpeta de entrega de PDF')
    args = parser.parse_args()
    output = args.salida.resolve()
    if (output == ROOT or ROOT in output.parents) and output != HERE / 'entrega':
        parser.error('Usa deployment/manuales/entrega o selecciona una carpeta fuera del proyecto.')
    output.mkdir(parents=True, exist_ok=True)
    template = (HERE / 'plantilla.html').read_text(encoding='utf-8-sig')
    manifest = read_json(HERE / 'fichas.json')
    logo = 'data:image/jpeg;base64,' + base64.b64encode((ROOT / 'Viora/imagenes/viora.jpg').read_bytes()).decode('ascii')
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=args.browser)
        page = browser.new_page()
        for role in ('usuario', 'administrador'):
            chapters, captions = load(role)
            pictures = {name: (HERE / 'capturas' / role / f'{name}.png').read_bytes() for name in captions}
            doc = dict(manifest[role], version=manifest['version'], fecha=manifest['fecha'],
                       fecha_visible=manifest['fecha_visible'])
            index, sections = markup(chapters, captions, pictures)
            tokens = {**{k: escape(v) for k, v in doc.items()}, 'logo': logo, 'indice': index, 'capitulos': sections}
            html = re.sub(r'\{\{([a-z_]+)\}\}', lambda m: tokens[m[1]], template)
            page.set_content(html, wait_until='load')
            title = escape(doc['titulo'])
            header = f'<div style="width:100%;padding:0 15mm;color:#306e55;font:8pt Arial">VIORA · {title}</div>'
            footer = ('<div style="width:100%;padding:0 15mm;color:#306e55;font:8pt Arial;display:flex;justify-content:space-between">'
                      '<span>VIORA · Administración de condominios y propiedades</span>'
                      '<span>Página <span class="pageNumber"></span> de <span class="totalPages"></span></span></div>')
            pdf = page.pdf(format='A4', print_background=True, display_header_footer=True,
                           header_template=header, footer_template=footer,
                           margin={'top': '17mm', 'bottom': '17mm', 'left': '15mm', 'right': '15mm'},
                           tagged=True, outline=True)
            reader = PdfReader(BytesIO(pdf))
            assert sum(len(pg.get('/Annots', [])) for pg in reader.pages) >= len(chapters)
            doc.update(paginas=len(reader.pages), capitulos=chapters, imagenes=captions)
            target = PACKAGE / role
            target.mkdir(parents=True, exist_ok=True)
            (target / 'contenido.php').write_text(php_content(json.dumps(doc, ensure_ascii=False).encode(), True), encoding='utf-8')
            (target / 'documento.php').write_text(php_content(pdf), encoding='utf-8')
            for name, picture in pictures.items():
                (target / f'{name}.php').write_text(php_content(picture), encoding='utf-8')
            (output / doc['archivo']).write_bytes(pdf)
            print(f'{role}: {len(reader.pages)} páginas, {len(chapters)} procedimientos, {len(pictures)} capturas únicas')
        browser.close()


if __name__ == '__main__':
    main()

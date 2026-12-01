"""Read-only smoke tests for the tagged Cloud Run revision or the public service."""
from argparse import ArgumentParser
import json
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, build_opener


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, message, headers, new_url):
        return None


def verify(base):
    client = build_opener(NoRedirect())
    cases = {
        '/healthz.php': 200,
        '/login/login.php': 200,
        '/configuracion/manuales.php': 302,
        **{f'/configuracion/manuales.php?manual={role}&vista={action}': 302
           for role in ('usuario', 'administrador')
           for action in ('leer', 'visor', 'pdf', 'descargar', 'imprimir', 'imagen')},
        '/conf/manuales/administrador/contenido.php': 403,
        '/conf/manuales/administrador/documento.php': 403,
        '/conf/manuales/administrador/auditoria.php': 403,
        '/deployment/manuales/entrega/Manual_de_Administrador_VIORA.pdf': 404,
    }
    results = []
    for path, expected in cases.items():
        try:
            response = client.open(base + path, timeout=25)
        except HTTPError as error:
            response = error
        with response:
            location = response.headers.get('Location', '')
            body = response.read()
            result = (response.code == expected
                      and (expected != 302 or location.endswith('/login/login.php'))
                      and not body.startswith(b'%PDF'))
            results.append({'ruta': path, 'http': response.code, 'correcto': result})
    return results


if __name__ == '__main__':
    parser = ArgumentParser()
    parser.add_argument('base')
    parser.add_argument('out', type=Path)
    args = parser.parse_args()
    results = verify(args.base.rstrip('/'))
    args.out.write_text(json.dumps({'url': args.base, 'pruebas': results}, indent=2), encoding='utf-8')
    passed = sum(result['correcto'] for result in results)
    print(f'{passed}/{len(results)} comprobaciones públicas')
    if passed != len(results):
        raise SystemExit(1)

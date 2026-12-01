"""Build and stage a VIORA manuals release using the current production image."""
from argparse import ArgumentParser
from datetime import datetime, timezone
import json
from pathlib import Path
import shutil
import subprocess

ROOT = Path(__file__).resolve().parents[2]
PROJECT = 'viora-514300'
REGION = 'us-central1'
RECEIPT = ROOT / '.cache/manuales/release.json'
REGISTRY = f'{REGION}-docker.pkg.dev/{PROJECT}/viora/web'


def cli(*args):
    return subprocess.check_output(['gcloud.cmd', *args, '--project='+PROJECT],
                                   text=True, encoding='utf-8').strip()


def service():
    return json.loads(cli('run', 'services', 'describe', 'viora', '--region='+REGION, '--format=json'))


def revision(name):
    return json.loads(cli('run', 'revisions', 'describe', name, '--region='+REGION, '--format=json'))


def save(receipt):
    RECEIPT.parent.mkdir(parents=True, exist_ok=True)
    RECEIPT.write_text(json.dumps(receipt, indent=2), encoding='utf-8')


def build():
    traffic = service()['status']['traffic']
    active = [entry['revisionName'] for entry in traffic if entry.get('percent') == 100]
    assert len(active) == 1, 'Identify the current production revision first.'
    previous = active[0]
    base = revision(previous)['status']['imageDigest']
    assert base.startswith(REGISTRY + '@sha256:')
    tag = 'manuales-' + datetime.now(timezone.utc).strftime('%Y%m%d%H%M%S')
    folder = RECEIPT.parent / tag
    folder.mkdir()
    paths = ('mantenimientos/menu_lateral.php', 'configuracion/manuales.php',
             'configuracion/manuales.js', 'estilos/manuales.css', 'conf/manuales')
    for name in paths:
        source = ROOT / 'Viora' / name
        destination = folder / 'Viora' / name
        destination.parent.mkdir(parents=True, exist_ok=True)
        if source.is_dir():
            shutil.copytree(source, destination)
        else:
            shutil.copy2(source, destination)
    (folder / 'Dockerfile').write_text(f'FROM {base}\nCOPY Viora/ /var/www/html/\n', encoding='utf-8')
    image = REGISTRY + ':' + tag
    config = {
        'steps': [
            {'name': 'gcr.io/cloud-builders/docker', 'args': ['build', '-t', image, '.']},
            {'name': 'gcr.io/cloud-builders/docker', 'args': ['run', '--rm', '--entrypoint', 'sh', image, '-ec',
                 'php -l /var/www/html/configuracion/manuales.php; apache2ctl -t; '
                 'test -r /var/www/html/conf/manuales/usuario/documento.php; '
                 'test -r /var/www/html/conf/manuales/administrador/documento.php; '
                 'find /var/www/html/conf/manuales -name "*.php" -exec php -l {} + >/dev/null']},
        ],
        'images': [image], 'timeout': '1200s', 'options': {'logging': 'CLOUD_LOGGING_ONLY'},
        'serviceAccount': f'projects/{PROJECT}/serviceAccounts/viora-build@{PROJECT}.iam.gserviceaccount.com'
    }
    config_path = RECEIPT.parent / f'{tag}.json'
    config_path.write_text(json.dumps(config), encoding='utf-8')
    build_id = cli('builds', 'submit', str(folder), '--config='+str(config_path), '--region='+REGION,
                   f'--gcs-source-staging-dir=gs://{PROJECT}-build-source/manuales',
                   '--async', '--format=value(id)')
    save({'build': build_id, 'image': image, 'previous': previous, 'base': base})
    print(build_id)


def stage():
    receipt = json.loads(RECEIPT.read_text(encoding='utf-8'))
    result = json.loads(cli('builds', 'describe', receipt['build'], '--region='+REGION, '--format=json'))
    assert result['status'] == 'SUCCESS', result['status']
    digest = next(item['digest'] for item in result['results']['images'] if item['name'] == receipt['image'])
    image = REGISTRY + '@' + digest
    cli('run', 'deploy', 'viora', '--region='+REGION, '--image='+image, '--no-traffic',
        '--tag=manuales-review', '--quiet')
    candidate = next(item for item in service()['status']['traffic'] if item.get('tag') == 'manuales-review')
    assert not candidate.get('percent')
    old = revision(receipt['previous'])['spec']
    new = revision(candidate['revisionName'])['spec']
    for spec in (old, new):
        spec['containers'][0].pop('image')
    assert old == new, 'Unexpected Cloud Run runtime configuration difference.'
    receipt.update(digest=image, revision=candidate['revisionName'], candidate=candidate['url'],
                   runtime_configuration_preserved=True)
    save(receipt)
    print(candidate['revisionName'], candidate['url'])


if __name__ == '__main__':
    parser = ArgumentParser()
    parser.add_argument('phase', choices=['build', 'stage'])
    {'build': build, 'stage': stage}[parser.parse_args().phase]()

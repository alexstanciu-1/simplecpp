"""Inventory independent Wide publishers in a disposable copy of the qualified Core SDK."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


def inventory(source, core, work):
    work.mkdir()
    sdk = work / 'sdk'
    shutil.copytree(core, sdk, symlinks=True)
    records = {}

    def record(name, command, expected=None):
        log = work / (name + '.log')
        with log.open('wb') as out:
            try:
                status = subprocess.run(command, cwd=work, stdout=out, stderr=subprocess.STDOUT, timeout=90).returncode
            except subprocess.TimeoutExpired:
                status = 'timeout'
        if status == 0 and expected is not None and log.read_bytes() != expected:
            status = 'mismatched output'
        records[name] = status
        print(name, status, log.read_text(errors='replace')[:1024], flush=True)
        (work / 'inventory.json').write_text(json.dumps(records, indent=2) + '\n')
        return status == 0

    def publish(name, *args, script=None):
        return record(name, ['php', sdk / ('publish_' + (script or name) + '.php'), *args])

    runtime = source / 'runtime_2'
    fixtures = runtime / 'qualification'
    (work / 'revision.txt').write_bytes(subprocess.check_output(['git', '-C', source, 'rev-parse', 'HEAD']))
    power = work / 'power'
    power.mkdir()
    shutil.copyfile(fixtures / 'numeric_transport/power.phs', power / 'main.phs')
    (power / 'module.json').write_text(json.dumps({
        'name': 'power', 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    record('numeric', [sdk / 'scpp', 'run', power, '--release'], b'2|0.0625|3|LI-1|1|-1|-0|nan|-inf|W9')

    def client(name, fixture, args=(), expected=b'verified'):
        app = work / name
        app.mkdir()
        metadata = json.loads((fixture / 'module.json').read_text())
        for file in ['module.json', *metadata['sources']]:
            shutil.copyfile(fixture / file, app / file)
        record(name + '_run', [sdk / 'scpp', 'run', app, '--release', '--', *args], expected)

    if publish('json_document'):
        app = work / 'document'
        app.mkdir()
        for file in ('main', 'owner'):
            shutil.copyfile(fixtures / f'json_document/document_public_{file}.phs', app / (file + '.phs'))
        (app / 'module.json').write_text(json.dumps({
            'name': 'document', 'general_api': True, 'sources': ['main.phs', 'owner.phs'],
            'dependencies': {'runtime': {'modules': ['json']}},
        }))
        record('document_run', [sdk / 'scpp', 'run', app, '--release'], b'verified')
    publish('json_reader', '--pull-reader', script='json_document')
    for family in ('utc', 'clock', 'date', 'strtotime'):
        publish('datetime_' + family, '--activate')
    publish('regex')
    if publish('io'):
        client('unix', fixtures / 'io_unix_endpoint', ['peer.sock'])
    publish('process_peak_rss', '--activate')
    if publish('curl', '--activate'):
        client('lifecycle', fixtures / 'curl',
               expected=b'curl text option contains NUL|invalid or closed curl handle|verified')
        (work / 'payload').write_bytes(b'capture\0binary\0with heap payload across detached sources')
        (work / 'empty').touch()
        urls = [(work / file).as_uri() for file in ('payload', 'absent', 'empty')]
        client('transfer', fixtures / 'curl/transfer', urls, expected=None)
    for family in ('mysqli', 'ui'):
        publish(family, '--activate')
    publish('webview', '--activate-webview', script='ui')
    publish('fcgi', '--activate')
    shutil.copyfile(sdk / 'runtime_2/module.json', work / 'catalog.json')
    if any(records.values()):
        print('Wide publication incomplete', flush=True)
        return 1
    return 0


if __name__ == '__main__':
    os.environ.update(SCPP_PHP_EXECUTABLE='php', XDEBUG_MODE='off')
    sys.exit(inventory(*(Path(arg).resolve() for arg in sys.argv[1:])))

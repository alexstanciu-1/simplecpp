"""On-demand offline installed LLVM module checks. Run with WORK/sdk-llvm/current."""
from collections import Counter
import json
import os
from pathlib import Path
import shutil
import sys
import tempfile

import curl
import modules
import mysqli
import processes
import regex_module
import streams
import ui
import web_modules
from independent import Independent, pinned
from run import ROOT, TESTS, execute, run


def cases():
    yield 'numeric', 'numbers', modules.NUMBERS, modules.NUMERIC_OUTPUT
    yield 'datetime', 'clock', modules.CLOCK, ''
    yield 'filesystem', 'files', modules.SOURCE, 'def'
    yield 'json', 'json', 'echo json_encode("value");', '"value"'
    yield 'io', 'stream', streams.FILE, 'ok'
    yield 'io', 'csv', streams.CSV, streams.check_csv
    yield 'regex', 'regex', regex_module.PROGRAM, r'a\.b/|a\.b\/'
    for case in ('rows', 'overloads', 'cells', 'keyed', 'outputs', 'nested', 'named', 'flagged', 'callback_order'):
        yield 'regex', case, (TESTS / f'regex_{case}.phs').read_text(), 'cells' if case == 'cells' else 'ok'
    yield 'process', 'process', processes.BASE, 'A\0B|a b;*|problem|127'
    yield 'process', 'callbacks', processes.CALLBACKS, processes.CALLBACK_OUTPUT
    yield 'process', 'channel', processes.CHANNEL, 'ok'
    yield 'process', 'fragments', processes.FRAGMENTS, ''
    yield 'curl', 'curl', curl.PROGRAM, curl.verify
    yield 'curl', 'headers', curl.HEADERS, curl.headers
    yield 'mysqli', 'batch', mysqli.BATCH, 'batchmethods0'
    yield 'mysqli', 'statement', mysqli.STATEMENT, 'invalid connection arguments' * 2
    yield 'mysqli', 'sentinels', mysqli.SENTINELS, 'truetrue'
    yield 'ui', 'ui', ui.HEADLESS, lambda program: ui.headless(program, '!')
    yield 'fcgi', 'fcgi', web_modules.FCGI, 'ok'
    yield 'webview', 'webview', web_modules.WEBVIEW, 'ok'


def check(sdk, base):
    consumer = base / 'client'
    shutil.copytree(ROOT / 'compiler', consumer / 'compiler',
                    ignore=shutil.ignore_patterns('emit_cpp', 'tests', 'docs', 'examples', '*.hpp', '*.cpp'))
    shutil.copytree(ROOT / 'tools/api_generator/php', consumer / 'tools/api_generator/php')
    (consumer / 'app').mkdir()
    client = Independent(base, consumer, sdk)
    api = json.loads((sdk / 'interface.json').read_text())
    members = {}
    for line in run('nm', '-g', '--defined-only', sdk / 'independent.a').stdout.splitlines():
        if line.endswith('.o:'):
            owner = line.removeprefix('private_').removesuffix('.o:')
        elif len(row := line.split()) == 3 and row[1] in ('T', 'D', 'R') and owner in api['modules']:
            members[row[2]] = owner
    classify(base, api)
    for module, label, source, expected in cases():
        if module not in api['modules']:
            client.build(label, source, modules=(module,), error='Unknown submodule: runtime::' + module)
            print(module, 'unavailable', flush=True)
            continue
        helpers = mysqli.HELPERS if label == 'sentinels' else ()
        out, _, paths = client.build(label, source, modules=(module,), helpers=helpers)
        if label == 'statement':
            ir = '\n'.join(path.read_text() for path in (out / 'gen').rglob('*.ll'))
            for method, retained in [('execute_id_slice', False), ('bind_param', True)]:
                pack = api['modules'][module]['php:mysqli_stmt:' + method]['pack']
                assert pack['retained'] is retained and len(pack['tags']) == 4, pack
                calls = [line for line in ir.splitlines() if '@' + pack['entry'] + '(' in line
                         and not line.startswith('declare ')]
                assert any('i64 4)' in line for line in calls), calls
                if not retained:
                    assert any('ptr null, i64 0)' in line for line in calls), calls
        program = out / 'bin/program'
        active = {module}
        manifest = json.loads((sdk / f'{module}.module.json').read_text())
        active.update(manifest['dependencies']['runtime'].get('modules', []))
        linked = {name for name in api['modules'] if sdk / 'modules' / name / 'provider.a' in paths}
        assert linked == active, (label, linked, active)
        extracted = {members[row[-1]] for line in run('nm', '-g', '--defined-only', program).stdout.splitlines()
                     if (row := line.split()) and row[-1] in members}
        assert extracted <= active, (label, extracted, active)
        if callable(expected):
            expected(program)
        else:
            execute(program, expected)
        print(label, 'ok', flush=True)
    if {'regex', 'filesystem', 'process'} <= api['modules'].keys():
        src = 'echo preg_quote(fs_basename("dir/a.b")), memory_get_usage() >= 0;'
        client.build('absent', src, modules=('filesystem', 'process'), error='requires module runtime-regex')
        out, _, _ = client.build('combined', src, modules=('regex', 'filesystem', 'process'))
        execute(out / 'bin/program', r'a\.btrue')
        missing = base / 'incomplete' / sdk.name
        shutil.copytree(sdk, missing, copy_function=os.link, ignore=shutil.ignore_patterns('libpcre2-8.so'))
        Independent(base, consumer, missing).build('missing', src, modules=('regex', 'filesystem', 'process'),
                                                    error='Incompatible string SDK artifact')


def classify(base, api):
    """Report the declaration route separately from the executable probes."""
    routes = {}
    for module, profile in api['modules'].items():
        rows = routes[module] = {}
        for key, signature in profile.items():
            if 'pack' in signature:
                route = 'fixed pack'
            elif key in api['collections']['native'] or key.startswith(('field:', 'rules:')):
                route = 'projected'
            elif key.startswith(('callback:', 'structural:')):
                route = 'application IR'
            elif key.startswith(('constant:', 'type:')):
                route = 'declaration'
            else:
                assert 'symbol' in signature and 'inputs' in signature, key
                route = 'fixed'
            rows[key] = route
        print(module, Counter(rows.values()), flush=True)
    (base / 'routes.json').write_text(json.dumps(routes, indent=2))


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    for mode in sys.argv[2:] or ['llvm', 'cpp']:
        trial = Path(tempfile.mkdtemp(prefix='modules-', dir=work))
        print(mode, trial, flush=True)
        check(pinned(work / ('sdk-' + mode)), trial)

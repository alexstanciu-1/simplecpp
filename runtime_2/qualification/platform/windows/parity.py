"""Replay selected independent modules and service clients against a private Windows Wide pack."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time
import uuid

from fcgi_client import exchange
from process import run
from selection import inspect


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[3]
TESTS = ROOT / 'compiler/tests'


def frames(path, body):
    # The socket entry appears before listen completes.
    time.sleep(.05)
    return exchange(path, body, {
        b'REQUEST_METHOD': b'POST', b'REQUEST_URI': b'/receipt?k=7', b'QUERY_STRING': b'k=7',
        b'HTTP_X_PROBE': b'seen', b'CONTENT_LENGTH': str(len(body)).encode(),
    })


def prepare(service, app, folder, pipe):
    # service_clients.stage imports a POSIX-only walkthrough runner on Windows.
    shutil.copytree(TESTS / 'fixtures/lowered_ir' / (service + '_module'), app,
                    ignore=shutil.ignore_patterns('module.sources.json'))
    source = app / 'main.phs'
    text = source.read_text()
    if service == 'curl':
        text = text.replace('file:///proc/self/cwd', folder.as_uri().replace('file:///', 'file://', 1))
    elif service == 'fcgi':
        assert len(str(folder / 'service.sock').encode()) < 108
        text = text.replace('/proc/self/cwd', folder.as_posix())
    else:
        text = text.replace('"localhost"', '"."').replace('./absent-mariadb.sock', pipe + '-absent').replace('./live.sock', pipe)
        cursor = app / 'cursor_calls.phs'
        cursor.write_text(cursor.read_text().replace('"localhost"', '"."').replace('./live.sock', pipe))
    source.write_text(text)


def process_program(source, sdk, folder, name):
    php = (sdk / 'host-tools/bin/php.exe').as_posix()
    child = folder / 'child.php'
    child.write_text("""<?php
switch ($argv[1]) {
case 'true': exit(0);
case 'cat': echo stream_get_contents(STDIN), '|', $argv[2]; fwrite(STDERR, 'problem'); exit(127);
case 'sleep': sleep(10); break;
case 'callbacks': echo 'abcdefghijklmnopqrstuvwxyz'; exit(24);
case 'channel': echo fread(STDIN, 3); fflush(STDOUT); stream_get_contents(STDIN); break;
}
""")
    worker = child.as_posix()
    source = source.replace('"/bin/true", []', f'"{php}", ["-n","{worker}","true"]')
    source = source.replace('"/bin/sleep", ["10"]', f'"{php}", ["-n","{worker}","sleep"]')
    source = source.replace('shell_exec("printf x")', 'shell_exec("echo x")').replace('$word !== "x"', r'$word !== "x\r\n"')
    if name == 'channel':
        source = source.replace('["-u"]', f'["-n","{worker}","channel"]')
        return source.replace('/bin/cat', php).replace('/bin/echo', php)
    first = source.index('"/bin/sh"')
    if name == 'callbacks':
        end = source.index('], "", 0', first)
        source = source[:first] + f'"{php}", ["-n","{worker}","callbacks"' + source[end:]
        return source.replace('/proc/self/cwd', folder.as_posix())
    end = source.index(', "a b;*"]', first)
    source = source[:first] + f'"{php}", ["-n","{worker}","cat"' + source[end:]
    return source.replace('/proc/self/cwd', folder.as_posix())


def independent(sdk, folder, module, name, mode, flags):
    _, _, source, expected = next(case for case in independent_modules.cases() if case[:2] == (module, name))
    files = {}
    if name == 'files':
        source = source.replace('if (fs_is_windows() ||', 'if (!fs_is_windows() ||')
    elif name in ('process', 'callbacks', 'channel'):
        source = process_program(source, sdk, folder, name)
    elif name == 'fragments':
        source = source.replace(shutil.which('php'), (sdk / 'host-tools/bin/php.exe').as_posix())
        source = source.replace(str(ROOT / 'compiler/host/fragment_worker.php'), (sdk / 'compiler/host/fragment_worker.php').as_posix())
    elif name == 'ui':
        # The GTK display denial case has no Win32 analogue. Exercise real windows and event ownership.
        ui = HERE.parents[1] / 'ui'
        source = (ui / 'main.phs').read_text()
        files['events.phs'] = (ui / 'events.phs').read_text()
        expected = 'verified'
    elif module == 'curl':
        source = source.replace('file:///proc/self/cwd', folder.as_uri().replace('file:///', 'file://', 1))
        (folder / 'receipt.bin').write_bytes(b'A\0B')
        if name == 'headers':
            expected = 'headers'
        else:
            expected = None
    elif name == 'sentinels':
        files.update(independent_modules.mysqli.HELPERS)
    app = folder / 'app'
    app.mkdir()
    files['main.phs'] = source
    for filename, text in files.items():
        (app / filename).write_bytes(text.encode('utf-8'))
    (app / 'module.json').write_text(json.dumps(dict(name='app', entry='main.phs', general_api=True,
        sources=list(files), dependencies={'runtime': {'modules': [module]}})))
    product = Path(os.fsdecode(run([sdk / 'scpp.cmd', 'build', app, *flags], folder)))
    inspect(sdk, app, mode, product, module)
    if expected is None:
        from module_services import check_curl
        check_curl(product, folder, mode)
    elif callable(expected):
        expected(product)
    else:
        run([product], folder, expected.encode())
    print(module, name, mode, 'verified', flush=True)


def replay(sdk, work, services, mode, database):
    from module_services import check_curl, check_fcgi, check_mysqli
    flags = ['--release'] if mode == 'release' else []
    pipe = 'scpp-' + uuid.uuid4().hex
    for service in services:
        folder = work / service
        folder.mkdir()
        if service == 'webview.attach':
            app = folder / 'app'
            shutil.copytree(HERE.parent / 'webview', app)
            os.environ['WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS'] = '--disable-background-networking --no-first-run'
            run([sdk / 'scpp.cmd', 'run', app, *flags], folder, b'attached and detached')
            print(service, mode, 'verified', flush=True)
            continue
        if '.' in service:
            independent(sdk, folder, *service.split('.'), mode, flags)
            continue
        app = folder / 'app'
        prepare(service, app, folder, pipe)
        product = Path(os.fsdecode(run([sdk / 'scpp.cmd', 'build', app, *flags], folder)))
        inspect(sdk, app, mode, product, service)
        if service == 'curl':
            check_curl(product, folder, mode)
        elif service == 'fcgi':
            check_fcgi(product, folder, exchange=frames)
        elif database:
            from database_pipe import serve
            with serve(pipe):
                check_mysqli(product, folder, mode, None, named_pipe=True)
        else:
            check_mysqli(product, folder, mode, None)
        print(service, mode, 'verified', flush=True, file=sys.stderr)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Expected native Python with assertions')
    # Shared preview loaders read UTF-8 sources with Python's default encoding.
    # Preserve the source byte offsets on Windows with a legacy ANSI code page.
    if not sys.flags.utf8_mode:
        sys.exit(subprocess.call([sys.executable, '-B', '-X', 'utf8', *sys.argv]))
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('services', nargs='+')
    parser.add_argument('--database', action='store_true')
    parser.add_argument('--release', action='store_true')
    args = parser.parse_args()
    sdk, work = args.sdk.resolve(), args.work.resolve()
    work.mkdir()
    os.chdir(ROOT)
    sys.path[:0] = [str(TESTS / 'compiler_capabilities/standard_collections'), str(TESTS)]
    os.environ['PATH'] = str(sdk / 'host-tools/bin') + os.pathsep + str(Path(os.environ['SystemRoot']) / 'System32')
    import independent_modules
    allowed = {'curl', 'fcgi', 'mysqli', 'webview.attach'} | {f'{module}.{case}' for module, case, *_ in independent_modules.cases()}
    if not set(args.services) <= allowed or (args.database and args.services != ['mysqli']):
        parser.error('Expected known independent cases or a single live mysqli replay')
    replay(sdk, work, args.services, 'release' if args.release else 'debug', args.database)

"""Run individual installed Wide clients and private service oracles on macOS."""
import json
import os
from pathlib import Path
import shlex
import shutil
import subprocess
import sys
import tempfile
import traceback


PROFILE = '''(version 1)
(allow default)
(deny file-read* (subpath "/opt/homebrew") (subpath "/usr/local"))
(deny network-outbound (remote ip "*:*"))'''
EXTRA = ('webview.attach', 'fcgi.live', 'mysqli.live')


def project(sdk, folder, module, case):
    app = folder / 'app'
    if case == 'live':
        shutil.copytree(TESTS / 'fixtures/lowered_ir' / (module + '_module'), app,
                        ignore=shutil.ignore_patterns('module.sources.json'))
        main = app / 'main.phs'
        main.write_text(main.read_text().replace('/proc/self/cwd', str(folder)))
        return app, None
    app.mkdir()
    files = {}
    if case == 'attach':
        source = (FIXTURES / 'webview/ready_release.phs').read_text()
        expected = 'ready retained'
    elif module == 'ui':
        source = (FIXTURES / 'ui/main.phs').read_text()
        files['events.phs'] = (FIXTURES / 'ui/events.phs').read_text()
        expected = 'verified'
    else:
        source, expected = SAMPLES[module, case]
    if module == 'process':
        source = source.replace('/proc/self/cwd', str(folder))
        source = source.replace('/bin/true', '/usr/bin/true')
    if case == 'fragments':
        # The shared source embeds the driver's PHP and checkout. Use the private worker pair.
        source = source.replace(shutil.which('php'), str(sdk / 'host-tools/bin/php'))
        source = source.replace(str(TESTS.parent / 'host/fragment_worker.php'),
                                str(sdk / 'compiler/host/fragment_worker.php'))
        assert str(sdk / 'compiler/host/fragment_worker.php') in source
    if case == 'sentinels':
        files.update(independent_modules.mysqli.HELPERS)
    if module == 'curl':
        source = source.replace('file:///proc/self/cwd', folder.as_uri())
        (folder / 'receipt.bin').write_bytes(b'A\0B')
        expected = 'headers' if case == 'headers' else None
    if case == 'csv':
        expected = independent_modules.streams.CSV_BYTES
    files['main.phs'] = source
    for name, text in files.items():
        (app / name).write_text(text)
    (app / 'module.json').write_text(json.dumps(dict(name='app', entry='main.phs', general_api=True,
        sources=list(files), dependencies={'runtime': {'modules': [module]}})))
    return app, expected


def exchange(socket, body):
    # The shared POSIX default resets PATH to /usr/bin:/bin. Only the test peer needs Homebrew.
    client = shutil.which('cgi-fcgi')
    assert client, 'Expected cgi-fcgi on the driver PATH'
    environment = dict(PATH=os.defpath, REQUEST_METHOD='POST', REQUEST_URI='/receipt?k=7',
                       QUERY_STRING='k=7', HTTP_X_PROBE='seen', CONTENT_LENGTH=str(len(body)))
    response = subprocess.run([client, '-bind', '-connect', socket], input=body, env=environment,
                              capture_output=True, timeout=5, check=True)
    assert not response.stderr, response
    return response.stdout


def check(sdk, folder, module, case, mode):
    folder.mkdir()
    app, expected = project(sdk, folder, module, case)
    isolated = ['/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'TZ=UTC', 'HOME=' + str(folder),
                '/usr/bin/sandbox-exec', '-p', PROFILE]
    flags = ['--release'] if mode == 'release' else []
    product = Path(subprocess.check_output([*isolated, sdk / 'scpp', 'build', app, *flags],
                                            cwd=folder, text=True, timeout=60).strip())
    manifest = json.loads((app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_bytes())
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    links = subprocess.check_output(['/usr/bin/otool', '-L', product], text=True)
    assert not any(name in links for name in ('/opt/homebrew', '/usr/local', 'libLLVM', 'libphp', 'libc++')), links
    for owner, library in [('mysqli', '@rpath/libmariadb.3.dylib'), ('fcgi', '@rpath/libfcgi.0.dylib'),
                           ('curl', 'libcurl.4.dylib'), ('webview', 'WebKit.framework/')]:
        assert (library in links) == (module == owner), links
    # The fixture process is isolated. The separate database and CGI drivers need their host tools.
    binary = folder / 'run'
    if case == 'fragments':
        isolated.insert(2, 'MIBS=:')
    binary.write_text('#!/bin/sh\nexec ' + shlex.join([*isolated, str(product)]) + ' "$@"\n')
    binary.chmod(0o700)
    if module == 'mysqli' and case == 'live':
        database = folder / 'db'
        database.mkdir()
        with private_database(database, tls=True) as sock:
            check_mysqli(binary, folder, mode, sock)
    elif module == 'fcgi' and case == 'live':
        check_fcgi(binary, folder, exchange=exchange)
    elif module == 'curl' and case == 'curl':
        check_curl(binary, folder, mode)
    else:
        seen = subprocess.run([binary], cwd=folder, capture_output=True, timeout=30)
        out = expected.encode() if isinstance(expected, str) else expected
        assert (seen.returncode, seen.stdout, seen.stderr) == (0, out, b''), seen


if __name__ == '__main__':
    if sys.platform != 'darwin' or not __debug__:
        raise RuntimeError('Expected native macOS Python with assertions')
    source, sdk = (Path(arg).resolve(strict=True) for arg in sys.argv[1:3])
    TESTS = source / 'compiler/tests'
    FIXTURES = source / 'runtime_2/qualification'
    os.chdir(source)
    sys.path[:0] = [str(TESTS / 'compiler_capabilities/standard_collections'), str(TESTS)]
    from database_desktop_native import private_database
    from module_services import check_curl, check_fcgi, check_mysqli
    import independent_modules
    SAMPLES = {(module, name): (text, expected) for module, name, text, expected in independent_modules.cases()}
    labels = [f'{module}.{case}' for module, case in SAMPLES] + list(EXTRA)
    selected = sys.argv[3:] or labels
    assert set(selected) <= set(labels)
    print(f'{len(selected)} clients per profile, {len(SAMPLES)} independent cases available', flush=True)
    failures = []
    with tempfile.TemporaryDirectory(dir='/tmp', prefix='scpp-wide-') as tmp:
        for mode in ('debug', 'release'):
            for label in selected:
                try:
                    check(sdk, Path(tmp).resolve() / (mode + '-' + label), *label.split('.'), mode)
                    print(label, mode, 'passed', flush=True)
                except Exception:
                    traceback.print_exc()
                    failures.append((label, mode))
    if failures:
        raise SystemExit(f'Failed independent clients: {failures}')

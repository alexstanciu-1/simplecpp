"""Check the ordinary packed-history Wide launcher on the published module list."""

import argparse
from hashlib import sha256
import json
import os
import re
from pathlib import Path
import shutil
import subprocess
import sys


HERE = Path(__file__).resolve().parent
COMPANIONS = {'json-document', 'json-reader', 'json-structural',
              'datetime-clock', 'datetime-date', 'datetime-strtotime'}
BOXED = r'''
$decoded mixed = json_decode_mixed('{"symbol":"A B"}');
$copy = $decoded;
$copy["symbol"] = "C+D";
$shared dynamic = ["ready" => false];
$alias = $shared;
$alias["ready"] = true;
echo http_build_query($decoded), "|", json_encode($copy), "|", json_encode($shared), "|";
'''
BOXED_OUTPUT = b'symbol=A+B|{"symbol":"C+D"}|{"ready":true}|'


def inspect(sdk, project, mode, modules):
    generated = project / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest.get(key) for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
    assert not any(manifest['adapters'].values()), manifest['adapters']
    catalog = sdk / 'runtime_2'
    selected = {Path(path).relative_to(catalog).parts[0] for path in manifest['link_inputs']}
    expected = modules - {'numeric', 'ui'}
    expected |= (COMPANIONS - {'json-structural'}) | {'fields'}
    if project.name == 'boxed':
        expected.add('query')
    assert expected <= selected and 'ui' not in selected, (expected, selected)
    program = project / 'build' / mode / project.name
    if sys.platform == 'win32':
        services = set(manifest['runtime_import_services'])
        assert {'io-unix-endpoints-v1', 'ui-gtk3-v1', 'webview-host-v1', 'curl-lifecycle-companion', 'fcgi-host-v1'} <= services, services
        assert not any(key.startswith(('runtime_ui_', 'runtime_webview_')) for key in manifest)
        products = list(program.glob('*/program.exe'))
        assert len(products) == 1, products
        # Both clients select the import archive but make no Connector/C calls.
        # The linker can therefore omit its DLL from the PE import table.
        connector = catalog / 'mysqli'
        generation = connector / json.loads((connector / 'module.json').read_bytes())['publication']
        receipt = json.loads((generation / 'runtime-dlls.json').read_bytes())
        assert generation / (receipt['archive_sha256'] + '.a') in set(map(Path, manifest['link_inputs']))
        assert sha256((products[0].parent / 'libmariadb.dll').read_bytes()).hexdigest() == receipt['files'][0]['sha256']
        headers = subprocess.check_output([os.environ.get('SCPP_TEST_READOBJ', 'llvm-readobj'), '--file-headers', '--coff-imports', products[0]], timeout=15)
        assert b'IMAGE_FILE_MACHINE_AMD64' in headers and b'Magic: 0x20B' in headers
        names = set(re.findall(rb'^  name: (\S+)', headers.lower(), re.M))
        assert {b'kernel32.dll', b'user32.dll'} <= names, names
        assert not any(name.startswith((b'msvcp', b'vcruntime', b'webview2loader', b'libcurl', b'pcre2')) for name in names), names
        print(products[0], sorted(names), flush=True)
        return
    if sys.platform == 'darwin':
        libraries = subprocess.check_output(['xcrun', 'otool', '-L', program]).splitlines()[1:]
        names = {line.strip().split(b' (compatibility version')[0].rsplit(b'/', 1)[-1] for line in libraries}
        assert {b'libSystem.B.dylib', b'AppKit', b'WebKit', b'Foundation', b'libobjc.A.dylib'} <= names, libraries
        assert not any(name.startswith((b'libc++', b'libstdc++', b'libgtk', b'libphp', b'libLLVM')) for name in names), libraries
        print(program, sorted(names), flush=True)
        return
    dependencies = subprocess.check_output(['readelf', '-d', program])
    assert b'libc.so.6' in dependencies and b'libc++' not in dependencies and b'libstdc++' not in dependencies


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    sdk, work = args.sdk.resolve(), args.work.resolve()
    work.mkdir()
    module = json.loads((HERE / 'module.json').read_text())
    modules = set(module['dependencies']['runtime']['modules'])
    catalog = json.loads((sdk / 'runtime_2/module.json').read_text())
    assert modules | COMPANIONS <= set(catalog['modules']), catalog
    assert {'query', 'form', 'fields'} <= set(catalog['defaults']), catalog
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()

    launcher = ['php', '-n', sdk / 'scpp'] if os.name == 'nt' else [sdk / 'scpp']
    if os.name == 'nt' and (sdk / 'scpp.cmd').is_file():
        launcher = [sdk / 'scpp.cmd']
    for name, prefix, expected in (('original', '', b''), ('boxed', BOXED, BOXED_OUTPUT)):
        project = work / name
        project.mkdir()
        shutil.copyfile(HERE / 'module.json', project / 'module.json')
        (project / 'main.phs').write_text(prefix + (HERE / 'main.phs').read_text())
        for mode, flags in (('debug', []), ('release', ['--release'])):
            run = subprocess.run([*launcher, 'run', project, *flags], capture_output=True, timeout=60 if os.name == 'nt' else 15)
            assert (run.returncode, run.stdout) == (0, expected + b'wide selection verified'), run
            assert all(line.startswith(b'libEGL warning: ') for line in run.stderr.splitlines()), run.stderr
            inspect(sdk, project, mode, modules)
            print(name, mode, 'matched')


if __name__ == '__main__':
    main()

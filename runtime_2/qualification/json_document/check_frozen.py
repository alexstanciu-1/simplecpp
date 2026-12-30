"""Replay the unchanged published JSON fixture on a packed SDK with both companions."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess


FIXTURE = Path(__file__).resolve().parents[3] / 'compiler/tests/fixtures/lowered_ir/json_module'
DEFAULT = (br'{"n":0,"s":"A\u0000B"}|[false,7]|false|17|null|"A\u0000B"|1.25|'
           br'local:0.125:-3.25:-3.25|false|null|0.125|null|""|null|replacement failed|'
           br'"long enough to allocate: A\u0000B"|object|lines|1e9999|row|42'
           b'|A\0B|duplicate object key "\xc3\xa9"')
BAD_DOCUMENT = DEFAULT.replace(b'local:0.125:-3.25:-3.25', b'local:0.125:7.5:7.5') + b'|retained:object'
PUBLICATIONS = (
    r'{"path":"a/b","é/😀":"quote\"\\\u0000\u000b\b\f\n\r\t","empty":{},"list":[],"0":{"0":[true,null]}}',
    r'{"format":"scpp-cpp-program-v3","translation_units":["entry.cpp"],"build":{"inputs":{"entry":"confirmed"},"untouched":17},"source_root":"/workspace/src","tags":["a/b","é/😀"]}',
    '[0.1,1.25,1.0,0.0,-0.0,1e-4,9.999999999999999e-5,1e-5,1e16,1e17,1e20,-1e20,'
    '1.0000000000000002,2.2250738585072014e-308,5e-324,-5e-324,1.7976931348623157e308]',
)


def verify(sdk, work):
    shutil.copytree(FIXTURE, work)
    cases = [((), (0, DEFAULT, b'')), (('bad-document',), (1, BAD_DOCUMENT, b'carrier_no_value\n'))]
    for source in PUBLICATIONS:
        expected = subprocess.check_output([
            'php8.5', '-n', '-d', 'serialize_precision=-1', '-r',
            'echo json_encode(json_decode($argv[1], flags: JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);',
            '--', source,
        ], timeout=5)
        cases.append((('publication', source), (0, expected, b'')))

    expected_links = set()
    for package in ('fields', 'json', 'json-document', 'json-reader'):
        root = sdk / 'runtime_2' / package
        pin = json.loads((root / 'module.json').read_text())['publication']
        interface = json.loads((root / pin / 'interface.json').read_text())
        expected_links.update(str(root / pin / (digest + '.a')) for digest in interface['archives'])

    for mode, flags in (('debug', ()), ('release', ('--release',))):
        built = subprocess.run([sdk / 'scpp', 'build', *flags, work], capture_output=True, timeout=90)
        assert built.returncode == 0, built
        executable = Path(built.stdout.decode().strip())
        manifest = json.loads((work / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_text())
        assert expected_links <= set(manifest['link_inputs']), manifest['link_inputs']
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
        assert not any(manifest['adapters'].values()), manifest
        libraries = subprocess.check_output(['readelf', '-d', executable], timeout=5)
        assert b'libstdc++' not in libraries and b'libc++' not in libraries, libraries
        for arguments, expected in cases:
            run = subprocess.run([executable, *arguments], cwd=work, capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == expected, (mode, run)
        print(f'{mode} matched all {len(cases)} frozen JSON outcomes', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())

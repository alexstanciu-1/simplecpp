"""Qualify the installed General JSON publication encoder."""
import argparse
import json
from pathlib import Path
import math
import random
import struct
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = ROOT/'compiler/tests/fixtures/lowered_ir/json_module/publication.phs'
sys.path.insert(0, str(ROOT/'runtime_2/qualification'))
import rollback
VALUES = (
    'null', 'true', 'false', '[]', '{}', '{"0": null, "1": true, "":"present"}',
    '{"list":[1,{"deep":[false,"☃","🧪"]},[]],"obj":{},"str":"á/\\u001f\\u0000\\n","int":-9223372036854775808}',
    '[-0.0,0.0,0.1,0.0001,0.00001,1e16,1e17,1.79e308,5e-324,-5e-324,1.0000000000000002]',
    '{"a\\u0000b":["",false,{"x":true}],"":"a\\b\\r\\t\\f","0":0,"1":[]}',
)


def float_cases():
    bits = random.Random(18)
    values = []
    for _ in range(128):
        (value,) = struct.unpack('<d', bits.getrandbits(64).to_bytes(8, 'little'))
        if math.isfinite(value):
            values.append(value)
    return json.dumps(values, allow_nan=False)


def run(*args, **kwargs):
    return subprocess.run(args, capture_output=True, timeout=15, **kwargs)


def project(path, sources, *, enabled=True):
    path.mkdir()
    module = dict(name='publication', general_api=True, entry='main.phs', sources=list(sources))
    if enabled:
        module['dependencies'] = {'runtime': {'modules': ['json']}}
    (path/'module.json').write_text(json.dumps(module))
    for name, body in sources.items():
        (path/name).write_text(body)
    return path



def allocation_rollback(sdk, work, archives, sanitize):
    program = project(work/'rollback', {'main.phs': r"""
$input="{\"escaped key\":{\"first\":\"heap-backed text longer than an inline slot\",\"second\":\"ÿ\"}}";
$value mixed=json_decode_mixed($input);
$destination string="prior output longer than an inline slot";
$finished=false;
try {
    $destination=(string)json_encode_publication($value);
    $finished=true;
} finally {
    if (!$finished) { echo "prior:",$destination; }
}
echo $destination;
"""})
    provider = sdk/'json-build/library-llvm'
    archive, = archives
    members = run('ar', 't', archive, check=True).stdout.decode().splitlines()
    units = [provider/(Path(member).stem+'.ll') for member in members]
    for mode in ('debug', 'release'):
        flags = ['--release'] if mode == 'release' else []
        report = run(sdk/'scpp', 'build', *flags, program, check=True)
        executable = Path(report.stdout.decode().strip())
        baseline = run(executable, check=True)
        assert not baseline.stderr and b'heap-backed text' in baseline.stdout, baseline
        audit = work/('faults-'+mode)
        audit.mkdir()
        (audit/'gen').symlink_to(program/'.scpp'/mode/'compiler/generated')
        probe = rollback.compile_probe(audit, audit, sanitize, units)
        count, answer = rollback.run(probe, 0)
        assert answer == baseline.stdout
        observed = 0
        for ordinal in range(1, count+1):
            _, output = rollback.run(probe, ordinal)
            assert output in (b'', b'prior:prior output longer than an inline slot'), (ordinal, output)
            observed += bool(output)
        assert observed > 0
        print(f'{mode} {count} allocation denials, {observed} prior destinations observed, zero live blocks.', flush=True)


def verify(sdk, work, native, sanitize):
    work.mkdir()
    package = sdk/'runtime_2/json'
    pin = json.loads((package/'module.json').read_text())['publication']
    interface = json.loads((package/pin/'interface.json').read_text())
    archives = {str(package/pin/(archive + '.a')) for archive in interface['archives']}
    assert 'r2.format_json_publication_binary64' in interface['services'], interface
    assert interface['functions']['json_boxed_mixed\\encode_publication']['abi'] == 'ordinary-v2', interface
    app = project(work/'app', {
        'main.phs': '$args=cli_arguments(); return publication_probe((string)$args[1]);',
        FIXTURE.name: FIXTURE.read_text(),
    })
    expected = []
    for value in (*VALUES, float_cases()):
        oracle = run('php', '-n', '-d', 'serialize_precision=-1', '-r',
                     'echo json_encode(json_decode($argv[1], false, 512, JSON_THROW_ON_ERROR), JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);',
                     '--', value, check=True)
        assert not oracle.stderr, oracle
        if native is not None:
            result = run(native, value)
            assert (result.returncode, result.stdout, result.stderr) == (0, oracle.stdout, b''), (value, result, oracle)
        expected.append((value, oracle.stdout))
    for mode in ('debug', 'release'):
        flags = ['--release'] if mode == 'release' else []
        built = run(sdk/'scpp', 'build', *flags, app, check=True)
        executable = Path(built.stdout.decode().strip())
        generated = app/'.scpp'/mode/'compiler/generated'
        receipt = json.loads((generated/'llvm-manifest.json').read_text())
        assert archives <= set(receipt['link_inputs']), receipt
        assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
        assert not any(receipt['adapters'].values()), receipt
        for value, stdout in expected:
            actual = run(executable, value)
            assert (actual.returncode, actual.stdout, actual.stderr) == (0, stdout, b''), (mode, value, actual, stdout)
        print(f'{mode} publication formatting and checked invalid inputs matched.', flush=True)
    no_json = project(work/'no-json', {'main.phs': '$value mixed=null; json_encode_publication($value);'}, enabled=False)
    denied = run(sdk/'scpp', 'check', no_json)
    assert denied.returncode == 1 and b'Unknown function: json_encode_publication' in denied.stderr, denied
    assert not list(app.rglob('*.cpp')), app
    allocation_rollback(sdk, work, archives, sanitize)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native and args.native.resolve(), args.sanitize)

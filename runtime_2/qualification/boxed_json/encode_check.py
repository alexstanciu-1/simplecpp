"""Qualify the installed compact encoders and their checked ownership boundary."""

import json
from pathlib import Path
import struct

import check


VALUES = [b'null',b'false',b'true',b'0',b'-9223372036854775808',b'9223372036854775807',
       b'9223372036854775808',b'-0.0',b'1e-3',b'0.1',b'1.7976931348623157e308',b'5e-324',
       b'-1e-9999',b'1e25',b'1e-35',b'""',b'"\\u001f\\\\\\/\\u0000\\r\\n\\b\\t\\f\\uD83D\\uDE00"',
       b'"raw \xff bytes"',b'[]',b'{}',b'{"0":0,"1":1}',b'{"2147483647":3,"4294967296":"big","00":null,"-2":true}',
       b'{"a\\u0000b":["",false,{"x":true}],"0":0,"1":[]}',b'[{} ,[],1,"long text that must be owned after JSON writing"]',
       b'{"9":1,"0":2,"01":17,"1":12,"\\u00ff":null,"other":{"long":[false]}}']
CASES = [('read',case) for case in VALUES]
CASES.extend([('dense',b'{}'),('sparse',b'{}'),('raw',b'{}'),('float',b'{}'),('alias',b'{}'),
              ('cycle',b'{}'),('selfalias',b'{"before":17}'),('clear',b'{"0":17,"before":42}'),
              ('clear',b'[1,2]'),('ordinary-clear',b'{}'),('ordinary-alias',b'{}')])

OWNED = (b'{"0":["non-inline owned\\u0000 payload for compact output",[0.1,-0.0,{}]],'
         b'"left":{"quoted and slash / key":"second heap text long enough to own","ints":[123,-9223372036854775808]}}')
CYCLE = b'{"prior":["a non-inline string value already written into output",{"nested":true}]}'
PRIOR = b'rollback:prior-owned output'
HISTORY = r'''$value mixed=[];
$value[0]=90;
$value[2]=10;
$value->remove(2);
echo json_encode($value);
'''


def executable(sdk, project, mode):
    flags = ['--release'] if mode == 'release' else []
    check.run([sdk/'scpp', 'build', project, *flags])
    return project/f'.scpp/{mode}/compiler/native/program'


def audit(work, project, archive, provider, sanitize, reference, family):
    generated = project/'.scpp/debug/compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    libraries = check.run(['readelf', '-d', project/'.scpp/debug/compiler/native/program']).stdout
    assert libraries.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries

    ir = [provider/(Path(member).stem+'.ll') for member in check.run(['ar', 't', archive]).stdout.decode().splitlines()]
    probe = work/f'encode-faults-{family}'
    probe.mkdir()
    (probe/'gen').symlink_to(generated)
    original = check.rollback.PROBE
    try:
        check.rollback.PROBE = original.replace('sub i64 %args, 1', 'sub i64 %args, 3').replace(
            '@subject(i32 1, ptr %argv)', '@subject(i32 3, ptr %argv)')
        program = check.rollback.compile_probe(probe, probe, sanitize, ir)
    finally:
        check.rollback.PROBE = original

    for test, value in [('read', OWNED), ('cycle', CYCLE), ('float', b'{}')]:
        normal = check.run([program, test, value])
        total, live = struct.unpack('<qq', normal.stderr)
        assert normal.stdout == check.run([reference, family, test, value]).stdout and total > 0 and live == 0
        preserved = 0
        for ordinal in range(1, total+1):
            denied = check.run([program, test, value]+['x']*ordinal, check=False)
            assert denied.returncode == 1 and denied.stderr[:-16] == b'allocation_failed\n', (test, ordinal, denied)
            calls, live = struct.unpack('<qq', denied.stderr[-16:])
            assert calls >= ordinal and live == 0 and denied.stdout in (b'', PRIOR), (test, ordinal, denied)
            preserved += denied.stdout == PRIOR
        assert preserved > 0
        print(f'{family} {test}: {total} denials, {preserved} preserved the previous output in finally, zero live blocks',
              flush=True)


def qualify(preview, work, sdk, archive, provider, sanitize, app, denies):
    reference = work/'boxed-encode-reference'
    check.run(['clang++-18', '-O0', '-std=c++23', '-stdlib=libc++', '-I', preview/'runtime/generated/public',
               check.ROOT/'encode_reference.cpp', preview/'build/clang/libscpp_json.a',
               preview/'build/clang/libscpp_runtime.a', '-o', reference])
    definition = (check.ROOT/'encode_client.phs.in').read_text()
    for family, decoder in [('mixed', 'json_decode_mixed'), ('dynamic', 'json_decode')]:
        fixture = definition.replace('FAMILY', family).replace('DECODE', decoder)
        project = app(work, f'encode-{family}', fixture, general=True)
        (project/'relay.phs').write_text(f'function encode_input({family} $value): result<string> {{ return json_encode($value); }}\n')
        manifest_file = project/'module.json'
        manifest = json.loads(manifest_file.read_text())
        manifest_file.write_text(json.dumps({**manifest, 'sources': ['main.phs', 'relay.phs']}))
        for mode in ('debug', 'release'):
            runtime = executable(sdk, project, mode)
            for test, value in CASES:
                expected = check.run([reference, family, test, value])
                actual = check.run([runtime, test, value])
                assert (actual.stdout, actual.stderr) == (expected.stdout, expected.stderr), (family, test, value, actual, expected)
            print(f'{family} compact encoding: {len(CASES)} native-matched {mode} cases', flush=True)
        audit(work, project, archive, provider, sanitize, reference, family)

    ordinary = app(work, 'ordinary-php-boxed-encoder', '$value dynamic=null; echo json_encode($value);')
    assert check.run([executable(sdk, ordinary, 'debug')]).stdout == b'null'
    assert check.run([reference, 'mixed', 'keyed-history', '{}']).stdout == b'{"0":90}'
    assert check.run([reference, 'mixed', 'keyed-history-alias', '{}']).stdout == b'[90]|{"0":90}'
    assert check.run([reference, 'dynamic', 'keyed-history-alias', '{}']).stdout == b'{"0":90}|{"0":90}'
    denies(sdk, app(work, 'ordinary-remove-gap', HISTORY), b'unknown method remove on mixed')
    denies(sdk, app(work, 'encode-without-json', '$value dynamic=null; echo json_encode($value);', {}), b'Unknown function: json_encode')
    denies(sdk, app(work, 'encoder-export-internal', r'$value dynamic=null; json_boxed_dynamic\encode($value);'),
           br'Unknown function: json_boxed_dynamic\encode')
    denies(sdk, app(work, 'encoder-identity-internal', '$value dynamic=[]; json_boxed_identity_dynamic($value);'),
           b'Unknown function: json_boxed_identity_dynamic')

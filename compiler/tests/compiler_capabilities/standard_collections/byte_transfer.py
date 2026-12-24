"""Checked byte transfers in a host-authorized test unit, against installed SDKs.

Run from the root with the same WORK as fields.py. --append-only selects
checkpoint 1. --sanitize additionally relinks against WORK/san.
"""
import json
from pathlib import Path
import re
import sys
import tempfile

from run import CHECK, FLAGS, TARGETS, TESTS, run


def rejected(snapshot):
    append = '__scpp_append_bytes($b,$s,0,0);'
    owner = 'named dense byte buffer'
    suspended = 'synchronous immediate byte transfer'
    self_copy = '__scpp_append_bytes($b,$b,0,0);'
    yield False, 'Unknown function', '$b buffer<byte>; ' + self_copy + ' return 0;'
    for kind in ('int', 'string', 'bool'):
        yield True, owner, f'$b buffer<{kind}>; ' + self_copy + ' return 0;'
    yield True, 'read-only reference', 'function denied(const buffer<byte> &$b,const string &$s):void {' + append + '} return 0;'
    yield True, owner, 'function denied(string &$s):void {$b buffer<byte>;' + append + '} return 0;'
    yield True, suspended, 'async function denied():int {$b buffer<byte>;' + self_copy + 'return 0;} return 0;'
    if snapshot:
        yield False, 'Unknown function', '$b buffer<byte>; echo __scpp_string($b,0,0); return 0;'
        yield True, owner, '$b buffer<int>; echo __scpp_string($b,0,0); return 0;'
        yield True, owner, 'echo __scpp_string("temporary",0,1); return 0;'
        yield True, suspended, 'async function denied():string {$b buffer<byte>; return __scpp_string($b,0,0);} return 0;'


def check(binary, snapshot):
    for argc in range(1, 12 if snapshot else 7):
        result = run(binary, *(['x'] * (argc - 1)), status=0 if argc == 1 else 1)
        expected = ('68' if 2 <= argc <= 6 else '', '' if argc == 1 else 'sequence_index_out_of_range\n')
        assert (result.stdout, result.stderr) == expected, (binary, argc, result.stdout, result.stderr)


def emit(sdk, mode, out, snapshot):
    app = out / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'])))
    source = (TESTS / 'byte_transfer.phs').read_bytes()
    if snapshot:
        source = source.replace(b'    // SNAPSHOTS', (TESTS / 'byte_snapshot.phs').read_bytes())
    (out / 'positive.phs').write_bytes(source)
    (out / 'rejections.json').write_text(json.dumps(list(rejected(snapshot))))
    run('php', TESTS / 'byte_transfer.php', sdk, app, out, mode)


def link(sdk, mode, out, snapshot, sanitize):
    pin = sdk / (sdk / 'current').read_text().strip()
    sources = sorted(out.glob('unit*.cpp' if mode == 'cpp' else 'unit*.ll'))
    assert sources
    if mode == 'llvm' and sanitize:
        for unit in sources:
            unit.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2',
                                   unit.read_text(), flags=re.M))
    if snapshot:
        sources.extend((TESTS / 'byte_snapshot.cpp', '-Wl,--wrap=_Znwm'))
    libs = [pin / 'provider.a', *pin.glob('collections/*/*.a'), *pin.glob('runtime-fields/*/*.a')]
    if mode == 'llvm':
        libs.extend([pin / 'libscpp_llvm_support.a', pin / 'independent.a'])
    binary = out / ('checked' if sanitize else 'plain')
    run('clang++', *FLAGS, *(CHECK if sanitize else []), '-Wno-override-module', '-I', pin,
        *sources, '-Wl,--start-group', *libs, '-Wl,--end-group', '-o', binary)
    check(binary, snapshot)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    snapshot = '--append-only' not in sys.argv
    trial = Path(tempfile.mkdtemp(prefix='byte-transfer-', dir=work))
    print(trial, flush=True)
    for provider in TARGETS:
        sdk = work / ('sdk-' + provider)
        for mode in TARGETS:
            out = trial / (provider + '-' + mode)
            emit(sdk, mode, out, snapshot)
            link(sdk, mode, out, snapshot, False)
            if '--sanitize' in sys.argv:
                link(work / 'san' / sdk.name, mode, out, snapshot, True)
            print(out.name, 'append and snapshot' if snapshot else 'append', 'passed', flush=True)

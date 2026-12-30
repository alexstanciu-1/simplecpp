"""Qualify reuse of disjoint descriptor scratch through the installed Wide launcher."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rollback
from installed_generic_exports import run, write_manifest
from support_composition import MATRIX


ORIGINAL = 'combined/readCompare/string,string,uint32'
PASSED = b'armed|end|true|1|1|'
SHORT = b'armed|end|false|1|1|'
PRIOR = b'armed|end|true|1|1|'


def original_project(work):
    app = work / 'original'
    app.mkdir()
    inventory = run(['php', MATRIX, '--inventory'])
    cases = (json.loads(row) for row in inventory.splitlines())
    item = next(case for case in cases if case['kind'] == 'case'
                and case['suite'] + '/' + case['id'] == ORIGINAL)
    source = item['source'].encode()
    assert hashlib.sha256(source).hexdigest() == item['sha256']
    (app / 'main.phs').write_bytes(source)
    (app / 'module.json').write_text(item['manifest'])
    return app


def project(work, name):
    app = work / name
    app.mkdir()
    shutil.copyfile(HERE / (name + '.phs'), app / 'main.phs')
    write_manifest(app, name, 'main.phs', {})
    return app


def application_ir(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    return (generated / receipt['sources'][receipt['entry']]).read_text()


def probe_ir(entry):
    definition = re.search(r'^define i64 @fn_g\.[^\n]*_member_5_probe\([^\n]*\{\n(.*?)^\}', entry, re.M | re.S)
    assert definition is not None, 'Expected one shared probe definition'
    return definition[1]


def reused_backing(ir):
    aliases = re.findall(r'^  (%s\d+) = getelementptr i8, ptr (%scratch\.s\d+), i64 0$', ir, re.M)
    assert len(aliases) == 2 and aliases[0][1] == aliases[1][1], ir
    key, compared = (place for place, _ in aliases)
    key_retirement = list(re.finditer(r'call void %drop\.[^\n]*\(ptr [^\n]*' + re.escape(key) + r'[,)]', ir))
    value_acquisition = re.search(r'call i1 %op\.[^\n]*\(ptr [^\n]*' + re.escape(compared) + r',', ir)
    assert value_acquisition is not None and len(key_retirement) >= 2 and key_retirement[-1].end() < value_acquisition.start(), ir
    # The unequal left operand jumps past the second equality operation.
    right = re.search(r'br i1 [^\n]+, label %(rhs\d+), label %false\d+\n\1:\n[^\n]*call i64 %eq1', ir)
    assert right is not None, ir

    fixed_slots = re.findall(r' = alloca (?:i8, i64 24|\[24 x i8\]), align 8', ir)
    assert len(fixed_slots) == 3, ir
    assert not re.search(r' = alloca i8, i64 %', ir), ir


def check_bounds(sdk, app, mode, work, entry):
    script = HERE.parent / 'composition_plan.php'
    plan = json.loads(run(['php', script, sdk, app, work / (mode + '-plan'), mode]))['plans']['Duo::probe']
    assert plan['scratch_places'] == 5 and plan['scratch_limits'] == {'0': 1952}, plan
    call = r'call i64 @' + re.escape(plan['symbol']) + r'\(ptr @physical.string, ptr @physical.string,'
    assert re.search(call, entry), 'The actual caller must supply the verified text descriptor to both binders'
    descriptor = re.search(r'^@physical\.string = private constant %physical \{i64 (\d+), i64 (\d+),', entry, re.M)
    assert descriptor is not None and descriptor.groups() == ('24', '8'), descriptor


def counted(app, mode, work):
    environment = dict(os.environ)
    environment.setdefault('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')
    for argument, expected in ((None, PASSED), ('short', SHORT)):
        probe = work / (mode + '-allocator-' + (argument or 'long'))
        probe.mkdir()
        (probe / 'gen').symlink_to(app / '.scpp' / mode / 'compiler/generated')
        executable = rollback.compile_probe(probe, probe, True, subject_argument=argument)
        total, stdout = rollback.run(executable, 0, environment)
        assert stdout == expected, stdout
        denials = [rollback.run(executable, ordinal, environment)[1] for ordinal in range(1, total + 1)]
        assert set(denials) == {b'', PRIOR}, denials
        after_activation = denials.count(PRIOR)
        assert denials == [b''] * (total - after_activation) + [PRIOR] * after_activation, denials
        print(f'{mode} {argument or "long"} passed {total} denials, including {after_activation} after caller activation.')


def verify(sdk, work):
    launcher = sdk / 'scpp'
    work.mkdir(parents=True)
    original = original_project(work)
    short = project(work, 'short')
    overlap = project(work, 'overlap')
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        def build(app):
            return Path(run([launcher, 'build', app, *flags]).decode().strip())

        assert run([build(original)]) == b''
        entry = application_ir(original, mode)
        reused_backing(probe_ir(entry))
        check_bounds(sdk, original, mode, work, entry)
        executable = build(short)
        assert run([executable]) == PASSED
        assert run([executable, 'short']) == SHORT
        reused_backing(probe_ir(application_ir(short, mode)))
        counted(short, mode, work)
        assert run([build(overlap)]) == b'true'
        ir = probe_ir(application_ir(overlap, mode))
        places = re.findall(r'(%s\d+) = alloca \[24 x i8\], align 8', ir)
        assert '%scratch.' not in ir and len(places) == 2, ir
        assert re.search(r'call i64 @fn_g\.[^\n]*compare\(ptr %d0, ptr %eq0, ptr '
                         + re.escape(places[0]) + ', ptr ' + re.escape(places[1]) + ',', ir), ir


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())

"""RT3.6 builder operations. Use the same published SDKs and scratch directory as fields.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/builders.py WORK --sanitize --libcxxabi-workaround

Use --reference-only for the native baseline. The native nested-copy injection
remains in core_fields/run.sh. Installed rollback uses the physical allocation
probe with ASan, UBSan and leak checking in every provider/consumer pair.
"""
import json
from pathlib import Path
import sys
import tempfile

from fields import clients, field_imports, observe
from run import FLAGS, ROOT, TARGETS, run

HERE = Path(__file__).resolve().parent
SOURCE = (HERE / 'builders.phs').read_text()
PREFIX = 'a string beyond inline capacity'
ROLES = [
    f'general:func:{kind}_{op}'
    for kind, specific in [('text_builder', 'reserve_bytes capacity_bytes take_string'),
                           ('string_parts_builder', 'reserve capacity count')]
    for op in ('create append_string append_int append_bool byte_len to_string clear ' + specific).split()
]
REJECTED = [
    ('function invalid(const text_builder &$b):void {text_builder_clear($b);}', 'read-only reference'),
    ('string_parts_builder_clear(string_parts_builder_create());', 'stable variable storage'),
    ('$b=text_builder_create(); echo $b->bytes;', 'Member reads are not supported'),
    ('$p string_parts_builder; echo $p->parts;', 'Member reads are not supported'),
    ('$p ?text_builder=null;', 'Unavailable runtime specialization'),
    ('$p ?string_parts_builder=null;', 'Unavailable runtime specialization'),
]


def check(program, prefix=PREFIX, instrumented=False):
    expected = (prefix + '\0éfalse-9223372036854775808true').encode()
    got = observe(program, 'ok')
    assert got == (0, expected + b'|' + expected, b''), (program, got)
    for case, message in [('parts', b'negative string parts reserve'), ('text', b'negative text builder reserve')]:
        got = observe(program, case, host_exception=instrumented)
        assert got == (1, b'T\0P', message + b'\n'), (program, got)
    if instrumented:
        got = observe(program, 'take')
        assert got == (0, b'retry', b''), (program, got)
        got = observe(program, 'rollback')
        assert got == (0, b'rollback', b''), (program, got)


def baseline(trial):
    app = trial / 'app'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'])))
    (app / 'main.phs').write_text(SOURCE)
    config = trial / 'native.json'
    config.write_text(json.dumps(dict(cxx='clang++', runtime_provider='native-reference',
                                      flags=[*FLAGS, '-I', str(ROOT / 'runtime/generated/public')],
                                      cache=str(trial / 'cache'))))
    for target in TARGETS:
        out = trial / ('reference-' + target)
        run('php', 'compiler/main.php', 'build', app, ROOT / 'build/clang/native-layout/facts.json',
            out / 'gen', out / 'bin', config, '--ir-' + target)
        check(out / 'bin/program')
        print(target, 'builder native reference passed', flush=True)


def main():
    trial = Path(tempfile.mkdtemp(prefix='builders-', dir=Path(sys.argv[1]).resolve()))
    print('Builder trial', trial, flush=True)
    baseline(trial)
    if '--reference-only' in sys.argv:
        return
    for client, sanitized in clients(trial.parent, trial):
        out, _, paths = client.build('builders', SOURCE)
        check(out / 'bin/program')
        profile = json.loads((client.pkg / 'interface.json').read_text())['collections']
        _, _, symbols = field_imports(client.pkg, profile, out, ROLES)
        assert len(symbols) == 20, symbols
        if client.target == 'llvm':
            assert not list((out / 'gen').rglob('*.cpp'))
        if sanitized:
            program = client.instrument(out, paths, sanitized,
                                        extra_sources=(HERE / 'builders_probe.cpp', '-Wl,--wrap=_Znwm'))
            check(program, instrumented=True)
        _, report, _ = client.build('builders', SOURCE)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        edited = PREFIX + ' after the edit'
        for label in ('builders', 'fresh'):
            changed, _, _ = client.build(label, SOURCE.replace(PREFIX, edited))
            check(changed / 'bin/program', edited)
        for source, diagnostic in REJECTED:
            client.build('builders', source + ' return 0;', error=diagnostic)
        restored, _, _ = client.build('builders', SOURCE)
        check(restored / 'bin/program')
        print(client.name, len(symbols), 'builder bindings, reserve failures, edits and recovery passed',
              'including sanitized rollback' if sanitized else '', flush=True)


if __name__ == '__main__':
    main()

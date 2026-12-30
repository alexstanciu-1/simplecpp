"""Private C++ partitions, stable object membership and restart-safe promotion."""
import argparse
from hashlib import sha256
import json
from pathlib import Path
import tempfile

from extends_native import source_edit
from native_build_client import host, run

ROOT = Path(__file__).resolve().parents[2]


def check(work, native):
    app, bundle, build = (work / name for name in ('app', 'generated', 'native'))
    app.mkdir()
    (app / 'module.json').write_text('{}')
    main = app / 'main.phs'
    main_text = r'if (\Billing\extra0() !== 1) { return 99; } return \Billing\price0();'
    source_edit(main, main_text)
    source = app / 'prices.phs'
    scope = 'namespace Billing; '
    helpers = 'function extra0():int {return extra1();} ' + ' '.join(
        f'function extra{i}():int {{return {i};}}' for i in range(1, 4))
    original = scope + helpers + ' ' + '\n'.join(
        f'function price{i}(): int {{ echo "{chr(65+i)*35000}"; return 5; }}' for i in range(4))
    source_edit(source, original)
    facts = ROOT / 'build/clang/native-layout/facts.json'
    config = dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++', '-O2',
                                       '-I', str(ROOT/'runtime/generated/public')])
    cfg = work / 'toolchain.json'
    cfg.write_text(json.dumps(config))
    command = ['php', ROOT/'compiler/main.php', 'project', app, facts, bundle]
    if native:
        command = [*command[:2], 'build', *command[3:], build, cfg]
    command.append('--ir-cpp')
    request = dict(action='incremental', cwd=str(work), app=str(app), bundle=str(bundle), native=str(build),
                   facts=str(facts), runtime=None, config=config)

    def publish(resident=None):
        if resident is None:
            result = run(command)
            assert result.returncode == 0, (result.stderr, result.stdout)
        else:
            report = resident(request)
            assert 'error' not in report, report
            result = report['result']['native']
            assert result['exit_code'] == 0, result
        return json.loads((bundle/'manifest.json').read_text())

    def plan(manifest):
        return next(v for k, v in manifest['partitions'].items() if k.endswith('/prices.phs'))

    def stamps():
        return {p.name: p.stat().st_mtime_ns for p in build.glob('*.o')}

    def changed(before):
        return {name for name, timestamp in stamps().items() if before.get(name) != timestamp}

    def object_name(unit):
        return 'unit-' + sha256(str(bundle / unit).encode()).hexdigest() + '.o'

    def executes(value, output=b'A'*35000):
        if native:
            result = run([build/'program'])
            assert (result.returncode, result.stdout.encode(), result.stderr) == (value, output, ''), result

    def promotion(resident=None):
        source_edit(source, original.replace('return 5;', 'return 6;', 1))
        manifest = publish(resident)
        first = plan(manifest)
        assert len(set(first['groups'].values())) == 4 and len(first['files']) == 4
        parts = {p for p in first['files'] if p.endswith('.cpp')}
        primary = next(v for k, v in manifest['sources'].items() if k.endswith('/prices.phs'))
        parts.add(primary)
        assert parts <= set(manifest['translation_units'])
        assert all((bundle/part).is_file() for part in first['files'])
        executes(6)
        return first, {object_name(part) for part in parts}

    assert set(plan(publish())) == {'digest'}
    executes(5)
    repeat_text = original.replace('return 5;', '$price int = 7; return $price;', 1)
    if native:
        with host(allow_error=True) as resident:
            first, part_objects = promotion(resident)
            pch, = build.glob('*.pch')
            timestamp = pch.stat().st_mtime_ns
            before = stamps()
            source_edit(source, repeat_text)
            assert plan(publish(resident)) == first
            edited, = changed(before)
            assert edited in part_objects and pch.stat().st_mtime_ns == timestamp
            executes(7)
            before = stamps()
            assert plan(publish(resident)) == first and not changed(before)
            assert pch.stat().st_mtime_ns == timestamp
            # Rejected source preserves the published bundle and last executable until recovery.
            snapshot = (bundle/'manifest.json').read_bytes()
            binary = (build/'program').read_bytes()
            source_edit(source, scope + 'function price0(): int { return unknown_symbol(); }')
            assert 'unknown_symbol' in resident(request)['error']
            assert (bundle/'manifest.json').read_bytes() == snapshot
            assert (build/'program').read_bytes() == binary and not changed(before)
            executes(7)
            source_edit(source, repeat_text)
            assert plan(publish(resident)) == first and not changed(before)
        # Reopen through the on-disk project path and then a new resident compiler.
        assert plan(publish()) == first and not changed(before)
        with host() as restarted:
            source_edit(source, original.replace('return 5;', 'return 8;', 1))
            assert plan(publish(restarted)) == first and changed(before) == {edited}
            assert pch.stat().st_mtime_ns == timestamp
            executes(8)
        before = stamps()
        assert plan(publish()) == first and not changed(before)
        header = bundle / first['header']
        preamble = header.read_text()
        header.write_text(preamble + '\n#error broken_private_preamble\n')
        failure = run(['ninja', '-C', build])
        assert failure.returncode != 0 and 'broken_private_preamble' in failure.stdout, failure
        assert not changed(before)
        executes(8)
        # A changed preamble invalidates every consumer through standalone Ninja.
        header.write_text(preamble + '\n// Changed declaration surface.\n')
        assert run(['ninja', '-C', build]).returncode == 0
        assert pch.stat().st_mtime_ns != timestamp and changed(before) == part_objects
        executes(8)
    else:
        first, _ = promotion()
        source_edit(source, repeat_text)
        assert plan(publish()) == first

    # Both direct throws and separately constructed exceptions keep line-only edits in the line table.
    source_edit(main, r'try { \Billing\price3(); } catch (Exception $e) { echo $e->get_message(); return $e->get_line(); }')
    tail = r'throw new Exception("X\0L123\0Y");'
    throwing = original.rsplit('return 5;', 1)[0] + tail + ' }'
    variants = [throwing]
    if native:
        variants.append(throwing.replace(tail, r'$error = new Exception("X\0L123\0Y"); throw $error;'))
    for variant in variants:
        source_edit(source, variant)
        metadata = plan(publish())['locations']
        artifacts = {p: p.read_bytes() for p in (bundle/'units').rglob('*') if p.is_file()}
        def shift_line(prefix, resident=None):
            before = stamps()
            if native:
                timestamp = pch.stat().st_mtime_ns
            source_edit(source, prefix + variant)
            assert plan(publish(resident))['locations'] == metadata
            if native:
                assert changed(before) == {object_name(metadata)}
                assert pch.stat().st_mtime_ns == timestamp
                executes(4 + len(prefix), b'D'*35000 + b'X\0L123\0Y')
            assert all(p.read_bytes() == text for p, text in artifacts.items() if p != bundle/metadata)

        if native:
            with host() as resident:
                before = stamps()
                assert plan(publish(resident))['locations'] == metadata and not changed(before)
                shift_line('\n\n', resident)
        else:
            shift_line('\n\n')
        shift_line('')
    source_edit(main, r'return \Billing\price0();')
    source_edit(source, scope + 'function price0(): int { return 9; }')
    small = publish()
    assert not (bundle/metadata).exists()
    assert 'partitions' not in small and not any((bundle/f).exists() for f in first['files'])
    executes(9, b'')
    if not native:
        # A cold unit above the higher threshold splits on the first publication.
        source_edit(source, original.replace('A'*35000, 'A'*165000))
        assert len(set(plan(publish())['groups'].values())) == 4

    print('Private split, line table and withdrawal passed' + (' with resident and native rebuilds' if native else ''))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--native', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as tmp:
        check(Path(tmp), args.native)

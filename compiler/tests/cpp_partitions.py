"""Private C++ partitions, stable object membership and restart-safe promotion."""
import argparse
import json
import os
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def check(work, native):
    app, bundle, build = [work / name for name in ('app', 'generated', 'native')]
    app.mkdir()
    (app / 'module.json').write_text('{}')
    main = app / 'main.phs'
    main.write_text(r'return \Billing\price0();')
    source = app / 'prices.phs'
    scope = 'namespace Billing; '
    helpers = ' '.join(f'function extra{i}():int {{return {i};}}' for i in range(4))
    original = scope + helpers + ' ' + '\n'.join('function price%d(): int { echo "%s"; return 5; }' % (i, chr(65+i)*35000)
                         for i in range(4))
    source.write_text(original)
    facts = ROOT / 'build/clang/native-layout/facts.json'
    cfg = work / 'toolchain.json'
    cfg.write_text(json.dumps(dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++', '-O2',
                                                         '-I', str(ROOT/'runtime/generated/public')])))
    command = ['php', ROOT/'compiler/main.php', 'project', app, facts, bundle]
    if native:
        command = [*command[:2], 'build', *command[3:], build, cfg]

    def publish():
        p = subprocess.run(command, capture_output=True, text=True, env=dict(os.environ, XDEBUG_MODE='off'))
        assert p.returncode == 0, (p.stderr, p.stdout[-3000:])
        return json.loads((bundle/'manifest.json').read_text())

    def plan(manifest):
        return next(v for k, v in manifest['partitions'].items() if k.endswith('/prices.phs'))

    def stamps():
        return {p.name: p.stat().st_mtime_ns for p in build.glob('*.o')}

    def executes(value):
        if native:
            p = subprocess.run([build/'program'], capture_output=True)
            assert (p.returncode, p.stdout) == (value, b'A'*35000)

    assert set(plan(publish())) == {'digest'}
    executes(5)
    source.write_text(original.replace('return 5;', 'return 6;', 1))
    first = plan(publish())
    assert len(set(first['groups'].values())) == 4 and len(first['files']) == 4
    for part in first['files']:
        if part.endswith('.cpp'):
            assert (bundle/part).read_text().count('namespace Billing {') == 1
    executes(6)
    if native:
        pch, = build.glob('*.pch')
        timestamp = pch.stat().st_mtime_ns
    prev = stamps()
    source.write_text(original.replace('return 5;', '$price int = 7; return $price;', 1))
    repeat = plan(publish())
    assert first == repeat
    executes(7)
    if native:
        assert sum(prev[name] != stamp for name, stamp in stamps().items()) == 1
        assert pch.stat().st_mtime_ns == timestamp
    prev = stamps()
    assert plan(publish()) == first and stamps() == prev
    if native:
        # Standalone Ninja must follow the PCH depfile and rebuild all four consumers.
        header = bundle / first['header']
        header.write_text(header.read_text() + '\n// Changed declaration surface.\n')
        subprocess.run(['ninja', '-C', build], check=True, stdout=subprocess.DEVNULL)
        assert pch.stat().st_mtime_ns != timestamp
        assert sum(prev[name] != stamp for name, stamp in stamps().items()) == 4
        executes(7)
        source.write_text(scope + 'function price0(): int { return unknown_symbol(); }')
        failed = subprocess.run(command, capture_output=True)
        assert failed.returncode != 0
        executes(7)
    # A line-only edit in a promoted unit changes the diagnostic table alone.
    main.write_text(r'try { \Billing\price3(); } catch (Exception $e) { echo $e->get_message(); return $e->get_line(); }')
    throwing = original.rsplit('return 5;', 1)[0] + r'throw new Exception("X\0L123\0Y"); }'
    source.write_text(throwing)
    metadata = plan(publish())['locations']
    previous = {p: p.read_bytes() for p in (artifact for artifact in (bundle/'units').rglob('*') if artifact.is_file())}
    shifted = False
    for prefix in ('', '\n\n', ''):
        prev = stamps()
        source.write_text(prefix + throwing)
        publish()
        if native:
            result = subprocess.run([build/'program'], capture_output=True)
            assert result.returncode == 4 + len(prefix)
            assert result.stdout == b'D'*35000 + b'X\0L123\0Y'
            if prefix or shifted:
                updated = {name for name, stamp in stamps().items() if prev[name] != stamp}
                assert len(updated) == 1
        assert all(p.read_bytes() == text for p, text in previous.items() if p != bundle/metadata)
        shifted = bool(prefix)
    main.write_text(r'return \Billing\price0();')
    # Retire the promoted parts and header when the source becomes small again.
    source.write_text(scope + 'function price0(): int { return 9; }')
    small = publish()
    assert not (bundle/metadata).exists()
    assert 'partitions' not in small and not any((bundle/f).exists() for f in first['files'])
    if native:
        p = subprocess.run([build/'program'], capture_output=True)
        assert (p.returncode, p.stdout) == (9, b'')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--native', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as tmp:
        check(Path(tmp), args.native)

"""Boxed snapshots of application vectors; an authored destructor observes native element copies."""
import json
from pathlib import Path
import subprocess
import tempfile

from app_namespace_native import artifacts, invoke, service, write_build
from extends_native import source_edit


with tempfile.TemporaryDirectory(prefix='record-vector-export-') as folder:
    root = Path(folder)
    app, out = root/'app', root/'out'
    app.mkdir()
    (app/'module.json').write_text('{"entry":"main.phs"}')
    point = app/'point.phs'
    fixture = Path(__file__).parent / 'fixtures/lowered_ir/boxed_record_vectors'
    schema = (fixture/'point.phs').read_text()
    source_edit(point, schema)
    source_edit(app/'packet.phs', (fixture/'packet.phs').read_text())
    main = app/'main.phs'
    code = (fixture/'main.phs').read_text()
    source_edit(main, code)
    proc = service(app, out)
    try:
        result = invoke(proc)
        assert 'error' not in result, result
        baseline = artifacts(out)
        manifest = json.loads((out/'manifest.json').read_text())
        assert not any('scpp_json' in lib for lib in manifest['link_inputs'])
        build = root/'native'
        build.mkdir()
        units = [out/u for u in manifest['translation_units']]
        subprocess.run(write_build(build, units), cwd=build, check=True)
        run = subprocess.run([build/'program'], capture_output=True)
        assert run.returncode == 8 and not run.stderr, run
        assert b'<>[2D2]' in run.stdout, run.stdout
        assert run.stdout.count(b'!') == 2 and b'|0000:24524524524577|' in run.stdout, run.stdout

        invalid = schema.replace('public int $x;', 'public int $x; public hash<int,int> $bad;')
        source_edit(point, invalid)
        result = invoke(proc)
        assert 'Point::$bad' in result.get('error', ''), result
        source_edit(point, schema)
        assert 'error' not in invoke(proc) and artifacts(out) == baseline

        # With only the field cast present, its own dependency must invalidate on a leaf edit.
        source_edit(main, 'function snapshot(Packet $p):dynamic { return (dynamic)$p; } return 0;')
        assert 'error' not in invoke(proc)
        field_baseline = artifacts(out)
        source_edit(point, invalid)
        error = invoke(proc).get('error', '')
        assert 'Packet::$points -> Point::$bad' in error, error
        source_edit(point, schema)
        assert 'error' not in invoke(proc) and artifacts(out) == field_baseline
        source_edit(main, code)
        assert 'error' not in invoke(proc) and artifacts(out) == baseline
    finally:
        proc.stdin.close()
        proc.wait()
    fresh = root/'fresh'
    proc = service(app, fresh)
    try:
        assert 'error' not in invoke(proc) and artifacts(fresh) == baseline
    finally:
        proc.stdin.close()
        proc.wait()

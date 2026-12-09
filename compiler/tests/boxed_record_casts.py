"""Field-derived record exports through the resident compiler and native application runtime."""
import json
from pathlib import Path
import subprocess
import tempfile

from app_namespace_native import artifacts, invoke, service, write_build
from extends_native import source_edit


with tempfile.TemporaryDirectory(prefix='boxed-record-casts-') as folder:
    root = Path(folder)
    app, out = root/'app', root/'out'
    app.mkdir()
    fixture = Path(__file__).parent / 'fixtures/lowered_ir/boxed_record_casts'
    for source in fixture.iterdir():
        source_edit(app/source.name, source.read_text())
    record, child, main = (app/name for name in ('packet.phs', 'point.phs', 'main.phs'))
    schema, point, program = (path.read_text() for path in (record, child, main))
    proc = service(app, out)
    try:
        result = invoke(proc)
        assert 'error' not in result, result
        baseline = artifacts(out)
        code = b'\n'.join(baseline.values())
        assert b'scpp_escape_json_encode' not in code and b'scpp/json/' not in code
        build = root/'native'
        build.mkdir()
        manifest = json.loads((out/'manifest.json').read_text())
        assert all('scpp_json' not in lib for lib in manifest['link_inputs'])
        units = [out/u for u in manifest['translation_units']]
        subprocess.run(write_build(build, units), cwd=build, check=True)
        run = subprocess.run([build/'program'], capture_output=True)
        one = b'left|version|data|right|label|tags|x|samples|459893old27long text beyond inline string capacityz'
        assert (run.returncode, run.stdout, run.stderr) == (8, b'ABC!!'+one*2+b'04', b''), run

        source_edit(child, point.replace('public int $x;', 'public int $x; public hash<int,int> $lookup;'))
        error = invoke(proc).get('error', '')
        assert 'Packet::$left -> Point::$lookup' in error, error
        source_edit(child, point)
        assert 'error' not in invoke(proc) and artifacts(out) == baseline
        source_edit(record, schema.replace('public string $label;', 'public string $label; public hash<int,int> $lookup;'))
        error = invoke(proc).get('error', '')
        assert 'Cannot export Packet::$lookup' in error, error
        source_edit(record, schema)
        assert 'error' not in invoke(proc) and artifacts(out) == baseline
        for bad in ('$bad mixed = $p;', '$bad dynamic = ["value" => $p];'):
            source_edit(main, program.replace('return 8;', bad+'return 8;'))
            result = invoke(proc)
            assert 'Unsupported boxing' in result.get('error', ''), result
        source_edit(main, program)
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

"""Restart after editing an enum lookup table and execute with unchanged caller objects."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work / 'desk'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    (app / 'api.phs').write_text('function lookup(string $key):string {'
                                 '$value=enum_try_from_value(Code::class,$key);return $value?->name ?? "missing";}')
    (app / 'ticket.phs').write_text('struct Ticket {public Code $initial=Code::First;}')
    (app / 'main.phs').write_text('$t Ticket;echo lookup("a"),lookup("b"),":",enum_value($t->initial);return 0;')
    cache = {}
    objects = {}
    for first, case, changed, expected in [
        ('a', '', {'codes', 'api', 'ticket', 'main'}, b'Firstmissing:a'),
        ('a', 'case Next="b";', {'api'}, b'FirstNext:a'),
        ('a', 'case Renamed="b";', {'api'}, b'FirstRenamed:a'),
        ('a', '', {'api'}, b'Firstmissing:a'),
        (r'x\0y', '', {'api', 'ticket'}, b'missingmissing:x\0y'),
        (r'x\0y', '', set(), b'missingmissing:x\0y'),
    ]:
        (app / 'codes.phs').write_text('enum Code:string {case First="'+first+'";' + case + '}')
        cli = [php, compiler / 'main.php', 'llvm', 'project', app, facts]
        modules = json.loads(subprocess.check_output([*cli, work / 'ir']))['modules']
        rebuilt = set()
        with tempfile.TemporaryDirectory(dir=work) as fresh:
            oracle = json.loads(subprocess.check_output([*cli, fresh]))['modules']
            for source, filename in modules.items():
                unit = Path(source).stem
                ir = Path(filename).read_bytes()
                assert ir == Path(oracle[source]).read_bytes(), source
                if cache.get(unit) == ir:
                    continue
                cache[unit] = ir
                objects[unit] = work / (unit + '.o')
                subprocess.run([clang, '-w', '-c', filename, '-o', objects[unit]], check=True)
                rebuilt.add(unit)
        assert rebuilt == changed, (case, rebuilt, changed)
        exe = work / 'desk-run'
        if rebuilt:
            subprocess.run([clang, '-stdlib=libc++', *objects.values(), archive, '-o', exe], check=True)
        run = subprocess.run([exe], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run

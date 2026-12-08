"""Exercise scanner moves, live copies, unstable byte storage and checked reads on all paths."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
NATIVE = ROOT / 'compiler/05_backend/emit_llvm/native'


def verify(mode, source, work):
    out = work / mode
    subprocess.run(['php', ROOT / 'compiler/tools/lowered_ir.php', mode, source, out],
                   check=True, stdout=subprocess.DEVNULL)
    units = sorted(out.rglob('*.ll' if mode == 'llvm' else '*.cpp'))
    if mode == 'llvm':
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        for name, views in [('scan', 1), ('live', 1), ('mutated', 0), ('outside', 1), ('negative', 1)]:
            code = (out / (name + '.ll')).read_text()
            assert code.count('call ptr @scpp_string_data(') == views, name
            assert ('@scpp_byte_bounds_failure() cold noreturn' in code) == bool(views), name
            assert ('@scpp_string_at(' in code) == (views == 0), name
        units.extend(NATIVE / name for name in ('entry.cpp', 'packs.cpp', 'cleanup.cpp'))
    if mode == 'cpp':
        for name, views in [('scan', 1), ('live', 1), ('mutated', 0), ('outside', 1)]:
            code = (out / (name + '.cpp')).read_text()
            assert code.count('.checked_bytes()') == views, name
    exe = out / 'scanner'
    subprocess.run(['clang++-18', '-std=c++23', '-O1', '-stdlib=libc++', '-I',
                    ROOT / 'runtime/generated/public', *units, ROOT / 'build/clang/libscpp_runtime.a',
                    '-o', exe], check=True)
    for args, expected in [([], (0, b'2|1|62|3|0|Unsupported token', b'')),
                           (['bounds'], (1, b'', b'sequence_index_out_of_range\n')),
                           (['negative', 'index'], (1, b'', b'sequence_index_out_of_range\n'))]:
        r = subprocess.run([exe, *args], capture_output=True)
        assert (r.returncode, r.stdout, r.stderr) == expected, (mode, r)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as scratch:
        work = Path(scratch)
        app = work / 'app'
        app.mkdir()
        scanner = (ROOT / 'specs/planning/benchmarks/tokenizer/scanner.phs').read_text()
        records, tail = scanner.split('function scan(', 1)
        (app / 'records.phs').write_text(records)
        body = 'function scan(' + tail
        variants = {
            'scan': body,
            'live': body.replace('$out->tokens=$items;', '$out->tokens=$items; $extra Token; $items[]=$extra; echo count($items),"|";'),
            'mutated': body.replace('$size=strlen($out->source);', '$size=strlen($out->source); $out->source="if";'),
            'negative': body.replace('$b=$out->source[$i];', '$b=$out->source[$i-1];', 1),
            'outside': body.replace('$b=$out->source[$i];', '$b=$out->source[$size];', 1),
        }
        for name, code in variants.items():
            (app / (name + '.phs')).write_text(code.replace('function scan(', 'function ' + name + '('))
        (app / 'main.phs').write_text("""
if (cli_argc() === 3) { $failed=negative("a",0); return 7; }
if (cli_argc() === 2) { $failed=outside("a",0); return 7; }
$a=live("if",0); echo count($a->tokens),"|";
$b=mutated("xx",0); $t=$b->tokens[0]; echo $t->kind,"|";
$c=scan("if ?",0); echo $c->error,"|",count($c->tokens),"|",$c->reason;
return 0;
""")
        with ThreadPoolExecutor(max_workers=3) as pool:
            list(pool.map(lambda mode: verify(mode, app, work), ('current-cpp', 'cpp', 'llvm')))

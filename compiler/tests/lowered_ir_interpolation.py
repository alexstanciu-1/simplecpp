"""Check the exact bytes of one interpolation spelling on three independently built paths."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import os
import subprocess
import tempfile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('flavor', choices=('phs', 'cpp', 'js'))
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
root = Path(__file__).resolve().parents[2]
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
args = parser.parse_args()
sources = {
    'phs': r'''$s string = "é\0"; $i int = 0 - 12; $b byte = 255; $ok bool = false;
        $snap string = "{$s}|{$i}|{$b}|{$ok}"; $s = "-"; $b = $s[0];
        echo $snap, ":", $b; return 17;''',
    'cpp': r'''string s = "é\0"; int i = 0 - 12; byte b = 255; bool ok = false;
        string snap = f"{s}|{i}|{b}|{ok}"; s = "-"; b = s[0];
        echo snap, ":", (int)b; return 17;''',
    'js': r'''let s: string = "é\0"; let i: int = 0 - 12; let b: byte = 255; let ok: bool = false;
        let snap: string = `${s}|${i}|${b}|${ok}`; s = "-"; b = s[0];
        echo snap, ":", (int)b; return 17;''',
}


def check(mode, source, work):
    out = work / (mode + ('.ll' if mode == 'llvm' else '.cpp'))
    subprocess.run([args.php, root / 'compiler/tools/lowered_ir.php', mode, source, out],
                   check=True, stdout=subprocess.DEVNULL, env={**os.environ, 'XDEBUG_MODE': 'off'})
    helpers = []
    if mode == 'llvm':
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', out], check=True)
        native = root / 'compiler/05_backend/emit_llvm/native'
        helpers = [native / 'entry.cpp', native / 'cleanup.cpp']
    exe = work / mode
    subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    out, *helpers, args.archive, '-o', exe], check=True)
    run = subprocess.run([exe], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (17, 'é\0|-12|255|false:45'.encode(), b''), (mode, run)


with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=3) as pool:
    work = Path(tmp)
    source = work / ('sample.' + args.flavor)
    source.write_text(sources[args.flavor])
    jobs = [pool.submit(check, mode, source, work) for mode in ('current-cpp', 'cpp', 'llvm')]
    for job in jobs:
        job.result()

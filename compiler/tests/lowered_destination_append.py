"""Verify the same selected append through each IR emitter, including the live vector on unwind."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root / 'compiler/tests/fixtures/lowered_ir/destination_append'
driver = ['php', root / 'compiler/tools/lowered_ir.php']
archive = Path(sys.argv[1]).resolve()
selection = '--optimize-function=append_rows'


def emit(mode, out, *options):
    subprocess.run([*driver, mode, fixture, out, *options], check=True, stdout=subprocess.DEVNULL)


def verify(mode, work):
    out = work / mode
    emit(mode, out, selection)
    unit = out / ('rows.ll' if mode == 'llvm' else 'rows.cpp')
    inputs = [unit, fixture / 'observer.cpp']
    if mode == 'llvm':
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        ir = unit.read_text()
        assert 'invoke void @scpp_seq_append_snapshot' in ir
        assert 'icmp ult i32' in ir and '@scpp_seq_finish_append' not in ir
        inputs.extend(['-DLLVM_OBSERVER', root / 'compiler/05_backend/emit_llvm/native/packs.cpp'])
    else:
        assert 'scpp_ir::append_fields<' in unit.read_text()
    exe = out / 'observe'
    subprocess.run(['clang++-18', '-std=c++23', '-stdlib=libc++', '-O2', '-UNDEBUG',
                    '-I', root / 'runtime/generated/public', *inputs, archive,
                    '-Wl,--wrap=_ZN4scpp6detail14vector_storageD1Ev,--wrap=_ZN4scpp6detail14vector_storageD2Ev',
                    '-o', exe], check=True)
    subprocess.run([exe], check=True)


with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    for flags in ([], [selection]):
        emit('dump', work / 'dump', *flags)
        dump = (work / 'dump/rows.ir').read_text()
        assert dump.count('append.fields<r_Row>') == len(flags)
        assert dump.count('append.sequence<r_Row>') == 1-len(flags)
    with ThreadPoolExecutor(max_workers=2) as pool:
        list(pool.map(lambda mode: verify(mode, work), ('cpp', 'llvm')))

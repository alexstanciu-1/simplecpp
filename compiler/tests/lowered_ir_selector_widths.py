"""Verify numeric-module field widths in native rows and JSON on all three selector backends."""
from argparse import ArgumentParser
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root / 'compiler/tests/fixtures/lowered_ir/selector_widths'
selection = fixture / 'catalog/amounts.phs'
native = root / 'compiler/05_backend/emit_llvm/native'
parser = ArgumentParser(description=__doc__)
parser.add_argument('--json', type=Path, default=root / 'build/clang/libscpp_json.a')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
args = parser.parse_args()
archive = args.archive


def check(mode, work):
    out = work / mode
    current = mode == 'current-cpp'
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, fixture / 'module.json', out,
                    *([] if current else [selection])], cwd=root, check=True)
    units = []
    if current:
        model, = (out / 'units').rglob('model.cpp')
        with (out / 'amounts.hpp').open('w') as stream:
            subprocess.run([args.php, 'compiler/main.php', 'selector-writer', 'project', fixture,
                            archive.parent / 'native-layout/facts.json', 'amounts', selection, '--legacy-cpp'],
                           stdout=stream, cwd=root, check=True)
        setup = f'#include "{model}"\n#include "amounts.hpp"\nnamespace catalog = App::selectors::catalog_amounts;\n'
    else:
        ext = '.cpp' if mode == 'cpp' else '.ll'
        units = [out / 'selector_widths' / ('model' + ext), out / 'selectors' / ('amounts' + ext)]
        setup = '#include "owner_support.hpp"\n#include "selectors/amounts.hpp"\nnamespace catalog = scpp_ir::selectors::catalog_amounts;\n'
        if mode == 'cpp':
            setup += 'namespace scpp_scalar { scpp_ir::control* fn_make_amounts(std::uint64_t); } using scpp_scalar::fn_make_amounts;\n'
        else:
            for unit in units:
                subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
            units.extend([out / 'runtime_bindings.cpp', native / 'owners.cpp', native / 'cleanup.cpp', native / 'packs.cpp'])
            setup += 'extern "C" scpp_ir::control* fn_make_amounts(std::uint64_t);\n'
    (out / 'catalog.hpp').write_text(setup)
    exe = out / 'check'
    subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', out, '-I', root / 'runtime/generated/public',
                    '-I', native.parents[1] / 'native', *(['-DCURRENT_CPP'] if current else []),
                    fixture / 'check.cpp', *units, args.json, archive, '-o', exe], check=True)
    subprocess.run([exe], check=True, timeout=5)


with tempfile.TemporaryDirectory() as work, ThreadPoolExecutor(max_workers=3) as pool:
    jobs = [pool.submit(check, mode, Path(work)) for mode in ('current-cpp', 'cpp', 'llvm')]
    for job in jobs:
        job.result()

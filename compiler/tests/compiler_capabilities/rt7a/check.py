"""Check closed unique storage and ordinary escape ABI. Run again with --sanitize."""
import argparse
import os
from pathlib import Path
import re
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[3]


def check(mode, work, args):
    cpp = mode == 'cpp'
    subprocess.run([args.php, ROOT / 'compiler/tools/lowered_ir.php', mode, HERE, work], check=True)
    units = sorted(work.glob('*.cpp' if cpp else '*.ll'))
    code = (work / ('main.cpp' if cpp else 'main.ll')).read_text()
    for name, marker in [
        ('unique_case', 'exact::own<r_Cell, void>' if cpp else '@scpp_owner_direct_value('),
        ('replace_case', 'exact::fresh<r_Ticket, void>' if cpp else '@scpp_owner_direct_construct_record('),
        ('escape', 'scpp_ir::identify(' if cpp else '@scpp_owner_identify('),
    ]:
        body = re.search(rf'^(?:define [^\n]*@|\S+ )fn_{name}\([^;\n]*\) [^\n]*\{{\n(.*?)^\}}',
                         code, re.M | re.S)
        assert body and marker in body[1], (mode, name)
        if name != 'escape':
            assert 'identify(' not in body[1]
    flags = ['-std=c++23', '-stdlib=libc++', '-O2', '-Wno-override-module', '-I', ROOT / 'runtime/generated/public']
    if args.sanitize:
        flags += ['-fsanitize=address,undefined', '-fno-sanitize-recover=all']
        if not cpp:
            for unit in units:
                unit.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2',
                                       unit.read_text(), flags=re.M))
    app = work / 'app'
    subprocess.run([args.clang, *flags, *units, args.build / 'libscpp_llvm_support.a',
                    args.build / 'libscpp_runtime.a', '-o', app], check=True)
    for count, expected in enumerate([(0, b'D1D2D4', b''), (1, b'', b'ownership_empty_access\n'),
                                      (1, b'D1D2', b'rollback\n')]):
        env = dict(os.environ)
        if args.sanitize and count:
            # Native exceptions cross the staged libc++abi allocator boundary.
            env['ASAN_OPTIONS'] = 'detect_leaks=1:alloc_dealloc_mismatch=0'
        result = subprocess.run([app, *(['arg'] * count)], capture_output=True, timeout=5, env=env)
        assert (result.returncode, result.stdout, result.stderr) == expected, (mode, count, result)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--build', type=Path, default=ROOT / 'build/clang')
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++')
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as work:
        for mode in ('cpp', 'llvm'):
            check(mode, Path(work) / mode, args)

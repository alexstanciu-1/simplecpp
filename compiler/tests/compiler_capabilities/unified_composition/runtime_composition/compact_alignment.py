"""Re-link both LLVM benchmark arms with matched function alignment, for diagnosis only."""
from pathlib import Path
import re
import sys
sys.path.insert(0, 'experiments/generic_visibility')
from run import cc, libs, measure, root, run

arms = {}
for name in ['previous', 'compact']:
    dest = root / (name + '-llvm')
    checkout = Path(sys.argv[2]) if name == 'previous' else Path('.')
    archives = [checkout/'libs'/Path(x).name for x in libs] if name == 'previous' else libs
    ir = next((dest/'out').glob('*/ops.ll')).read_text()
    aligned, count = re.subn(r'^(define .*?@fn_(?:words|bytes|ready|texts)\(.*?\)) personality ',
                             r'\1 align 64 personality ', ir, flags=re.MULTILINE)
    assert count == 4, count
    file = dest/'aligned.ll'
    file.write_text(aligned)
    run(cc + ['-I'+str(checkout/'compiler/05_backend/native'), '-fuse-ld=lld', '-Wl,--threads=1',
              root/'llvm.o', file, *list((dest/'out').glob('*.cpp')), *archives, '-o', dest/'aligned'])
    for variant in ['run', 'aligned']:
        exe = dest/variant
        addresses = dict((fn, int(pc, 16) % 64) for pc, fn in re.findall(
            r'^(\w+) T fn_(words|bytes|ready|texts)$', run(['nm', exe]), re.MULTILINE))
        assert len(addresses) == 4 and (variant == 'run' or not any(addresses.values()))
        print(name, variant, addresses)
        arms[name+'-'+variant] = exe
for arm, values in measure(list(arms), lambda key, i: list(map(float, run(
        ['taskset', '-c', '6', arms[key]]).split())), 21).items():
    print(arm, *values)

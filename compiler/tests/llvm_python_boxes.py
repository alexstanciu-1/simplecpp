"""Cross-check the published Python tuple scenarios and boxed mapping iteration."""
from pathlib import Path
import subprocess
import sys
import tempfile

from python_tuple_native import program

php, clang, facts, archive, *families = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    source = work / 'main.py'
    for family, child in [('mixed', 1), ('dynamic', 11)]:
        if families and family not in families:
            continue
        mapping = f'''items: {family} = {{4: 90, 6: 70, 4: 80}}
hits: int = 0
for key in items:
    if key == 4 or key == 6:
        hits += 1
return hits if items[4] == 80 else 1
'''
        for code, expected in [(program(family, child), (8, b'', b'')), (mapping, (2, b'', b'')),
                               (f'pair: {family} = (3,)\npair[0] = 4\nreturn 8', (1, b'', b'TypeError\n')),
                               (f'pair: {family} = (3,)\nvalue: {family} = pair[-2]\nreturn 8', (1, b'', b'IndexError\n'))]:
            source.write_text(code)
            for backend, suffix in [('cpp', '.cpp'), ('llvm', '.ll')]:
                unit, binary = work / ('main'+suffix), work / backend
                subprocess.run([php, repo/'compiler/main.php', backend, 'py', source, facts, unit], check=True)
                subprocess.run([clang, '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                                unit, archive, '-o', binary], check=True)
                result = subprocess.run([binary], capture_output=True, timeout=5)
                assert (result.returncode, result.stdout, result.stderr) == expected, (backend, family, result)

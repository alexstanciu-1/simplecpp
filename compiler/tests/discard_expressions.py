"""Compare complete discard traces, including checked failures and lexical cleanup."""
import argparse
from pathlib import Path
from tempfile import TemporaryDirectory

from exceptions_native import ROOT, fresh_build, native
from writable_inline_paths import llvm


CASES = {
    'removal': (None, (1, b'KR0:90:2', b'hash_missing_key\n')),
    'conversion': (None, (1, b'R7:30:10:0', b'integer_cast_out_of_range\n')),
    'truth': (None, (8, b'BYBMBTBXBZ5NCNDKFKBY1V', b'')),
    'effects': (None, (8, b'ABCD5|PSEPF|GPMMHMMPP1I2|JP0KP1KPTU', b'')),
    'owners': (None, (8, b'CD1MCD2MCD3MCD4MCD5MCD6MCLD7MCDH', b'')),
    'bounds': ('''
class Guard { public function __destruct() { echo "D"; } }
function index():int { echo "I"; return 1; }
$vector vector<int> = [2];
try { $g=new Guard(); $vector[index()]; echo "bad"; } finally { echo "F"; }
return 8;
''', (1, b'IDF', b'sequence_index_out_of_range\n')),
    'division': ('''
function zero():int { echo "Z"; return 0; }
try { 7 / zero(); echo "bad"; } finally { echo "F"; }
return 8;
''', (1, b'ZF', b'division_by_zero\n')),
}


def verify(work, case, sdk):
    source, expected = CASES[case]
    if source is None:
        source = Path(__file__).with_name(f'discard_{case}.phs').read_text()
    if sdk:
        llvm(work, sdk.resolve(), source, expected)
        return
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"name":"app","general_api":true}')
    (app / 'main.phs').write_text(source)
    result = fresh_build(app, work / 'out')
    assert 'error' not in result, result
    native(work / 'out', work / 'program', expected, ROOT / 'build/clang/libscpp_runtime.a',
           cxx_flags=('-stdlib=libc++',))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('case', choices=CASES)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='discard-') as tmp:
        verify(Path(tmp), args.case, args.sdk)

"""Run exact native checks on dev002, reusing the matrix module builder and verifier."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import tempfile
from audit import HERE, MATRIX, NULL_CAST, ROOT, read_table, write
from run_string_runtime import prepare_app, run, run_backend

OUTPUT = {'O01.rounding':'0', 'O04.byte-unary':'256', 'C05.present-zero':'0',
          'S03.float-field-default':'2.5', 'S05.copy-record':'12', 'F01.direct-call':'5',
          'F02.member-receiver':'7', 'F03.ctor-argument':'2', 'B03.continue-update':'02',
          'D05.trait-diamond':'4', 'D07.requirement-provided':'3'}
ERROR = {'O01.divide-zero':'division_by_zero', 'O02.power-negative':'power_negative_exponent',
         'O03.shift-width':'shift_count_out_of_range', 'O10.writeback':'integer_cast_out_of_range',
         'C02.range-dynamic':'integer_cast_out_of_range', 'C04.no-rhs-truncation':'integer_cast_out_of_range'}


def execute(cases, name):
    args = argparse.Namespace(snapshot=ROOT, php='php', clang='clang++', opt='opt-18',
                              archive=ROOT / 'build/clang/libscpp_runtime.a', quick=False)
    with tempfile.TemporaryDirectory() as folder:
        path = Path(folder)
        manifest = prepare_app(path, cases)
        modes = ['cpp', 'llvm']
        for mode in modes:
            run(['php', ROOT / 'compiler/tools/lowered_ir.php', mode, manifest, path / mode],
                check=True, stdout=-3)
        if name == 'cross-native.tsv':
            native = ROOT / 'compiler/05_backend/emit_llvm/native'
            (path / 'llvm/support.cpp').write_text(''.join(f'#include "{native / f}"\n'
                for f in ('tasks.cpp','packs.cpp','parallel.cpp')))
        with ThreadPoolExecutor(2) as pool:
            cpp, llvm = pool.map(lambda m: run_backend(args, cases, path / m, m), modes)
    write(name, [dict(case_id=c['case_id'], **{m+'_'+k:v for m,obs in [('cpp',x),('llvm',y)]
                                                for k,v in obs.items()})
                 for c,x,y in zip(cases,cpp,llvm,strict=True)])


def oracle(key, output='', error=''):
    return dict(case_id=key, stdout_hex=output.encode().hex(), stderr_hex=(error+'\n' if error else '').encode().hex(),
                exit=str(int(bool(error))))


if __name__ == '__main__':
    expected = {r['case_id']:r for r in read_table(MATRIX / 'string-runtime-expected.tsv')}
    expected.update({k:oracle(k,v) for k,v in OUTPUT.items()})
    expected.update({k:oracle(k,error=v) for k,v in ERROR.items()})
    ids = {r['case_id'] for r in read_table(HERE / 'stages.tsv') if r['verdict']=='emitted-runtime-unverified'}
    assert len(ids)==35 and NULL_CAST in ids
    execute([dict(c, **expected[c['case_id']]) for c in read_table(MATRIX / 'cases-expected.tsv')
             if c['case_id'] in ids], 'native.tsv')

    passed = {r['case_id'] for r in read_table(HERE / 'native.tsv')}
    assert passed == ids
    write('matrix.tsv', [dict(r, verdict='runtime-witness') if r['case_id'] in passed else r
                         for r in read_table(HERE / 'stages.tsv')])
    (HERE / 'stages.tsv').unlink()

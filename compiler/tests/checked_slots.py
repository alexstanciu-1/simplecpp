"""Repeat saved-key lookup after RHS effects with application and published outer collections."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import subprocess
import tempfile

from app_namespace_native import invoke, service
from native_build import write_build


source = r'''
function indexKey():int {echo "I"; return 0;}
function textKey():string {echo "K"; return "05";}
function leaf():int {echo "L"; return 1;}
function missingLeaf():int {echo "L"; return 2;}
function swapVector(vector<vector<string>> &$v, bool $drop):string {
    echo "R"; $row vector<string>=["sibling","new"]; if($drop){$row->remove(1);} $v=[$row]; return "!";
}
function swapHash(hash<vector<string>,string> &$h, bool $drop):string {
    echo "R"; $h->remove("05"); $row vector<string>=["sibling","new"]; if($drop){$row->remove(1);} $h["05"]=$row; return "!";
}
function dropHashLeaf(vector<hash<string,string>> &$v):string {
    echo "R"; $row=$v[0]; $row->remove("05"); $v[0]=$row; return "!";
}
function eraseParent(hash<vector<string>,string> &$h):string { echo "R"; $h->remove("05"); return "!"; }
function replaceThenThrow(vector<vector<string>> &$v):string {
    echo "R"; $v=[["replacement","unchanged"]]; throw new Exception("rhs");
}
$v vector<vector<string>>=[["before","long text with A\0B inside"]]; $h hash<vector<string>,string>=[];
$h["5"]=["other"]; $h["05"]=["before","long text with A\0B inside"]; $savedV=$v; $savedH=$h;
if(cli_argc()===2){$v[indexKey()][leaf()] .= swapVector($v,true);return 90;}
if(cli_argc()===3){$h[textKey()][leaf()] .= swapHash($h,true);return 91;}
if(cli_argc()===4){
    $row hash<string,string>=["5"=>"other","05"=>"old"]; $rows vector<hash<string,string>>=[$row];
    $rows[indexKey()][textKey()] .= dropHashLeaf($rows); return 92;
}
if(cli_argc()===5){$h[textKey()][leaf()] .= eraseParent($h);return 93;}
if(cli_argc()===6){$v[indexKey()][missingLeaf()] .= swapVector($v,false);return 94;}
if(cli_argc()===7){
    try {$v[indexKey()][leaf()] .= replaceThenThrow($v);}
    catch(Exception $e){echo $e->get_message(),":",$v[0][1]; return 0;}
    return 95;
}
$v[indexKey()][leaf()] .= swapVector($v,false);
$h[textKey()][leaf()] .= swapHash($h,false);
if($v[0][1]!=="long text with A\0B inside!" || $v[0][0]!=="sibling" || $savedV[0][1]!=="long text with A\0B inside"){return 1;}
if($h["05"][1]!=="long text with A\0B inside!" || $h["05"][0]!=="sibling" || $savedH["05"][1]!=="long text with A\0B inside" || $h["5"][0]!=="other"){return 2;}
return 0;
'''
def verify(work, mode, storage):
    work.mkdir()
    app, out = work/'app', work/'out'
    app.mkdir()
    (app/'module.json').write_text('{}')
    (app/'main.phs').write_text(source)
    if mode == 'llvm':
        root = Path(__file__).resolve().parents[2]
        native = root / 'compiler/05_backend/emit_llvm/native'
        subprocess.run(['php', root / 'compiler/tools/lowered_ir.php', 'llvm', app, out], check=True)
        units = sorted(out.glob('*.ll'))
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        helpers = [native / name for name in ('entry.cpp', 'packs.cpp', 'cleanup.cpp', 'hashes.cpp', 'errors.cpp')]
        subprocess.run(['clang++-18', '-O2', '-std=c++23', '-stdlib=libc++',
                        '-I', root / 'runtime/generated/public', *units, *helpers,
                        out / 'runtime_bindings.cpp', root / 'build/clang/libscpp_runtime.a',
                        '-o', work / 'program'], check=True)
    else:
        build_cpp(work, app, out, mode, storage)
    for count, trace, error in [
        (0, b'ILRKLR', b''),
        (1, b'ILR', b'sequence_index_out_of_range\n'),
        (2, b'KLR', b'sequence_index_out_of_range\n'),
        (3, b'IKR', b'hash_missing_key\n'),
        (4, b'KLR', b'hash_missing_key\n'),
        (5, b'IL', b'sequence_index_out_of_range\n'),
        (6, b'ILRrhs:unchanged', b''),
    ]:
        result = subprocess.run([work / 'program', *['arg'] * count], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (int(bool(error)), trace, error), (mode, count, result)


def build_cpp(work, app, out, mode, storage):
    proc = service(app, out, '--legacy-cpp' if mode == 'legacy-cpp' else '--ir-cpp')
    try:
        response = invoke(proc)
        assert 'error' not in response, response
    finally:
        proc.stdin.close()
        proc.wait()
    bundle = json.loads((out/'manifest.json').read_text())
    units = [out / u for u in bundle['translation_units']]
    cpp = '\n'.join(u.read_text() for u in units)
    assert '.checked_slot(' in cpp
    if storage == 'published':
        assert 'scpp::vector_vector_string' in cpp and 'scpp::hash_vector_string_string' in cpp
    elif mode == 'ir-cpp':
        assert 'scpp_ir::sequence' in cpp and 'scpp_ir::string_text_vector_hash' in cpp
    subprocess.run(write_build(work, units), cwd=work, check=True)



if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('storage', nargs='?', choices=('application', 'published'), default='application')
    parser.add_argument('--all-backends', action='store_true')
    args = parser.parse_args()
    modes = ('legacy-cpp', 'ir-cpp', 'llvm') if args.all_backends else ('ir-cpp',)
    with tempfile.TemporaryDirectory(prefix='checked-slots-') as tmp, ThreadPoolExecutor() as pool:
        futures = {mode: pool.submit(verify, Path(tmp) / mode, mode, args.storage) for mode in modes}
        for mode, future in futures.items():
            future.result()
            print(f'{mode}: seven checked-slot traces passed', flush=True)

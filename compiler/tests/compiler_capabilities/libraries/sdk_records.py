"""On demand with the isolated SDK produced by runtime_next/string/tests/installed.py."""
from pathlib import Path
import json, os, shutil, subprocess, sys, tempfile

base = Path(sys.argv[1]).resolve()
sdk = base / 'installed'
pkg = sdk / json.loads((base/'consumer'/'toolchain.json').read_text())['sdk']['sha256']
work = Path(tempfile.mkdtemp(dir=base))
app = work / 'client'
lib = work / 'lib'
app.mkdir()
lib.mkdir()
config = work / 'toolchain.json'
config.write_text(json.dumps(dict(cxx='clang++',flags=['-std=c++23','-stdlib=libc++'],
    cache=str(work/'cache'),sdk=dict(root=str(sdk),sha256=pkg.name))))
(lib/'module.json').write_text('{"kind":"library","name":"support","sources":["ops.phs"]}')
(lib/'ops.phs').write_text('''
export function identity<T>(T $x):T {return $x;}
export data struct Values<T> implements List<T>,Appendable<T> {
    private buffer<T> $items;
    public function append(T $v):void {$this->items->grow_to(1);$this->items->construct_next($v);}
    public function size():int {return $this->items->initialized_count();}
    public function at(int $i):T {return $this->items->read_initialized($i);}
}
''')
(app/'main.phs').write_text('$v Values<int>; $v[]=identity<int>(42); $text Values<string>; $text[]=(string)$v[0]; $rows Values<Values<string>>; $rows[]=$text; $copy=$rows[0]; echo $copy[0];')
def compile_project(path, out, mode):
    cmd = ['php','compiler/main.php','build',path,pkg/'native-layout/facts.json',
           work/out/'gen',work/out/'bin',config,'--ir-'+mode]
    subprocess.run(cmd,cwd=base/'consumer',check=True,stdout=subprocess.DEVNULL,
                   env=dict(os.environ,SCPP_COMPACT_BUFFER='1',SCPP_SHARED_GENERICS='unified'))

def client(dep, mode):
    (app/'module.json').write_text(json.dumps(dict(name='example',general_api=True,
        sources=['main.phs'], dependencies=dict(support=dict(path='../'+dep)))))
    out = dep+'-'+mode
    compile_project(app,out,mode)
    assert subprocess.check_output([work/out/'bin/program']) == b'42'
    print(out,'passed')

for mode in ['cpp','llvm']:
    client('lib',mode)
    compile_project(lib,mode,mode)
    shutil.move(work/mode/'bin',work/('installed-'+mode))
    shutil.rmtree(work/mode)
shutil.rmtree(lib)
for provider in ['cpp','llvm']:
    for mode in ['cpp','llvm']:
        client('installed-'+provider,mode)

"""Run from a staged compiler, with an empty disposable workspace."""
import json, os, subprocess, sys
from pathlib import Path

root = Path.cwd()
assert __debug__, 'Assertions must be enabled'
assert not (root/'compiler/05_backend/emit_llvm/unit.php').exists()
counts = dict(builds=0, runs=0, rejected=0)
work = Path(sys.argv[1]).resolve()
work.mkdir()
app = work / 'app'
app.mkdir()
facts = root / 'compiler/metadata/linux-x86_64.json'
config = work / 'config.json'
def save(path, data):
    path.write_text(json.dumps(data))
save(config, dict(runtime_provider='runtime_2', cxx='clang', flags=['-O1'], cache=str(work/'cache')))
module = dict(name='app', sources=['main.phs'], general_api=True)
def build(source, name='test', project=app, reject=None, target=facts):
    counts['builds'] += 1
    if project == app:
        save(app/'module.json', module)
        (app/'main.phs').write_text(source)
    cmd = [os.getenv('PHP','php'), root/'compiler/main.php', 'build', project, target,
           work/name/'gen', work/name/'bin', config, '--ir-llvm']
    run = subprocess.run(cmd, capture_output=True, text=True)
    if reject:
        counts['rejected'] += 1
        assert 'Fatal error' not in run.stderr and run.returncode and reject in run.stderr, (source, reject, run.stderr)
        return
    assert not run.returncode, (source, run.stderr)
    report = json.loads(run.stdout)
    if project == app:
        manifest = json.loads(Path(report['manifest']).read_text())
        assert not any(manifest[x] for x in ('support_sources','native_sources','helper_calls','bindings'))
        assert not report['native']['cpp_objects']
        assert not manifest['link_inputs'] or module.get('dependencies')
    return report

def check(source, code=0, out='', err='', name='test'):
    report = build(source, name)['native']
    counts['runs'] += 1
    p = subprocess.run([report['executable']], capture_output=True, text=True, timeout=5)
    assert (p.returncode, p.stdout, p.stderr) == (code, out, err), (source, p)
    return report

assert not any((root/x).exists() for x in ('runtime','runtime_next','build'))
check('return 0;', name='empty')
module.update(entry='main.phs',sources=['main.phs','helper.phs'])
helper = app/'helper.phs'
helper.write_text('function compute(int $a, int $b): int {return $a + $b;}')
main = 'return compute(10,12);'
cold = check(main,22,name='cross')
warm = check(main,22,name='cross')
assert len(cold['compiled']) == 2 and warm['reused']==2 and not warm['linked']
helper.write_text('function compute(int $a, int $b): int {return $a * $b;}')
edit = check(main,120,name='cross')
assert len(edit['compiled'])==1 and edit['reused']==1
check('return compute(2147483647,2);',1,'','Entry return is outside native int range\n')
module.pop('entry')
module['sources'] = ['main.phs']
check('$x = 0; for ($i = 0; $i < 10; $i++) { if ($i == 5) {continue;} $x += $i; } return $x;',40)
print('Checkpoint 1 passed', [len(x['compiled']) for x in [cold,warm,edit]], flush=True)
check('echo 42; echo -9; return 0;',out='42-9')
check('function q(int $a, int $b): int {return $a / $b;} echo q(-10,3); echo q(7,0);',1,'-3','division_by_zero\n')
check('function r(int $a, int $b): int {return $a % $b;} echo r(-10,3); echo r(7,0);',1,'-1','modulo_by_zero\n')
check('function shift(int $x, int $n): int {return $x << $n;} echo shift(4,2); return shift(1,64);',1,'16','shift_count_out_of_range\n')
check('function shift(int $x, int $n): int {return $x >> $n;} echo shift(-8,2); return shift(1,-1);',1,'-2','shift_count_out_of_range\n')
check('$a=10; $b=12.5; $c=$a+$b; if ($c>20.0) {return (int)$c;} return 0;',22)
check('function f(float $n): int {return (int)(($n-1.0)*2.0);} return f(4.5);',7)
narrow = 'function narrow(int $value): byte {return (byte)$value;} '
check(narrow+'echo (int)narrow(255); echo (int)narrow(256);',1,'255','integer_cast_out_of_range\n')
library = work/'library'
library.mkdir()
save(library/'module.json',dict(name='rangecheck',kind='library',sources=['range.phs'],general_api=True))
body = library/'range.phs'
body.write_text(narrow + 'export function widen(int $value): int {return (int)narrow($value);}')
package = build('', 'provider', library)
print("Published",package["interface"])
for location in ['../library','../provider/bin']:
    module['dependencies'] = {'rangecheck':{'path':location}}
    check('echo widen(17); return widen(256);',1,'17','integer_cast_out_of_range\n',name='consumer')
metadata = json.loads(Path(package['interface']).read_text())
assert len(metadata['archives']) == 1 and 'checked-byte' in metadata['services']
assert metadata['target']=='Linux-x86_64-lp64-scalar-v1'
client = 'echo widen(17); return widen(256);'
body.write_text(narrow + 'export function widen(int $value): int {return (int)narrow($value + 1);}')
module['dependencies']['rangecheck']['path'] = '../library'
changed = check(client,1,'18','integer_cast_out_of_range\n',name='consumer')
assert changed['linked']
module.pop('dependencies')
check('function put(int &$a): void {$a = 3;} $n=9; put($n); return $n;',3)
check('function f(float $n): int {return (int)$n;} return f(1e40);',1,'','integer_cast_out_of_range\n')
check('function shift(byte $n): byte {return $n >> 1;} return (int)shift((byte)254);',127)
check('function q(int $n): int {return $n / -1;} echo q(-9223372036854775807-1); return 0;',out='-9223372036854775808')
check('function touch(int $n): int {echo $n; return $n;} if (touch(1)==1 || touch(2)==2) {return touch(3)+touch(4);} return 0;',7,'134')
good = 'echo 42; return 0;'
binary = Path(check(good,out='42')['executable'])
image = binary.read_bytes()
build('function unused(string $x): int {return 1;} return 0;',reject='canonical-string')
build('try {return 1;} finally {echo 5;}',reject='exceptions')
bad = work/'bad.json'
save(bad,dict(json.loads(facts.read_text()),pointer_bytes=4))
build(good,reject='Incompatible runtime_2 target',target=bad)
assert binary.read_bytes()==image
check(good,out='42')
clean = check(good,out='42',name='clean')
assert Path(clean['executable']).read_bytes()==image
binary = Path(clean['executable'])
obj, = (binary.parent/'llvm-objects').glob('*.o')
obj.write_bytes(b'broken')
assert check(good,out='42',name='clean')['compiled']
assert binary.read_bytes()==image
def inspect(*args):
    return subprocess.check_output(args, text=True)
for path in work.rglob('program'):
    if not path.is_file(): continue
    deps=[l for l in inspect('readelf','-d',path).splitlines() if 'NEEDED' in l]
    assert len(deps)==1 and '[libc.so.6]' in deps[0], deps
objects = list(work.rglob('*.o')) + list(work.rglob('*.a'))
imports = set()
for path in objects:
    for line in inspect('nm','-u',path).splitlines():
        if line.strip().startswith('U '):
            symbol=line.split()[-1]
            assert symbol in ('dprintf','write','_Exit') or symbol.startswith('fn_'), (path, symbol)
            imports.add(symbol)
assert not any(f.suffix in ('.cpp','.cc','.cxx','.hpp') for f in work.rglob('*'))
assert {'dprintf','write','_Exit','fn_compute'} <= imports, imports
print(counts)
print('Checkpoint 2 passed',len(objects),'object/archive paths',sorted(imports))

"""Run from a staged compiler, with an empty disposable workspace."""
import json, os, subprocess, sys
from pathlib import Path
from shutil import which

root = Path.cwd()
assert __debug__, 'Assertions must be enabled'
assert not (root/'compiler/05_backend/emit_llvm/unit.php').exists()
assert not (root/'compiler/05_backend/emit_cpp').exists()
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
# An edit to the source roles or to the published result services invalidates the catalog.
for component, relative in [('roles', 'types/sdk_roles.json'), ('registry', 'generated/types/registry.php')]:
    unit = root / 'compiler' / relative
    original = unit.read_bytes()
    try:
        unit.write_bytes(original + b'\n')
        build('return 0;', name='stale_' + component, reject='Republish the standalone runtime_2 compiler catalog')
    finally:
        unit.write_bytes(original)
    check('return 0;', name='stale_' + component)

def backend_identity():
    query = r'''require 'compiler/boot.php';
require_once 'compiler/05_backend/lowering/scalars.php';
require_once 'compiler/05_backend/emit_llvm_2/target.php';
echo \scpp\compiler\Llvm2_Target::identity();'''
    return subprocess.check_output([os.getenv('PHP', 'php'), '-r', query], text=True)


generation = backend_identity()
for relative in ('emit_llvm_2/sparse.php', 'lowering/physical_resolver.php'):
    unit = root / 'compiler/05_backend' / relative
    original = unit.read_bytes()
    try:
        unit.write_bytes(original + b'\n')
        assert backend_identity() != generation, relative
    finally:
        unit.write_bytes(original)
    assert backend_identity() == generation, relative

launcher = work/'launcher_collections'
launcher.mkdir()
save(launcher/'module.json',module)
launcher_source = launcher/'main.phs'
launcher_source.write_text('''
    class RuntimeVector {public int $id=7;}
    $item=new RuntimeVector();$list vector<RuntimeVector>=[$item];
    $map hash<int,string>=["key"=>9];echo $list[0]->id,"|",$map["key"];
''')
launcher_php = which(os.getenv('PHP', 'php'))
assert launcher_php is not None
launcher_command = [Path(launcher_php).resolve(), root/'scpp']
for _ in range(2):
    launched = subprocess.run([*launcher_command,'run',launcher],capture_output=True,timeout=30)
    assert (launched.returncode,launched.stdout,launched.stderr) == (0,b'7|9',b''), launched
assert not list(launcher.rglob('*.cpp'))
launcher_source.write_text('$hash hash<int,int>;echo $hash->position(0);')
hidden = subprocess.run([*launcher_command,'check',launcher],capture_output=True,timeout=10)
assert hidden.returncode and b'Unknown method' in hidden.stderr, hidden
from rehearsal_checks import launcher_archive, launcher_arguments, launcher_environment
launcher_archive(work, launcher_command, save)
launcher_arguments(work, launcher_command, save)
launcher_environment(work, launcher_command, save)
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
from scalar_checks import modules
modules(check, build, module, helper)
from record_checks import cross_unit
cross_unit(check, helper)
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
assert metadata['target']=='Linux-x86_64-lp64-tagged-v1'
client = 'echo widen(17); return widen(256);'
# Re-seal stale interfaces so rejection tests the ABI check, independently of digest validation.
import hashlib, shutil
original = Path(package['interface'])
for key, override, reason in [('services',sorted(metadata['services']+['not-installed']),
                               'Unavailable in runtime_2: not-installed in library rangecheck'),
                              ('target','Linux-x86_64-lp64-scalar-v1','Incompatible library'),
                              ('value_abis',{'scalar':'runtime_2-old'},'Incompatible canonical value ABI')]:
    stale = work/('stale-'+key)
    data = json.dumps(dict(metadata, **{key:override})).encode()
    digest = hashlib.sha256(data).hexdigest()
    shutil.copytree(original.parent, stale/digest)
    (stale/digest/'interface.json').write_bytes(data)
    save(stale/'module.json',dict(name='rangecheck',kind='archive',publication=digest))
    module['dependencies']['rangecheck']['path'] = '../'+stale.name
    build(client, 'consumer', reject=reason)
module['dependencies']['rangecheck']['path'] = '../provider/bin'
check(client,1,'17','integer_cast_out_of_range\n',name='consumer')
body.write_text(narrow + 'export function widen(int $value): int {return (int)narrow($value + 1);}')
module['dependencies']['rangecheck']['path'] = '../library'
changed = check(client,1,'18','integer_cast_out_of_range\n',name='consumer')
assert changed['linked']
published = Path(changed['executable'])
previous = published.read_bytes()
valid = body.read_text()
body.write_text('export function removed(int $x): int {return $x;}')
build(client, 'consumer', reject='widen')
assert published.read_bytes()==previous
body.write_text(valid)
recovered = check(client,1,'18','integer_cast_out_of_range\n',name='consumer')
fresh = check(client,1,'18','integer_cast_out_of_range\n',name='fresh_consumer')
assert Path(fresh['executable']).read_bytes()==Path(recovered['executable']).read_bytes()
module.pop('dependencies')
check('function put(int &$a): void {$a = 3;} $n=9; put($n); return $n;',3)
check('function f(float $n): int {return (int)$n;} return f(1e40);',1,'','integer_cast_out_of_range\n')
check('function shift(byte $n): byte {return $n >> 1;} return (int)shift((byte)254);',127)
check('function q(int $n): int {return $n / -1;} echo q(-9223372036854775807-1); return 0;',out='-9223372036854775808')
check('function touch(int $n): int {echo $n; return $n;} if (touch(1)==1 || touch(2)==2) {return touch(3)+touch(4);} return 0;',7,'134')
good = 'echo 42; return 0;'
binary = Path(check(good,out='42')['executable'])
image = binary.read_bytes()
from text_checks import binding, libraries
binding(root,build,check)
check('try {return 1;} finally {echo 5;}',1,'5',name='finally')
bad = work/'bad.json'
save(bad,dict(json.loads(facts.read_text()),pointer_bytes=4))
build(good,reject='Incompatible runtime_2 target',target=bad)
check('class N{} $p ?N=new N();$w=weak($p);echo lock($w)===$p;$p=null;echo lock($w)===null;',
      out='truetrue',name='weak_storage')
check('class A{public virtual function f():int{return 1;}} class B extends A{} function test(A $x):bool{return $x instanceof B;} echo test(new B()),test(new A());',
      out='truefalse',name='object_identity')
check('function seq(int $n):Iterator<int>{yield $n;} foreach(seq(4) as $v){echo $v;}',out='4',name='cursor_argument')
check('function seq(int $n,int $m):Iterator<int>{yield $n;yield $m;} foreach(seq(4,5) as $v){echo $v;}',
      out='45',name='cursor_two_arguments')
check('$n=2;$g=fn(int $x):int=>$n+$x;$read=fn():int=>$n;$n=9;echo $g(1),$read();',
      out='32',name='lexical_scalar_capture')
check('struct N{public int $x=8;} $u unique<N>=new N();echo $u->x;',out='8',name='unique_storage')
check('global $s string="x";echo $s;',out='x',name='inline_initialized_global_text')
check('global $s string="abcdefghijklmnopqrstuvwxyz";echo $s;',out='abcdefghijklmnopqrstuvwxyz',name='owned_initialized_global_text')
check('try {echo 7;} catch(Exception $e){echo 8;}',out='7',name='root_catch_no_failure')
check('class Child extends Exception{} try {echo 7;} catch(Child $e){echo 8;}',out='7',name='derived_catch_no_failure')
check('$error=new Exception("deferred"); throw $error;',1,err='deferred\n',name='root_throw_named')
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
from generic_checks import incremental
incremental(check,build,work,module,app)
from failure_checks import verify
print('IR checks',verify(check,build,work,root,'--sanitize' in sys.argv,module=module),flush=True)
from buffer_checks import packages
packages(check, build, save, work, module)
libraries(check, build, save, work, module)
from managed_checks import packages as managed_packages
managed_packages(check, build, save, work, module)
import rehearsal_checks
rehearsal_checks.libraries(work,app,module,check,build,save)
rehearsal_checks.ordinary_vector_archive(work,root,module,check,build,save)
rehearsal_checks.ordinary_vector_result_archive(work,module,check,build,save)
rehearsal_checks.readonly_collection_archive(work,root,module,check,build,save)
rehearsal_checks.ordinary_record_archive(work,module,check,build,save)
from result_checks import verify_installed
verify_installed(check,build,work,module)
rehearsal_checks.provider(work,root,check,build)
from result_checks import verify_installed_sentinel_text, verify_installed_words
verify_installed_words(check,build,work,module)
verify_installed_sentinel_text(check,build,work,module)
for path in work.rglob('program'):
    # Sanitizer executables have distinct names and are inspected separately.
    if not path.is_file(): continue
    deps=[l for l in inspect('readelf','-d',path).splitlines() if 'NEEDED' in l]
    assert len(deps)==1 and '[libc.so.6]' in deps[0], deps
objects = list(work.rglob('*.o')) + list(work.rglob('*.a'))
imports = set()
for path in objects:
    for line in inspect('nm','-u',path).splitlines():
        if line.strip().startswith('U '):
            symbol=line.split()[-1]
            if symbol.startswith('cursor_close_'):
                # Generator cleanup can cross LLVM units. Require its definition in this executable.
                program = path.parent.parent / 'program'
                assert any(row.split()[-2:] == ['T', symbol] for row in inspect('nm', '--defined-only', program).splitlines()), (path, symbol)
            else:
                assert symbol in ('dprintf','write','_Exit','malloc','free','memcmp','memmove','memcpy','memset','bcmp','strlen','getenv','memchr') or symbol.startswith(('fn_', 'r2.')), (path, symbol)
            imports.add(symbol)
assert not any(f.suffix in ('.cpp','.cc','.cxx','.hpp') for f in work.rglob('*'))
assert {'dprintf','write','fn_compute'} <= imports, imports
print(counts)
print('Integrated checks passed',len(objects),'object/archive paths',sorted(imports))

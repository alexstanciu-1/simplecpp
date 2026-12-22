"""On demand. Exercise the normal driver with no runtime, provider sources or production build tree."""
from pathlib import Path
import hashlib, json, os, re, shutil, subprocess, sys, time

root = Path.cwd()
sdk = root/'runtime_next/string'
work = Path(sys.argv[1]).resolve()
work.mkdir(parents=True, exist_ok=False)
consumer = work/'consumer'
shutil.copytree(root/'compiler', consumer/'compiler', ignore=shutil.ignore_patterns('tests','examples','docs'))
shutil.copytree(root/'tools/layout_probe', consumer/'tools/layout_probe')
shutil.copytree(root/'tools/api_generator/php', consumer/'tools/api_generator/php')
app = consumer/'app'
shutil.copytree(sdk/'tests/installed', app)
main = app/'main.phs'
source = main.read_text()
install = work/'installed'
install.mkdir()
config = consumer/'toolchain.json'
flags = ['-std=c++23','-stdlib=libc++','-O2']
options = dict(cxx='clang++',flags=flags,cache=str(work/'qualification'))

def run(*cmd, cwd=root, expected=0, data=None):
    p = subprocess.run(cmd, input=data, capture_output=True, cwd=cwd)
    if p.returncode != expected:
        raise RuntimeError((cmd,p.returncode,p.stdout[-1200:],p.stderr[-1200:]))
    return p

def select(pin):
    config.write_text(json.dumps(dict(options,sdk=dict(root=str(install),sha256=pin))))

def build(out, expected=None):
    start = time.monotonic()
    p = run('php','compiler/main.php','build',app,facts,out/'gen',out/'bin',config,'--ir-'+backend,
            cwd=consumer,expected=1 if expected else 0)
    if expected:
        assert expected in p.stderr, p.stderr
        return
    report = json.loads(p.stdout)
    native = report['native']
    print(out.name, round((time.monotonic()-start)*1000,1), 'ms', round(native['native_ms'],1),
          'native ms', 'front rebuilt', report['rebuilt'], 'linked',native.get('linked'), flush=True)
    manifest = json.loads(Path(report['manifest']).read_text())
    assert len(manifest['link_inputs']) == 1 and Path(manifest['link_inputs'][0]).parent.parent == install
    return report

def objects(out):
    return {f:f.stat().st_mtime_ns for f in (out/'bin').rglob('*.o')}

def publish(mode, path):
    start = time.monotonic()
    folder = Path(run('bash',sdk/'build.sh',mode,work/mode,path).stdout.decode().strip())
    print(mode, 'publish ms',round((time.monotonic()-start)*1000,1),flush=True)
    if not (install/folder.name).exists():
        shutil.copytree(folder,install/folder.name)
    return install/folder.name

def instrument(out, code, message):
    # LLVM IR needs address instrumentation on the function, independently of native linker flags.
    units = list((out/'gen').rglob('*.cpp'))
    if backend == 'llvm':
        text = next((out/'gen').glob('*.ll')).read_text()
        ir = out/'instrumented.ll'
        ir.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2', text, flags=re.M))
        units = [ir,sanitized/'libscpp_llvm_support.a']
    run('clang++',*flags,'-Wno-override-module','-fsanitize=address,undefined','-fno-sanitize-recover=all',
        '-I',sanitized,*units,sanitized/'provider.a','-o',out/'sanitized')
    checked = run(out/'sanitized',expected=code)
    assert checked.stderr == message, checked.stderr
    if not code: assert checked.stdout == b'Alex Stanciu126542'

def reject(api, error):
    raw = json.dumps(api,indent=1 if mode == 'cpp' else 2).encode()
    pin = hashlib.sha256(raw).hexdigest()
    bad = install/pin
    bad.mkdir()
    (bad/'interface.json').write_bytes(raw)
    select(pin)
    build(out,error)

for mode in ('cpp','llvm'):
    src = work/('src-'+mode)
    sanitized = Path(subprocess.check_output(['bash',sdk/'build.sh',mode,work/('san-'+mode)],
                     env=dict(os.environ,SANITIZE='1'),text=True).strip())
    shutil.copytree(sdk/'src',src)
    pkg = publish(mode,src)
    assert pkg == publish(mode,src)
    ops = src/'storage.phs'
    ops.write_text(ops.read_text().replace('"text index"','"changed index"'))
    changed = publish(mode,src)
    assert changed != pkg
    facts = pkg/'native-layout/facts.json'
    run('clang','-std=c17','-Werror','-fsyntax-only','-x','c','-', '-I',pkg,data=b'#include <sdk_text.h>\n')
    run('clang++',*flags,'-Werror','-fsyntax-only','-x','c++','-', '-I',pkg,data=b'#include <scpp/string.hpp>\n')
    symbols = run('nm','-g','--defined-only',pkg/'provider.a',pkg/'libscpp_llvm_support.a').stdout.decode().splitlines()
    strong = [line.split()[-1] for line in symbols if ' T ' in line]
    assert len(set(strong)) == len(strong)
    assert sum(s.startswith('sdk_text_') for s in strong) == 20
    assert sum(s.startswith('scpp_string_') for s in strong) == 22
    print(mode,'symbols',len(strong),'llvm string',sum(s.startswith('scpp_string_') for s in strong),
          'archive bytes',(pkg/'provider.a').stat().st_size)
    # A mutable pointer must never override a pin. No provider source exists under consumer.
    (install/'current').write_text(changed.name)
    for backend in ('cpp','llvm'):
        out = work/(mode+'-'+backend)
        select(pkg.name)
        main.write_text(source)
        build(out)
        exe = out/'bin/program'
        assert run(exe).stdout == b'Alex Stanciu126542'
        instrument(out,0,b"")
        old = objects(out)
        stamp = exe.stat().st_mtime_ns
        assert old and not build(out)['rebuilt']
        assert old == objects(out) and stamp == exe.stat().st_mtime_ns
        print(out.name,'bytes',exe.stat().st_size)
        # Reproduce the final link with a map. Include only the selected artifacts.
        inputs = list(old)
        if backend == 'llvm': inputs.append(pkg/'libscpp_llvm_support.a')
        run('clang++',*flags,*inputs,pkg/'provider.a','-Wl,-Map,'+str(out/'link.map'),'-o',out/'mapped')
        assert run(out/'mapped').stdout == run(exe).stdout
        link = (out/'link.map').read_text()
        assert 'libscpp_runtime.a' not in link and 'sdk_text_read' in link
        main.write_text(source.replace('name[0]','name[999]'))
        build(out)
        assert run(exe,expected=1).stderr == b'text index'
        instrument(out,1,b'text index')
        old = objects(out)
        select(changed.name)
        relink = build(out)
        assert run(exe,expected=1).stderr == b'changed index'
        if backend == "llvm":
            assert relink["native"]["linked"] and not relink["native"]["compiled"], relink
        assert objects(out) and objects(out).items() <= old.items(), "implementation-only change rebuilt caller"
        select(pkg.name)
        main.write_text(source)
        build(out)
        assert run(exe).stdout == b'Alex Stanciu126542'
        fresh = out/'fresh'
        build(fresh)
        assert run(fresh/'bin/program').stdout == run(exe).stdout
        for f in (out/'gen').rglob('*'):
            if f.suffix in ('.ll','.cpp'):
                assert f.read_bytes() == (fresh/'gen'/f.relative_to(out/'gen')).read_bytes()
        # Republish an inline-only change under a fresh trusted pin. Both clients must invalidate.
        api = json.loads((pkg/'interface.json').read_bytes())
        header = 'scpp/string.hpp'
        revised = (pkg/header).read_bytes() + b'\n// inline revision\n'
        api['files'][header] = hashlib.sha256(revised).hexdigest()
        encoded = json.dumps(api).encode()
        revision = install/hashlib.sha256(encoded).hexdigest()
        if not revision.exists():
            shutil.copytree(pkg,revision)
            (revision/header).write_bytes(revised)
            (revision/'interface.json').write_bytes(encoded)
        old = objects(out)
        select(revision.name)
        rebuilt = build(out)
        assert objects(out).items() - old.items()
        if backend == 'llvm': assert rebuilt['native']['compiled']
        assert run(exe).stdout == b'Alex Stanciu126542'
        select(pkg.name)
    # A partial directory and a bad mutable pointer cannot supersede the valid pin.
    (install/('.pending-'+mode)).mkdir()
    (install/'current').write_text('interrupted')
    build(out)
    for artifact in ('provider.a','libscpp_llvm_support.a','sdk_text.h','scpp/string.hpp','native-layout/facts.json','module.json'):
        file = pkg/artifact
        data = file.read_bytes()
        file.write_bytes(data+b'!')
        build(out,b'Incompatible string SDK artifact')
        file.write_bytes(data)
    interface = pkg/'interface.json'
    original = interface.read_bytes()
    interface.write_bytes(original+b' ')
    build(out,b'SDK pin mismatch')
    interface.write_bytes(original)
    for key in ('target','requires','supplies','contract'):
        api = json.loads(original)
        api[key] = 'incompatible'
        reject(api,b'Incompatible string SDK')
    api = json.loads(original)
    api['contract']['reservation'][0] = 16
    reject(api,b'Incompatible string SDK')
    select(pkg.name)
    conflict = json.loads(config.read_text())
    conflict['link_flags'] = [str(changed/'provider.a')]
    config.write_text(json.dumps(conflict))
    build(out,b'isolated SDK link')
    select('0'*64)
    build(out,b'Missing pinned SDK')
    select(pkg.name)
    build(out)
    print(mode,'passed',flush=True)

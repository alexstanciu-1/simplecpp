"""On demand. Supply a publish-collections root and a fresh disposable folder on dev002."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys
import time

sdk, work = map(lambda value: Path(value).resolve(), sys.argv[1:])
original = sdk / (sdk / 'current').read_text().strip()
work.mkdir(parents=True)
app = work / 'app'
app.mkdir()
source = {
    'main.phs': '$s="abc"; echo length_of($s),read_one($s),constant_value(); return 0;',
    'size.phs': 'function length_of(const string &$s):int{return strlen($s);}',
    'read.phs': 'function read_one(const string &$s):int{return (int)$s[1];}',
    'unused.phs': 'function constant_value():int{return 7;}',
}
for name, text in source.items():
    (app / name).write_text(text)
(app / 'module.json').write_text(json.dumps(dict(name='app', sources=list(source), entry='main.phs')))


def variant(name):
    root = work / name
    pkg = root / 'pending'
    shutil.copytree(original, pkg)
    data = json.loads((pkg / 'interface.json').read_text())
    artifact = pkg / 'optimization.json'
    body = json.loads(artifact.read_text())
    if name == 'abi':
        artifact.unlink()
        del data['files']['optimization.json']
    elif name in ['size', 'read']:
        del body['bodies']['scpp_string_at' if name == 'size' else 'scpp_string_size']
        artifact.write_text(json.dumps(body))
        data['files']['optimization.json'] = hashlib.sha256(artifact.read_bytes()).hexdigest()
    publication = json.dumps(data, separators=(',', ':')).encode()
    pin = hashlib.sha256(publication).hexdigest()
    (pkg / 'interface.json').write_bytes(publication)
    pkg.rename(root / pin)
    (root / 'current').write_text(pin)
    return root / pin


def build(pkg, label='build', reject=False):
    cfg = work / 'compiler.json'
    cfg.write_text(json.dumps(dict(cxx='clang++',flags=['-std=c++23','-stdlib=libc++','-O2'],
                                   sdk=dict(root=str(pkg.parent),sha256=pkg.name))))
    out = work / label
    start = time.monotonic()
    proc = subprocess.run(['php','compiler/main.php','build',app,pkg/'native-layout/facts.json',
                           out/'gen',out/'bin',cfg,'--ir-llvm'],text=True,capture_output=True)
    elapsed = (time.monotonic()-start)*1000
    if reject:
        assert proc.returncode and 'artifact' in proc.stderr, proc.stderr
        return
    if proc.returncode:
        raise RuntimeError(proc.stderr[-1500:])
    assert subprocess.check_output([out/'bin/program']) == b'3987'
    inventory = json.loads((out/'gen/llvm-manifest.json').read_text())
    texts = {Path(path).name:(out/'gen'/file).read_bytes() for path,file in inventory['sources'].items()}
    assert 'unused.phs' in texts, list(texts)
    print(pkg.parent.name,label,round(elapsed,2),sum(map(len,texts.values())),flush=True)
    return texts


profiles = {key:variant(key) for key in ('abi','size','read','both')}
baseline = build(profiles['abi'])
for name, pkg in profiles.items():
    result = build(pkg)
    for path, text in result.items():
        for key, symbol in [('size','scpp_string_size'),('read','scpp_string_at')]:
            included = b'define available_externally i64 @'+symbol.encode()+b'(' in text
            assert included == (name in ('both',key) and path == key+'.phs'), (name,path,symbol)
        if path not in ('size.phs','read.phs'):
            assert text == baseline[path]
    assert result == build(pkg) == build(pkg,'clean-'+name)
assert baseline == build(profiles['abi'])
broken = profiles['both']/'optimization.json'
saved = broken.read_bytes()
broken.write_bytes(broken.read_bytes()+b' ')
build(profiles['both'],reject=True)
broken.write_bytes(saved)
print('direct use, profile changes, no-op, clean equivalence, rollback and integrity passed')

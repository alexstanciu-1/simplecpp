"""Use the isolated package built by runtime_next/string/tests/installed.py."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

base = Path(sys.argv[1]).resolve()
consumer = base / 'consumer'
sdk = json.loads((consumer / 'toolchain.json').read_text())['sdk']
facts = Path(sdk['root']) / sdk['sha256'] / 'native-layout/facts.json'
env = dict(os.environ, SCPP_SHARED_GENERICS='unified', SCPP_COMPACT_BUFFER='1')
with tempfile.TemporaryDirectory(dir=base) as temp:
    root = Path(temp)
    config = root / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++'],
                                      cache=str(root / 'cache'), sdk=sdk)))
    lib = root / 'lib'
    shutil.copytree('runtime_next/src/collections', lib)
    app = root / 'app'
    app.mkdir()
    (app / 'main.phs').write_text('''
$v RuntimeVector<string>; $v[]="hello"; $v[]="world"; $v->remove(0);
$h RuntimeHash<RuntimeVector<string>,string>;
$h["k"]=$v; $v->clear(); $h["z"]=$v; $h->remove("z");
echo $h["k"][0]; $h->clear(); echo count($h);
''')

    def build(src, name, mode):
        dest = root / name
        subprocess.run(['php', 'compiler/main.php', 'build', src, facts, dest / 'gen',
                        dest / 'bin', config, '--ir-' + mode], cwd=consumer, env=env,
                       check=True, stdout=subprocess.DEVNULL)
        return dest / 'bin'

    for provider in ('cpp', 'llvm'):
        location = build(lib, 'provider-' + provider, provider)
        shutil.move(location, root / provider)
        shutil.rmtree(location.parent)
    shutil.rmtree(lib)
    for provider in ('cpp', 'llvm'):
        (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True,
            sources=['main.phs'], dependencies=dict(collections=dict(path='../' + provider)))))
        for target in ('cpp', 'llvm'):
            out = build(app, provider + '-' + target, target)
            assert subprocess.check_output([out / 'program']) == b'world0'
            print('SDK', provider, target, 'passed')

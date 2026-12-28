"""Qualify POSIX lexical path operations from a disposable Runtime 2 stage."""

import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

here = Path(__file__).resolve().parent
repo = here.parents[2]
stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
compiler = os.getenv('PHP', 'php8.5')
facts = stage/'compiler/metadata/linux-x86_64.json'
config = work/'config.json'
config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O1'], cache=str(work/'cache'))))

package = stage/'runtime_2/filesystem'
catalog = stage/'runtime_2/module.json'
original_catalog = catalog.read_bytes()
runtime = json.loads(original_catalog)
assert not package.exists() and 'filesystem' not in runtime['modules']
grant = {'runtime': {'modules': ['filesystem']}}
module_name = 'runtime-filesystem'

def run_build(project, folder, reject=None, expected_archives=None):
    command = [compiler, stage/'compiler/main.php', 'build', project, facts,
               folder/'gen', folder/'bin', config, '--ir-llvm']
    run = subprocess.run(command, capture_output=True, text=True, timeout=30)
    if reject is not None:
        assert run.returncode == 1 and reject in run.stderr and 'Fatal error' not in run.stderr, run
        print(folder.name, run.stderr.strip(), flush=True)
        return
    assert run.returncode == 0, run
    report = json.loads(run.stdout)
    if expected_archives is not None:
        manifest = json.loads(Path(report['manifest']).read_text())
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        assert report['native']['cpp_objects'] == 0
        assert set(map(Path, manifest['link_inputs'])) == set(expected_archives), manifest['link_inputs']
        program = Path(report['native']['executable'])
        needed = subprocess.check_output(['readelf', '-d', program], text=True)
        assert re.findall(r'\(NEEDED\).*?\[(.*?)\]', needed) == ['libc.so.6'], needed
        return program
    return report

def build(name, dependencies, source, reject=None, expected_archives=None):
    folder = work/name
    app = folder/'app'
    app.mkdir(parents=True, exist_ok=True)
    (app/'module.json').write_text(json.dumps(dict(name='app', sources=['main.phs'],
                                                    general_api=True, dependencies=dependencies)))
    (app/'main.phs').write_text(source)
    return run_build(app, folder, reject, expected_archives)

def observe(program, expected):
    run = subprocess.run([program], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0,expected,b''), run

preview = 'echo fs_basename("abc/def");'
build('no-import', {}, preview, 'Unknown function: fs_basename')
build('missing-grant', grant, preview, 'Unknown submodule: runtime::filesystem')

provider = work/'source-library'
provider.mkdir()
(provider/'module.json').write_text(json.dumps(dict(name=module_name, kind='library', sources=['provider.phs'])))
shutil.copyfile(here/'provider.phs', provider/'provider.phs')
report = run_build(provider, work/'publish')
provider.rename(work/'detached-source')
shutil.copytree(work/'publish/bin', package)
interface, = package.glob('*/interface.json')
metadata = json.loads(interface.read_text())
assert len(metadata['functions']) == 2 and 'canonical-string' in metadata['services'], metadata
for operation in ('basename', 'dirname'):
    binding = metadata['functions']['filesystem\\'+operation]
    assert binding['parameters'] == [dict(name='path', mode='readonly_reference', type='string')]
    assert binding['result'] == 'string' and binding['abi'] == 'managed-v1', binding
archive, = [interface.parent/(digest+'.a') for digest in metadata['archives']]
imports = subprocess.check_output(['nm', '-u', archive], text=True)
symbols = {line.split()[-1] for line in imports.splitlines() if line.strip().startswith('U ')}
assert all(name.startswith('r2.') or name in ('malloc','free','memcpy','memmove','memcmp','memset','bcmp')
           for name in symbols), symbols

# The actual ordinary package survives relocation with the authored source removed.
relocation = work/'relocated-filesystem'
shutil.copytree(package, relocation)
ordinary = {module_name: {'path': str(relocation)}}
relocated_archive = relocation/archive.relative_to(package)
build('readonly-ordinary-literal', ordinary, r'echo filesystem\basename("abc/def");',
      'Reference argument requires stable variable storage')
build('ordinary-visible-name', ordinary, preview, 'Unknown function: fs_basename')

# These pathname bytes and outputs were verified against the selected Linux libc++ reference.
cases = [
    (b'',b'',b''), (b'/',b'',b'/'), (b'//',b'',b'//'), (b'///',b'',b'///'),
    (b'abc/def',b'def',b'abc'), (b'bookings/invoice.csv',b'invoice.csv',b'bookings'),
    (b'/leaf',b'leaf',b'/'), (b'//leaf',b'leaf',b'//'), (b'///leaf',b'leaf',b'///'),
    (b'a/',b'',b'a'), (b'a//',b'',b'a'), (b'///a///',b'',b'///a'),
    (b'a//b',b'b',b'a'), (b'a//b//c',b'c',b'a//b'),
    (b'//server//share////child',b'child',b'//server//share'),
    (b'/a/.',b'.',b'/a'), (b'/a/..',b'..',b'/a'), (b'./leaf',b'leaf',b'.'),
    (b'../leaf',b'leaf',b'..'), (b'leaf',b'leaf',b''),
    (b'a\x00b/c\x00d',b'c\x00d',b'a\x00b'), (b'\\a\\b',b'\\a\\b',b''),
    (b'\xff/\x80',b'\x80',b'\xff'), (b'//a/b/',b'',b'//a/b'), (b'/a//b/',b'',b'/a//b'),
    (b'x'*70+b'///'+b'y'*85,b'y'*85,b'x'*70),
]

def literal(data):
    parts = []
    plain = []
    for byte in data:
        if byte < 32 or byte >= 127:
            if plain:
                parts.append("'" + ''.join(plain) + "'")
                plain.clear()
            parts.append(f'chr({byte})')
        else:
            char = chr(byte)
            plain.append(('\\' if char in "'\\" else '') + char)
    if plain:
        parts.append("'" + ''.join(plain) + "'")
    return ' . '.join(parts) or '""'

source = [r'function show(string $value): void { echo strlen($value),":",$value; }']
expected = bytearray()
for path, name, parent in cases:
    source.append(f'$path = {literal(path)};')
    source.append(r'show(filesystem\basename($path)); show(filesystem\dirname($path)); echo "\n";')
    expected.extend(str(len(name)).encode()+b':'+name+str(len(parent)).encode()+b':'+parent+b'\n')
program = build('lexical-paths', ordinary, '\n'.join(source), expected_archives=[relocated_archive])
observe(program, bytes(expected))

allocation = r'''$path string = "long directory component whose entirely owned basename output will allocate/leaf";
$result string = "old";
try {$result=filesystem\dirname($path);}
finally {echo $result;}
return 0;'''
program = build('lexical-allocation', ordinary, allocation, expected_archives=[relocated_archive])
observe(program, b'long directory component whose entirely owned basename output will allocate')


# The staged catalog can select the same verified archive. The existing loader
# grants only the current JSON source roles, so the filesystem roles remain closed.
runtime['modules']['filesystem'] = 'filesystem'
try:
    catalog.write_text(json.dumps(runtime))
    program = build('activate-only', grant, 'return 0;', expected_archives=[archive])
    observe(program, b'')
    for operation in ('basename','dirname','fs_basename','fs_dirname'):
        build('unbound-'+operation, grant, f'echo {operation}("abc/def");', f'Unknown function: {operation}')
    queue = work/'queue'
    shutil.copytree(repo/'examples/queue-report', queue)
    probe = subprocess.run([compiler, stage/'scpp', 'check', queue], capture_output=True, text=True, timeout=30)
    assert probe.returncode == 1 and 'Unknown function: fs_get' in probe.stderr, probe
    print(probe.stderr.strip(), flush=True)

    original = archive.read_bytes()
    try:
        archive.write_bytes(original[:-1]+bytes([original[-1]^1]))
        build('damaged', grant, 'return 0;', 'Missing or stale archive for runtime-filesystem')
    finally:
        archive.write_bytes(original)
    restored = build('activate-only', grant, 'return 0;', expected_archives=[archive])
    observe(restored, b'')
finally:
    catalog.write_bytes(original_catalog)

# Keep the relocation source-free and the producing stage's archive unchanged.
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
print(len(cases), 'lexical pathname pairs passed through the relocated Runtime 2 archive', flush=True)

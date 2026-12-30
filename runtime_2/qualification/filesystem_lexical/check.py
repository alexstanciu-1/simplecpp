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

def build(name, dependencies, source, reject=None, expected_archives=None, *, general_api=True, suffix='phs'):
    folder = work/name
    app = folder/'app'
    app.mkdir(parents=True, exist_ok=True)
    main = f'main.{suffix}'
    (app/'module.json').write_text(json.dumps(dict(name='app', sources=[main],
                                                    general_api=general_api, dependencies=dependencies)))
    (app/main).write_text(source)
    return run_build(app, folder, reject, expected_archives)

def observe(program, expected):
    run = subprocess.run([program], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0,expected,b''), run

def launch(project, *, output=b'', reject=None):
    run = subprocess.run([compiler, stage/'scpp', 'run', project], capture_output=True, timeout=30)
    if reject is not None:
        assert run.returncode == 1 and run.stdout == b'' and reject.encode() in run.stderr, run
        print(project.name, run.stderr.decode().strip(), flush=True)
        return
    assert (run.returncode, run.stdout, run.stderr) == (0, output, b''), run

preview = 'echo fs_basename("abc/def");'
build('no-import', {}, preview, 'Unknown function: fs_basename')
build('missing-grant', grant, preview, 'Unknown submodule: runtime::filesystem')

provider = work/'source-library'
provider.mkdir()
(provider/'module.json').write_text(json.dumps(dict(name=module_name, kind='library', sources=['provider.phs'])))
shutil.copyfile(repo/'runtime_2/filesystem/lexical.phs', provider/'provider.phs')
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


# Publish an independently valid ordinary package with a different result type.
wrong = work/'wrong-library'
wrong.mkdir()
shutil.copyfile(work/'detached-source/module.json', wrong/'module.json')
source = (repo/'runtime_2/filesystem/lexical.phs').read_text()
(wrong/'provider.phs').write_text(source.replace('basename(const string &$path): string', 'basename(const string &$path): int')
                                 .replace('return substr($path, $begin);', 'return $begin;'))
run_build(wrong, work/'wrong-publish')

# Only this disposable trusted catalog selects the source roles.
runtime['modules']['filesystem'] = 'filesystem'
try:
    catalog.write_text(json.dumps(runtime))
    build('installed-without-activation', {}, preview, 'Unknown function: fs_basename')
    build('php-without-activation', {}, 'echo basename("abc/def");', 'Unknown function: basename')
    build('ordinary-with-installed-catalog', ordinary, preview, 'Unknown function: fs_basename')
    foreign = work/'foreign'
    foreign.mkdir()
    (foreign/'module.json').write_text(json.dumps(dict(name='runtime', modules={'filesystem':str(relocation)})))
    foreign_grant = {'runtime': {'path': str(foreign), 'modules': ['filesystem']}}
    build('foreign-activation', foreign_grant, preview, 'runtime_2 supports ordinary scalar libraries only')
    for operation in ('fs_get', 'file_get_contents', r'filesystem\basename'):
        build('unbound-'+operation.replace('\\', '-'), grant, f'echo {operation}("abc/def");', f'Unknown function: {operation}')

    paired_php = r'if (basename("dir/a\0suffix") !== "a\0suffix" || dirname("dir/file") !== "dir") { return 5; }'
    program = build('php', grant, paired_php, expected_archives=[archive], general_api=False)
    observe(program, b'')
    build('php-general-denial', grant, preview, 'Unknown function: fs_basename', general_api=False)
    program = build('general', grant, preview + 'echo fs_dirname("//leaf");', expected_archives=[archive])
    observe(program, b'def//')
    imported = r'use function fs_basename as leaf; echo leaf("abc/def"), \dirname("//leaf");'
    program = build('exact-lookup', grant, imported, expected_archives=[archive])
    observe(program, b'def//')
    build('exact-lookup-without-activation', {}, imported, 'Unknown function import: fs_basename')
    build('wrong-arity', grant, 'echo basename("a/b", "b");', 'Argument count mismatch for function: basename')

    json_package = stage/'runtime_2/json'
    json_interface, = json_package.glob('*/interface.json')
    json_archive, = [json_interface.parent/(digest+'.a') for digest in json.loads(json_interface.read_text())['archives']]
    combined = {'runtime': {'modules': ['filesystem', 'json']}}
    program = build('json-text-filesystem', combined,
                    'echo json_encode(basename("abc/def")), ":", dirname("//child"), ":", strlen("science");',
                    expected_archives=[archive, json_archive])
    observe(program, b'"def"://:7')

    for suffix in ('cpp', 'js', 'py'):
        source = ('if fs_basename("abc/def") != "def" or fs_dirname("//leaf") != "//":\n    return 1\nreturn 0\n'
                  if suffix == 'py' else
                  'if (fs_basename("abc/def") != "def" || fs_dirname("//leaf") != "//") { return 1; } return 0;')
        with_general = suffix != 'cpp'
        program = build('flavor-'+suffix, grant, source, expected_archives=[archive], general_api=with_general, suffix=suffix)
        observe(program, b'')
        if with_general:
            build('general-denied-'+suffix, grant, source, 'Unknown function: fs_basename', general_api=False, suffix=suffix)
            build('php-denied-'+suffix, grant, source.replace('fs_basename','basename'),
                  'Unknown function: basename', suffix=suffix)

    launched = work/'general/app'
    launch(launched, output=b'def//')
    launched_manifests = list((launched/'.scpp/debug/compiler').rglob('llvm-manifest.json'))
    assert any(str(archive) in json.loads(file.read_text()).get('link_inputs', []) for file in launched_manifests), launched_manifests

    queue = work/'queue'
    shutil.copytree(repo/'examples/queue-report', queue)
    launch(queue, reject='Unknown function: fs_get')

    original = archive.read_bytes()
    try:
        archive.unlink()
        launch(launched, reject='Missing or stale archive for runtime-filesystem')
        archive.write_bytes(original[:-1]+bytes([original[-1]^1]))
        launch(launched, reject='Missing or stale archive for runtime-filesystem')
    finally:
        archive.write_bytes(original)
    launch(launched, output=b'def//')

    package.rename(work/'installed-filesystem')
    try:
        launch(launched, reject=f'Missing module manifest: {package}')
        shutil.copytree(work/'wrong-publish/bin', package)
        launch(launched, reject='Incompatible Runtime 2 filesystem lexical exports')
    finally:
        if package.exists():
            shutil.rmtree(package)
        (work/'installed-filesystem').rename(package)
    launch(launched, output=b'def//')

    redirected = package.with_name('filesystem-other')
    package.rename(redirected)
    try:
        runtime['modules']['filesystem'] = redirected.name
        catalog.write_text(json.dumps(runtime))
        launch(launched, reject='Expected an installed Runtime 2 filesystem archive')
    finally:
        redirected.rename(package)
        runtime['modules']['filesystem'] = 'filesystem'
        catalog.write_text(json.dumps(runtime))
    launch(launched, output=b'def//')

    project_manifest = launched/'module.json'
    original_app = project_manifest.read_bytes()
    try:
        project = json.loads(original_app)
        project['dependencies'] = {}
        project_manifest.write_text(json.dumps(project))
        launch(launched, reject='Unknown function: fs_basename')
    finally:
        project_manifest.write_bytes(original_app)
    main = launched/'main.phs'
    original_source = main.read_text()
    try:
        main.write_text(original_source.replace('abc/def', 'abc/edited'))
        launch(launched, output=b'edited//')
    finally:
        main.write_text(original_source)
    launch(launched, output=b'def//')
    fresh = build('general-fresh', grant, original_source, expected_archives=[archive])
    observe(fresh, b'def//')
finally:
    catalog.write_bytes(original_catalog)

assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
print(len(cases), 'lexical pathname pairs passed through the relocated Runtime 2 archive', flush=True)

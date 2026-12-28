"""Qualify the installed Runtime 2 JSON scalar role from a disposable stage."""

import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
compiler = os.getenv('PHP', 'php8.5')
facts = stage / 'compiler/metadata/linux-x86_64.json'
config = work / 'config.json'
package = stage / 'runtime_2/json'
grant = {'runtime': {'modules': ['json']}}
ordinary = {'runtime-json': {'path': str(package)}}
preview = 'echo json_encode("value");'

def save(path, data):
    path.write_text(json.dumps(data))

def compile_project(project, name, reject=None):
    cmd = [compiler, stage/'compiler/main.php', 'build', project, facts,
           work/name/'gen', work/name/'bin', config, '--ir-llvm']
    run = subprocess.run(cmd, capture_output=True, text=True, timeout=30)
    if reject is not None:
        assert run.returncode == 1 and reject in run.stderr and 'Fatal error' not in run.stderr, run
        print(name, run.stderr.strip(), flush=True)
        return
    assert run.returncode == 0, run
    report = json.loads(run.stdout)
    print(name, 'passed compilation', flush=True)
    return report

def build(name, dependencies, source, reject=None, expected_archives=None):
    project = work/name/'app'
    project.mkdir(parents=True, exist_ok=True)
    save(project/'module.json', dict(name='app', sources=['main.phs'], dependencies=dependencies))
    (project/'main.phs').write_text(source)
    report = compile_project(project, name, reject)
    if reject is not None:
        return
    manifest = json.loads(Path(report['manifest']).read_text())
    assert report['native']['cpp_objects'] == 0
    assert not any(manifest[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources'))
    program = Path(report['native']['executable'])
    linkage = subprocess.check_output(['readelf', '-d', program], text=True)
    assert re.findall(r'\(NEEDED\).*?\[(.*?)\]', linkage) == ['libc.so.6'], linkage
    if expected_archives is not None:
        assert set(map(Path, manifest['link_inputs'])) == set(expected_archives), manifest['link_inputs']
    return program

def observe(program, expected):
    run = subprocess.run([program], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run

save(config, dict(runtime_provider='runtime_2', cxx='clang', flags=['-O1'], cache=str(work/'cache')))
build('core-no-import', {}, preview, 'Unknown function: json_encode')

pin = (package/'module.json').read_bytes()
generation = package/json.loads(pin)['publication']
interface = json.loads((generation/'interface.json').read_text())
flag_export = interface['functions'][r'json\encode_nullable_bool']
assert flag_export['abi'] == 'ordinary-v2'
assert flag_export['parameters'] == [dict(name='value', mode='readonly_reference', type='nullable<bool_t>')]
archive, = [generation/(digest+'.a') for digest in interface['archives']]
source = stage/'json'
source.rename(stage/'json-detached')
try:
    program = build('preview', grant, preview, expected_archives=[archive])
    observe(program, b'"value"')
finally:
    (stage/'json-detached').rename(source)
build('private-export', grant, r'echo json\encode_string("value");', 'Unknown function: json\\encode_string')
build('decode-unavailable', grant, 'echo json_decode("null");', 'Unknown function: json_decode')
build('private-float-formatter', grant, 'echo json_finite_decimal(0.5);', 'Unknown function: json_finite_decimal')
compile_project(source, 'untrusted-json-source', 'Unknown function: json_finite_decimal')
for name, text, reject in [
    ('untyped-null', 'echo json_encode(null);', 'Unsupported first argument type for json_encode'),
    ('unlisted-narrow', 'echo json_encode((byte)42);', 'Unsupported first argument type for json_encode'),
]:
    build(name, grant, text, reject)
build('ordinary-role-absent', ordinary, preview, 'Unknown function: json_encode')
build('ordinary-literal', ordinary, r'echo json\encode_string("value");', 'Reference argument requires stable variable storage')
program = build('ordinary-local', ordinary, r'$input string = "value"; echo json\encode_string($input);',
                expected_archives=[archive])
observe(program, b'"value"')

# A project-owned catalog can load an archive, with no authority to bind the role.
catalog = work/'project-runtime'
catalog.mkdir()
save(catalog/'module.json', dict(name='runtime', modules={'json': str(package)}))
build('project-runtime', {'runtime': {'path': str(catalog), 'modules': ['json']}}, preview, 'runtime_2 supports ordinary scalar libraries only')

flags = r'''function temporary(?bool $value): ?bool {
    echo "call:";
    return $value;
}
$b ?bool=null;
echo json_encode($b), "|";
$b=false;
echo json_encode($b), "|";
$b=true;
echo json_encode($b), "|";
echo json_encode(temporary(null)), "|", json_encode(temporary(false)), "|", json_encode(temporary(true));
return 0;'''
program = build('nullable-bool', grant, flags, expected_archives=[archive])
observe(program, b'null|false|true|call:null|call:false|call:true')
build('ordinary-nullable-bool-role-absent', ordinary, flags, 'Unknown function: json_encode')

float_stream = r'''function render(float $value): void {
    $nullable ?float=$value;
    $direct string="direct";
    $optional string="optional";
    take($direct,$error,$ok)=json_encode($value);
    take($optional,$nullableError,$nullableOk)=json_encode($nullable);
    if ($ok && $nullableOk && !$error && !$nullableError) {
        echo $direct,"|",$optional,"\n";
    } else {
        $message string="json_encode: non-finite float is not supported";
        if (!$ok && !$nullableOk && $error && $nullableError && $direct==="direct" && $optional==="optional"
            && $error->get_message()===$message && $nullableError->get_message()===$message) {
            echo "failed|failed\n";
        } else { echo "unexpected\n"; }
    }
}
render(0.1); render(-0.0); render(5e-324); render(1e-4); render(1e-5); render(1e16); render(1e17);
$absent ?float=null;
echo json_encode($absent),"\n";
$large=1.0e308*2.0;
render($large); render(-$large); render($large-$large); render(1.25);
return 0;'''
program = build('json-binary64-stream', grant, float_stream, expected_archives=[archive])
observations = [format(value, '.17g') for value in (0.1, -0.0, 5e-324, 1e-4, 1e-5, 1e16, 1e17)]
expected = ''.join(f'{value}|{value}\n' for value in observations)
observe(program, (expected + 'null\n' + 'failed|failed\n'*3 + '1.25|1.25\n').encode())

scalars = (stage/'json_scalars.phs').read_text()
program = build('preview-scalars', grant, scalars, expected_archives=[archive])
observe(program, b'-42|true|-0.5')

boundaries = r'''function choose(bool $present): ?string {
    if (!$present) {return null;}
    return "a heap-sized input with \" and /";
}
function word(): ?int {return -9223372036854775807-1;}
echo json_encode(-9223372036854775807-1), "|", json_encode(9223372036854775807), "|";
echo json_encode(false), "|", json_encode(choose(false)), "|", json_encode(word()), "|";
$t ?string="a heap-sized input with \" and /";
echo json_encode($t), "|", ($t ?? "lost"), "|", json_encode(choose(true));
return 0;'''
program = build('scalar-boundaries', grant, boundaries, expected_archives=[archive])
observe(program, b'-9223372036854775808|9223372036854775807|false|null|-9223372036854775808'
                 rb'|"a heap-sized input with \" and /"|a heap-sized input with " and /|"a heap-sized input with \" and /"')

byte_case = r'''$bytes string = "";
for ($i=0; $i<256; ++$i) { $bytes .= chr($i); }
$kept string = "keep";
take($kept,$err,$ok) = json_encode($bytes);
if (!$ok || $err) { return 1; }
echo $kept, "\n";
echo json_encode("é 🌍"), "\n", json_encode(""), "\n";
return 0;'''
program = build('all-bytes', grant, byte_case, expected_archives=[archive])
encoded = json.dumps(''.join(map(chr, range(256))), ensure_ascii=False).encode('latin1')
encoded = re.sub(br'\\u([a-f0-9]{4})', lambda match: b'\\u' + match[1].upper(), encoded)
observe(program, encoded + '\n"é 🌍"\n""\n'.encode())

allocation_case = r'''$input string = "length to allocate and quote A\0B\\C";
$output string = "keep";
try {
    take($output, $error, $ok) = json_encode($input);
    if (!$ok || $error) { return 4; }
} finally { echo $output; }
return 0;'''
program = build('allocation', grant, allocation_case, expected_archives=[archive])
observe(program, br'"length to allocate and quote A\u0000B\\C"')

nullable_allocation = allocation_case.replace('$input string', '$input ?string').replace(
    'finally { echo $output; }', 'finally { echo isset($input), $output; }')
program = build('nullable-allocation', grant, nullable_allocation, expected_archives=[archive])
observe(program, br'true"length to allocate and quote A\u0000B\\C"')

float_allocation = r'''$input ?float=-1.7976931348623157e308;
$output string="keep";
try {
    take($output,$error,$ok)=json_encode($input);
    if (!$ok || $error) {return 1;}
} finally { echo isset($input),$output; }
return 0;'''
program = build('float-allocation', grant, float_allocation, expected_archives=[archive])
observe(program, b'true-1.7976931348623157e+308')

# A trusted grant inside a published library carries the archive after relocation.
wrapper = work/'source-library'
wrapper.mkdir()
save(wrapper/'module.json', dict(name='wrapper', kind='library', sources=['codec.phs'], dependencies=grant))
for name, signature, reject in [
    ('nullable-bool-value', 'function unsupported(?bool $input): bool { return true; }', 'Unsupported export parameter'),
    ('nullable-bool-write', 'function unsupported(?bool &$input): bool { return true; }', 'Unsupported export parameter'),
    ('nullable-bool-result', 'function unsupported(): ?bool { return null; }', 'Unsupported export:'),
]:
    (wrapper/'codec.phs').write_text('export ' + signature)
    compile_project(wrapper, name, reject)
(wrapper/'codec.phs').write_text(
    'export function wrapped(const string &$input): result<string> { return json_encode($input); }\n'
    'export function wrapped_flag(const ?bool &$input): result<string> { return json_encode($input); }\n'
    'export function wrapped_number(const ?float &$input): result<string> { return json_encode($input); }')
report = compile_project(wrapper, 'publish-wrapper')
wrapper.rename(work/'detached-library')
relocation = work/'relocated-wrapper'
shutil.copytree(Path(report['interface']).parent.parent, relocation)
wrapper_dependencies = {'wrapper': {'path': str(relocation)}}
wrapper_interface, = relocation.glob('*/interface.json')
wrapper_artifacts = json.loads(wrapper_interface.read_text())['archives']
assert len(wrapper_artifacts) == 2 and archive.stem in wrapper_artifacts, wrapper_artifacts

# Use the same build location to test warm recovery, including its published binary.
program = work/'preview/bin/program'
image = program.read_bytes()
archive_bytes = archive.read_bytes()
try:
    archive.write_bytes(archive_bytes[:-1] + bytes([archive_bytes[-1] ^ 1]))
    build('preview', grant, preview, 'Missing or stale archive for runtime-json')
    assert program.read_bytes() == image
    observe(build('damaged-unused', {}, 'echo 42;', expected_archives=[]), b'42')
finally:
    archive.write_bytes(archive_bytes)

# A valid ordinary interface and digest still require the exact role signature.
wrong = json.loads((generation/'interface.json').read_text())
only = wrong['functions'][r'json\encode_string']
only['parameters'][0]['type'] = 'nullable<string>'
wrong_bytes = json.dumps(wrong).encode()
wrong_digest = hashlib.sha256(wrong_bytes).hexdigest()
wrong_generation = package/wrong_digest
shutil.copytree(generation, wrong_generation)
(wrong_generation/'interface.json').write_bytes(wrong_bytes)
try:
    save(package/'module.json', dict(name='runtime-json', kind='archive', publication=wrong_digest))
    build('inexact-signature', grant, preview, 'Incompatible Runtime 2 JSON scalar exports')
finally:
    (package/'module.json').write_bytes(pin)
    shutil.rmtree(wrong_generation)

detached = package.with_name('json-detached')
package.rename(detached)
try:
    build('preview', grant, preview, 'manifest')
    consumer = r'''$input string = "value"; echo wrapped($input);
$flag ?bool=null;
echo "|", wrapped_flag($flag);
$flag=false; echo "|", wrapped_flag($flag);
$flag=true; echo "|", wrapped_flag($flag);
$number ?float=null; echo "|", wrapped_number($number);
$number=0.1; echo "|", wrapped_number($number);'''
    relocated = build('consumer', wrapper_dependencies, consumer,
                      expected_archives=[wrapper_interface.parent/(digest+'.a') for digest in wrapper_artifacts])
    observe(relocated, b'"value"|null|false|true|null|0.10000000000000001')
    build('consumer', wrapper_dependencies, preview, 'Unknown function: json_encode')
finally:
    detached.rename(package)
recovered = build('preview', grant, preview, expected_archives=[archive])
assert recovered.read_bytes() == image
observe(recovered, b'"value"')
print('Runtime 2 installed JSON scalar role passed', flush=True)

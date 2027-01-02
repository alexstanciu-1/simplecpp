"""Qualify the installed nominal text decoder and companion with the native preview."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parent
REPO = ROOT.parents[2]
sys.path.insert(0, str(ROOT.parent))
import rollback


ROW = '''data struct Row { public readonly string $label; public string $note="no note"; }
function read_row(const string &$input): result<Row> { return json_decode_as<Row>($input); }
'''
ENTRY = r'''
function once(const string &$input): string { echo "read|"; return $input; }
$args=cli_arguments();
$input string=$args[1];
$dest Row={label:"previous",note:"previous note"};
$why Exception;
$ok=false;
$finished=false;
try {
    $incoming=once($input);
    take($dest,$why,$ok)=read_row($incoming);
    $finished=true;
} finally {
    if (!$finished) { echo "rollback:",$dest->label,"|",$dest->note; }
}
$input="replaced after decoding";
if (!$ok) echo $why->get_message(),"|",$why->get_file(),"|",$why->get_line(),"|";
echo $dest->label,"|",$dest->note;
'''
VALUES = [
    b'{"label":"managed content that exceeds inline storage"}', b'{"note":"","label":"binary\\u0000text"}',
    b'{}', b'{"note":"found before missing"}', b'{"label":null}', b'{"label":7}', b'{"label":"valid","note":null}',
    b'{"field":?}', b'{"a":1,"label":"valid"}', b'{"label":"valid","\\u006cabel"?}', b'{"label":"valid","note"?}',
    b'{"label":"valid"} trailing', b'[]', b'{"label":"\xff"}', b'', b'{', b'{"label":', b'{"label":"v",}',
    b'{"label":"v" ?', b'{"label":"v","note":"v" ', b'{"label":"v","note":"x\\q"}', b'{"label":"v","note":"\\uD800"}',
    b'{"label":"v","note":"x', b'{"label":"v","note"', b'{"label":"v" , ', b'{"label":"v", 12}', b'{"lab\\uSAVE":"v"}',
    b'{} trailing', b'  true ', b'?', b'{"label":"v","note":"\\ud83d\\ude00"}', b'{"x"?}', b'{"x"}', b'{"x"', b'{"x":   7}',
    b'{"x"  :    7}', b'{"x":', b'{"x":}', b'{"label":"v",', b'{"label":"v"', b'{"label":"v","note"', b'{"la\\u0000bel":"v"}',
]
OWNED = b'{"note":"a long optional note with \\u0065scapes and binary \\u0000","label":"a long owned primary text with \\uD83D\\uDE00"}'

PRIMITIVE_ROW = '''data struct Row {
    public readonly string $label;
    public readonly int $required;
    public readonly bool $flag;
    public string $note="no note";
    public int $weight=-17;
    public bool $active=true;
    public int $zero;
    public bool $zeroFlag;
}
function read_row(const string &$input): result<Row> { return json_decode_as<Row>($input); }
'''
PRIMITIVE_ENTRY = r'''data struct Envelope { public Row $row; public string $owner; }
$args=cli_arguments();
$input string=$args[1];
$dest Row={label:"previous owning nested label before decoding",required:19,flag:false,note:"previous owning nested note before decoding",weight:42,active:false};
$outer Envelope={row:$dest,owner:"previous owning envelope before decoding"};
$why Exception;
$ok=false;
$finished=false;
try {
  take($dest,$why,$ok)=read_row($input);
  if ($ok) $outer->row=move($dest);
  $finished=true;
} finally {
  if (!$finished) { echo "rollback:",$outer->owner,"|",$outer->row->label,"|",$outer->row->note; }
}
if (!$ok) echo $why->get_message(),"|",$why->get_file(),"|",$why->get_line(),"|";
echo $outer->owner,"|",$outer->row->label,"|",$outer->row->note,"|",$outer->row->required,"|",
     $outer->row->flag?"true":"false","|",$outer->row->weight,"|",$outer->row->active?"true":"false","|",
     $outer->row->zero,"|",$outer->row->zeroFlag?"true":"false";
'''

PRIMITIVE_OWNED = (b'{"label":"owned value longer than inline","required":-9223372036854775808,'
                   b'"flag":false,"note":"new owning note after escaped \\u0064igit"}')
PRIMITIVE_OVERFLOW = (b'{"label":"owned value longer than inline","note":"new owning note after escaped \\u0064igit",'
                      b'"flag":false,"required":9223372036854775808}')
PRIMITIVE_SHORT = b'{"label":"short","required":0,"flag":false}'
PRIMITIVE_ROLLBACK = (b'rollback:previous owning envelope before decoding|previous owning nested label before decoding'
                      b'|previous owning nested note before decoding')

VECTOR_ROW = '''data struct Row {
    public readonly vector<int> $numbers;
    public readonly vector<string> $words;
    public vector<int> $ordinary;
    public vector<string> $notes;
    public string $label="default";
    public int $weight=27;
    public bool $active=true;
}
function decoded(const string &$input):result<Row> { return json_decode_as<Row>($input); }
'''
VECTOR_ENTRY = r'''$args=cli_arguments();
$input string=$args[1];
$dest Row={numbers:[42],words:["previous managed value longer than inline"],label:"previous",weight:-11,active:false};
$error Exception;
$ok=false;
$finished=false;
try {
    take($dest,$error,$ok)=decoded($input);
    $finished=true;
} finally {
    if (!$finished) { echo "prior|",$dest->label,"|",$dest->numbers[0],"|",$dest->words[0]; }
}
echo "delivered|";
$input="input replaced after decode";
if (!$ok) echo $error->get_message(),"|",$error->get_file(),"|",$error->get_line(),"|";
echo $dest->label,"|",$dest->weight,"|",$dest->active?"true":"false","|";
foreach ($dest->numbers as $number) { echo $number,","; }
echo "|";
foreach ($dest->words as $word) { echo strlen($word),":",$word,","; }
echo "|";
foreach ($dest->ordinary as $number) { echo $number,","; }
echo "|";
foreach ($dest->notes as $word) { echo strlen($word),":",$word,","; }
'''
VECTOR_CASES = [
    b'{"numbers":[],"words":[]}',
    b'{"words":["raw","\\u0000","\\uD83D\\uDE00","heap contents long enough to own",""],"numbers":[0,-0,9223372036854775807,-9223372036854775808]}',
    b'{"notes":["before"],"ordinary":[5,0],"active":false,"label":"parsed","weight":12,"words":[],"numbers":[]}',
    b'{}',
    b'{"numbers":[]}',
    b'{"words":[]}',
    b'{"numbers":[],"words":[],"unseen": [false]}',
    b'{"numbers":[],"words":[],"\\u006eumbers" ?}',
    b'{"numbers":[],"words":[],"number" : 13}',
    b'{"numbers":[],"words":[]} trailing',
    b'{"numbers":null,"words":[]}',
    b'{"numbers":0,"words":[]}',
    b'{"numbers":?,"words":[]}',
    b'{"numbers":[1 2],"words":[]}',
    b'{"numbers":[1,],"words":[]}',
    b'{"numbers":[1,,2],"words":[]}',
    b'{"numbers":[1,"two"],"words":[]}',
    b'{"numbers":[1,true],"words":[]}',
    b'{"numbers":[1,[]],"words":[]}',
    b'{"numbers":[1,0e0],"words":[]}',
    b'{"numbers":[1,0.0],"words":[]}',
    b'{"numbers":[1,-0.0],"words":[]}',
    b'{"numbers":[1,01],"words":[]}',
    b'{"numbers":[1,1e-],"words":[]}',
    b'{"numbers":[1,1.],"words":[]}',
    b'{"numbers":[1,9223372036854775808],"words":[]}',
    b'{"numbers":[1,-9223372036854775809],"words":[]}',
    b'{"numbers":[1,0z],"words":[]}',
    b'{"numbers":[1,9223372036854775808x],"words":[]}',
    b'{"numbers":[1',
    b'{"numbers":[',
    b'{"numbers":[1,',
    b'{"numbers":[1,-',
    b'{"numbers":[],"words":null}',
    b'{"numbers":[],"words":false}',
    b'{"numbers":[],"words":?}',
    b'{"numbers":[],"words":["a" "b"]}',
    b'{"numbers":[],"words":["a",]}',
    b'{"numbers":[],"words":["a",true]}',
    b'{"numbers":[],"words":["a",[]]}',
    b'{"numbers":[],"words":["a","\\uD800"]}',
    b'{"numbers":[],"words":["a","\\q"]}',
    b'{"numbers":[],"words":["a","unterminated',
    b'{"numbers":[],"words":["a","\\u000"}',
    b'{"numbers":[],"words":["a","\\uFFFF","\\uD801\\uDC00"]}',
    b'{"numbers":[],"words":["a","\xff"]}',
    b'{"numbers":[],"words":["heap contents long enough to own"],"ordinary":[-1,2],"notes":[true]}',
    b'{"numbers":[],"words":["", "heap contents long enough to own"],"active":0}',
]

VECTOR_OWNED = (b'{"numbers":[-9223372036854775808,0,9],"words":["owned field containing \\u0000 and long suffix",'
                b'"second long text owner new"],"notes":["another long destination payload with Unicode \\ud83d\\ude00"],'
                b'"ordinary":[7,-11],"label":"a decoded heap label"}')
VECTOR_ROLLBACK = b'prior|previous|42|previous managed value longer than inline'


def run(args, *, check=True, input=None):
    result = subprocess.run(args, input=input, capture_output=True, timeout=30, env={**os.environ, 'XDEBUG_MODE': 'off'})
    if check and result.returncode:
        raise RuntimeError(f'{args} failed: {result.stderr.decode()}')
    return result


def project(work, key, entry, modules, row=None):
    app = work/key
    app.mkdir()
    sources = ['main.phs']
    if row:
        (app/'row.phs').write_text(row)
        sources.append('row.phs')
    (app/'module.json').write_text(json.dumps(dict(name=key, entry='main.phs', general_api=True, sources=sources,
        dependencies={'runtime': {'modules': modules}})))
    (app/'main.phs').write_text(entry)
    return app


def native(preview, project, work):
    generated = work/(project.name+'-native')
    report = json.loads(run(['php8.5', preview/'compiler/tests/incremental_executable.php', project, generated],
                            input=b'"run"\n').stdout)
    assert 'error' not in report, report
    bundle = json.loads(Path(report['manifest']).read_text())
    target = work/(project.name+'-reference')
    run(['clang++-18', '-std=c++23', '-O0', '-stdlib=libc++', '-I', preview/'runtime/generated/public',
         *[generated/path for path in bundle['translation_units']], *bundle['link_inputs'], '-o', target])
    return target


def binary(sdk, app, mode='debug'):
    flags = ['--release'] if mode == 'release' else []
    run([sdk/'scpp', 'build', app, *flags])
    return app/f'.scpp/{mode}/compiler/native/program'


def compare(runtime, reference, inputs):
    for value in inputs:
        actual = run([runtime, value], check=False)
        expected = run([reference, value], check=False)
        assert (actual.returncode, actual.stdout, actual.stderr) == (
            expected.returncode, expected.stdout, expected.stderr), (value, actual, expected)


def rejects(sdk, app, expected):
    result = run([sdk/'scpp', 'build', app], check=False)
    assert result.returncode and expected in result.stderr and b'Fatal error' not in result.stderr, result


def allocations(runtime, project, archive, provider, work, sanitize, *, label='text', cases=None, partial_output=b'read|'):
    if cases is None:
        cases = [(OWNED, b'read|rollback:previous|previous note')]
    manifest = json.loads((project/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
    assert str(archive) in manifest['link_inputs']
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    libraries = run(['readelf', '-d', runtime]).stdout
    assert libraries.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries

    ir = [provider/(Path(member).stem+'.ll') for member in run(['ar', 't', archive]).stdout.decode().splitlines()]
    probe = work/('rollback-'+label)
    probe.mkdir()
    (probe/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    original = rollback.PROBE
    try:
        rollback.PROBE = original.replace('sub i64 %args, 1', 'sub i64 %args, 2').replace(
            '@subject(i32 1, ptr %argv)', '@subject(i32 2, ptr %argv)')
        executable = rollback.compile_probe(probe, probe, sanitize, ir)
    finally:
        rollback.PROBE = original
    for value, previous in cases:
        normal = run([executable, value])
        total, live = struct.unpack('<qq', normal.stderr)
        assert total and live == 0 and normal.stdout == run([runtime, value]).stdout
        preserved = 0
        for ordinal in range(1, total+1):
            failed = run([executable, value]+['x']*ordinal, check=False)
            assert failed.returncode == 1 and failed.stderr[:-16] == b'allocation_failed\n', (ordinal, failed)
            attempts, live = struct.unpack('<qq', failed.stderr[-16:])
            assert live == 0 and attempts >= ordinal, (ordinal, attempts, live)
            after = partial_output and failed.stdout.startswith(partial_output) and normal.stdout.startswith(failed.stdout)
            assert failed.stdout in (b'', previous) or after, (ordinal, failed.stdout)
            preserved += failed.stdout == previous
        assert preserved > 0
        print(f'{label}: {total} counted denials, zero live blocks, {preserved} preserved the previous value in finally',
              flush=True)


def publish_wrapper(sdk, work, companion_pin):
    provider = work/'source-wrapper'
    provider.mkdir()
    (provider/'module.json').write_text(json.dumps(dict(name='wrapper', kind='library', sources=['wrapper.phs'],
        dependencies={'runtime': {'modules': ['json']}})))
    (provider/'wrapper.phs').write_text(ROW + r"""
export function read_label(const string &$input): result<string> {
    $decoded=read_row($input);
    if (!is_success($decoded)) return $decoded->error();
    $row Row=$decoded;
    return $row->label;
}
""")
    published = Path(os.fsdecode(run([sdk/'scpp', 'build', provider]).stdout.strip()))
    package = work/'detached wrapper'
    shutil.copytree(published, package)
    shutil.rmtree(provider)
    pin = json.loads((package/'module.json').read_text())['publication']
    interface = json.loads((package/pin/'interface.json').read_text())
    assert interface['requires']['runtime-json-structural'] == companion_pin
    client = work/'wrapper-client'
    client.mkdir()
    (client/'module.json').write_text(json.dumps(dict(name='client', entry='main.phs',
        dependencies={'wrapper': {'path': str(package)}})))
    (client/'main.phs').write_text(r"""$text='{"label":"wrapper-owned text"}'; echo read_label($text);""")
    return client


def verify_activation(sdk, work, package, pin, archive, interface, app, reference):
    scalar = project(work, 'independent-scalar-json', 'echo json_encode("value");', ['json'])
    boxed = project(work, 'independent-boxed-json', 'echo is_success(json_decode("null"))?"ok":"bad";', ['json'])
    wrapper = publish_wrapper(sdk, work, pin)
    assets = sdk/'runtime_2/json'
    base_pin = json.loads((assets/'module.json').read_text())['publication']
    base_interface = json.loads((assets/base_pin/'interface.json').read_text())
    [base_archive] = base_interface['archives']

    def verify_independent():
        for project, output in [(scalar, b'"value"'), (boxed, b'ok')]:
            assert run([binary(sdk, project)]).stdout == output
            manifest = json.loads((project/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
            assert manifest['link_inputs'] == [str(assets/base_pin/(base_archive+'.a'))], manifest
        assert run([binary(sdk, wrapper)]).stdout == b'wrapper-owned text'

    verify_independent()
    selector = package/'module.json'
    original = selector.read_bytes()
    nominal_manifest = app/'.scpp/debug/compiler/generated/llvm-manifest.json'

    # The same callable signature in a new verified generation changes the warm link inputs.
    contents = json.dumps(interface, separators=(',', ':')).encode()
    replacement = hashlib.sha256(contents).hexdigest()
    shutil.copytree(archive.parent, package/replacement)
    (package/replacement/'interface.json').write_bytes(contents)
    try:
        selector.write_text(json.dumps({**json.loads(original), 'publication': replacement}))
        compare(binary(sdk, app), reference, VALUES[:2])
        links = json.loads(nominal_manifest.read_text())['link_inputs']
        assert str(package/replacement/archive.name) in links and str(archive) not in links, links
        verify_independent()
    finally:
        selector.write_bytes(original)
    compare(binary(sdk, app), reference, VALUES[:2])
    healthy = nominal_manifest.read_bytes()
    assert str(archive) in json.loads(healthy)['link_inputs']

    def check_recovery(path, damaged, expected):
        before = path.read_bytes()
        try:
            if damaged is None:
                path.unlink()
            else:
                path.write_bytes(damaged)
            rejects(sdk, app, expected)
            assert nominal_manifest.read_bytes() == healthy
            verify_independent()
        finally:
            path.write_bytes(before)
        compare(binary(sdk, app), reference, VALUES[:2])
        assert nominal_manifest.read_bytes() == healthy

    check_recovery(selector, None, b'Missing module manifest')
    check_recovery(selector, b'{', b'Invalid module JSON')
    check_recovery(selector, json.dumps({**json.loads(original), 'publication': '0'*64}).encode(), b'Stale library interface')
    check_recovery(archive, archive.read_bytes()+b'damaged', b'Missing or stale archive')
    interface['requires']['collections'] = 'a'*64
    contents = json.dumps(interface, indent=4).encode()
    mismatched = hashlib.sha256(contents).hexdigest()
    shutil.copytree(archive.parent, package/mismatched)
    (package/mismatched/'interface.json').write_bytes(contents)
    check_recovery(selector, json.dumps({**json.loads(original), 'publication': mismatched}).encode(),
                   b'Incompatible Runtime 2 collections generation')

    catalog = sdk/'runtime_2/module.json'
    without_companion = json.loads(catalog.read_bytes())
    del without_companion['modules']['json-structural']
    check_recovery(catalog, json.dumps(without_companion).encode(), b'Missing installed Runtime 2 JSON structural reader')
    print('JSON-only scalar and boxed links and the detached wrapper survive missing, damaged and incompatible companions', flush=True)
    print('Warm nominal builds relink a new valid generation and preserve their bundle across failed pins', flush=True)


def verify_primitives(preview, installed, work, package, legacy_selector, archive, provider, sanitize):
    reference = native(preview, project(work, 'primitive-reference', PRIMITIVE_ENTRY, ['json'], PRIMITIVE_ROW), work)
    app = project(work, 'primitive-installed', PRIMITIVE_ENTRY, ['json'], PRIMITIVE_ROW)
    cases = [PRIMITIVE_OWNED, PRIMITIVE_OVERFLOW, PRIMITIVE_SHORT, b'{}', b'{"label":"x","required":0}',
             b'{"label":"x","flag":true}', b'{"label":"x","flag":true,"required":1,"\\u0072equired"?}',
             b'{"label":"x","flag":true,"unknown":?}', b'{"label":"binary\\u0000text","flag":true,"required":0}',
             b'{"label":"x","required":-']
    numbers = ('0', '-0', '9223372036854775807', '-9223372036854775808', '9223372036854775808',
               '-9223372036854775809', '0e+0', '00', '-00', '0.12', '-0.1', '-', '-x', '9e-', '9.',
               '', 'null', 'true', '"1"', '1a', '9'*600)
    for field in ('required', 'weight', 'zero'):
        prefix = '{"label":"x","flag":false,' + ('"required":0,' if field != 'required' else '')
        cases.extend(f'{prefix}"{field}":{value}}}'.encode() for value in numbers)
    for field in ('flag', 'active', 'zeroFlag'):
        prefix = '{"label":"x","required":0,' + ('"flag":false,' if field != 'flag' else '')
        cases.extend(f'{prefix}"{field}":{value}}}'.encode() for value in
                     ('true', 'false', 'trueish', 'false0', 'tru', 'fals', 'trUe', '', 'null', '12', '"true"', '[]', '?'))

    debug = binary(installed, app)
    explicit = project(work, 'explicit-primitive', PRIMITIVE_ENTRY, ['json', 'json-structural'], PRIMITIVE_ROW)
    for candidate in (debug, binary(installed, app, 'release'), binary(installed, explicit)):
        compare(candidate, reference, cases)
    print(f'{len(cases)} primitive cases match in debug, release, and explicit-companion builds', flush=True)
    allocations(debug, app, archive, provider, work, sanitize, label='primitive', partial_output=b'',
                cases=[(value, PRIMITIVE_ROLLBACK) for value in (PRIMITIVE_OWNED, PRIMITIVE_OVERFLOW, PRIMITIVE_SHORT)])

    old_text = project(work, 'legacy-text-companion', ENTRY, ['json'], ROW)
    text_ref = native(preview, old_text, work)
    selector = package/'module.json'
    current = selector.read_bytes()
    try:
        selector.write_bytes(legacy_selector)
        compare(binary(installed, old_text), text_ref, [*VALUES, OWNED])
        rejects(installed, app, b'no primitive schema export')
    finally:
        selector.write_bytes(current)
    compare(binary(installed, app), reference, cases[:3])
    print('Legacy text-only companion preserves text decoding and primitive clients recover on warm repin', flush=True)

    for name, field, modules in [
            ('narrow', 'int32 $field', ['json', 'numeric']), ('float', 'float $field', ['json']),
            ('nullable', '?bool $field', ['json']), ('nested', 'Other $field', ['json'])]:
        schema = ('data struct Other { public bool $ok; } '
                  f'data struct Rejected {{ public {field}; public bool $primitive; }}')
        app = project(work, 'primitive-reject-'+name, '$value=json_decode_as<Rejected>("{}");', modules, schema)
        rejects(installed, app, b'requires supported scalar data struct inputs' if name == 'nested' else b'No JSON decoder for Rejected::$field')


def verify_vectors(preview, installed, work, package, prior_selector, archive, provider, sanitize):
    reference = native(preview, project(work, 'vector-reference', VECTOR_ENTRY, ['json'], VECTOR_ROW), work)
    app = project(work, 'vector-installed', VECTOR_ENTRY, ['json'], VECTOR_ROW)
    explicit = project(work, 'vector-explicit', VECTOR_ENTRY, ['json', 'json-structural'], VECTOR_ROW)
    debug = binary(installed, app)
    late_failure = VECTOR_OWNED[:-1]+b',"weight":false}'
    for candidate in (debug, binary(installed, app, 'release'), binary(installed, explicit)):
        compare(candidate, reference, [*VECTOR_CASES, VECTOR_OWNED, late_failure])
    print(f'{len(VECTOR_CASES)+2} nominal vectors match in debug, release, and explicit-companion builds', flush=True)
    allocations(debug, app, archive, provider, work, sanitize, label='vector', partial_output=b'delivered|',
                cases=[(value, VECTOR_ROLLBACK) for value in (VECTOR_OWNED, late_failure, VECTOR_CASES[0])])

    selector = package/'module.json'
    current = selector.read_bytes()
    try:
        selector.write_bytes(prior_selector)
        rejects(installed, app, b'no sequence schema export')
        primitives = project(work, 'prior-primitive-pin', PRIMITIVE_ENTRY, ['json'], PRIMITIVE_ROW)
        expected = work/'primitive-reference-reference'
        compare(binary(installed, primitives), expected, [PRIMITIVE_OWNED, PRIMITIVE_OVERFLOW, PRIMITIVE_SHORT])
    finally:
        selector.write_bytes(current)
    compare(binary(installed, app), reference, VECTOR_CASES[:3])
    print('The previous primitive package still serves scalar records and warm vector builds recover on repin', flush=True)

    for name, row in [
            ('bool', VECTOR_ROW.replace('vector<int> $ordinary', 'vector<bool> $ordinary')),
            ('default', VECTOR_ROW.replace('vector<int> $ordinary;', 'vector<int> $ordinary=[];')),
            ('default-text', VECTOR_ROW.replace('vector<string> $notes;', 'vector<string> $notes=["note"];'))]:
        denied = project(work, 'denied-vector-'+name, VECTOR_ENTRY, ['json'], row)
        rejects(installed, denied, b'requires supported scalar or vector data struct inputs')
    direct = project(work, 'private-stage-name',
                     'function invalid(scpp_json_nominal_sequence_stage $stage): void {}',
                     ['json', 'json-structural'])
    rejects(installed, direct, b'Unknown or unsupported parameter type: scpp_json_nominal_sequence_stage')
    raw = project(work, 'private-stage-reader', r'$status=json_nominal\decode_sequence_fields("{}");',
                  ['json', 'json-structural'])
    rejects(installed, raw, b'Unknown function')
    fake = work/'ordinary-companion-copy'
    shutil.copytree(package, fake)
    ordinary = project(work, 'ordinary-companion-import', '$value=1;', ['json'])
    manifest_file = ordinary/'module.json'
    manifest = json.loads(manifest_file.read_text())
    manifest['dependencies']['runtime-json-structural'] = {'path': str(fake)}
    manifest_file.write_text(json.dumps(manifest))
    rejects(installed, ordinary, b'Expected an installed Runtime 2 JSON structural reader')

    # A self-consistent interface hash cannot grant a different stage shape.
    pin = json.loads(current)['publication']
    interface = json.loads((package/pin/'interface.json').read_text())
    interface['records']['scpp_json_nominal_sequence_stage']['fields'].reverse()
    damaged = (json.dumps(interface)+'\n').encode()
    changed = hashlib.sha256(damaged).hexdigest()
    shutil.copytree(package/pin, package/changed)
    (package/changed/'interface.json').write_bytes(damaged)
    try:
        selector.write_text(json.dumps({**json.loads(current), 'publication': changed}))
        rejects(installed, app, b'Invalid Runtime 2 inline record interface')
    finally:
        selector.write_bytes(current)
    compare(binary(installed, app), reference, VECTOR_CASES[:3])


def qualify(preview, work, sanitize):
    sdk = work/'staging'
    run(['bash', REPO/'runtime_2/stage.sh', sdk])
    run(['php8.5', sdk/'compiler/metadata/publish.php', sdk/'compiler/generated', '--profile=private-boxed-json-proof-v1'])
    run(['php8.5', sdk/'publish_text.php'])
    run(['php8.5', sdk/'publish_json.php'])
    main_pin_before = (sdk/'runtime_2/json/module.json').read_bytes()
    source = sdk/'json/nominal_text.phs'
    current_source = source.read_text()
    selectors = []
    installed_selector = sdk/'runtime_2/json-structural/module.json'
    try:
        for hidden in [('primitive', 'sequence'), ('sequence',)]:
            old_source = current_source
            for kind in hidden:
                old_source = old_source.replace(f'export function decode_{kind}_fields', f'function decode_{kind}_fields')
            source.write_text(old_source)
            run(['php8.5', sdk/'publish_json_structural.php'])
            selectors.append(installed_selector.read_bytes())
    finally:
        source.write_text(current_source)
    legacy_selector, prior_selector = selectors
    run(['php8.5', sdk/'publish_json_structural.php'])
    assert (sdk/'runtime_2/json/module.json').read_bytes() == main_pin_before
    edits = work/'schema-edits'
    edits.mkdir()
    run(['php8.5', REPO/'compiler/tests/decoder_schema_edits.php', edits, sdk])
    provider_ir = work/'provider-ir'
    shutil.copytree(sdk/'json-structural-build/library-llvm', provider_ir)
    installed = work/'detached SDK'
    sdk.rename(installed)
    for name in ('json-build', 'json-structural-build', 'json'):
        shutil.rmtree(installed/name)
    package = installed/'runtime_2/json-structural'
    pin = json.loads((package/'module.json').read_text())['publication']
    interface = json.loads((package/pin/'interface.json').read_text())
    [digest] = interface['archives']
    archive = package/pin/(digest+'.a')
    assert 'collections' in interface['requires']
    functions = interface['functions']
    text_export = 'json_nominal\\decode_fields'
    primitive_export = 'json_nominal\\decode_primitive_fields'
    sequence_export = 'json_nominal\\decode_sequence_fields'
    assert set(functions) == {text_export, primitive_export, sequence_export}
    for selected, rows in [(legacy_selector, [text_export]), (prior_selector, [text_export, primitive_export])]:
        previous = json.loads((package/json.loads(selected)['publication']/'interface.json').read_text())
        assert previous['functions'] == {row: functions[row] for row in rows}
        assert not previous.get('records')
    assert interface['records'] == {'scpp_json_nominal_sequence_stage': {
        'storage': 'inline-readonly-managed-v1',
        'fields': [['text', 'vector<string>'], ['words', 'vector<int64>'], ['spans', 'vector<int64>']]}}
    for name, signature in functions.items():
        expected = (('ordinary-inline-record-v1', 'result<scpp_json_nominal_sequence_stage>') if name == sequence_export
                    else ('ordinary-v2', 'result<vector<string>>'))
        assert (signature['abi'], signature['result']) == expected
        assert [(parameter['type'], parameter['mode']) for parameter in signature['parameters']] == [
            (kind, 'readonly_reference') for kind in ('string', 'vector<string>', 'vector<string>', 'vector<int64>')]

    both = ['json', 'json-structural']
    reference = native(preview, project(work, 'nominal-reference', ENTRY, ['json'], ROW), work)
    app = project(work, 'nominal-installed', ENTRY, ['json'], ROW)
    debug = binary(installed, app)
    release = binary(installed, app, 'release')
    for candidate in (debug, release):
        compare(candidate, reference, [*VALUES, OWNED])
    print(f'{len(VALUES)+1} nominal cases match in debug and release', flush=True)
    allocations(debug, app, archive, provider_ir, work, sanitize)

    fields = ''.join(f'public string $f{i};' if i < 63 else f'public readonly string $f{i};' for i in range(65))
    wide_row = f'data struct Row {{ {fields} }}\n' + ROW.split('\n')[1] + '\n'
    wide_entry = ENTRY.replace('label:"previous",note:"previous note"', 'f63:"previous",f64:"previous note"').replace(
        '->label','->f63').replace('->note','->f64')
    wide_cases = [b'{"f63":"left","f64":"right"}', b'{"f64":"right"}',
                  b'{"f63":"left","f64":"right","\\u006663"?}', b'{"f63":"left","f64":"right","f64"?}']
    wide_reference = native(preview, project(work, 'wide-reference', wide_entry, ['json'], wide_row), work)
    wide = project(work, 'wide-installed', wide_entry, ['json'], wide_row)
    compare(binary(installed, wide), wide_reference, wide_cases)
    print('Two nominal schema mask words preserve required fields and duplicate precedence', flush=True)

    explicit = project(work, 'explicit-companion', ENTRY, both, ROW)
    compare(binary(installed, explicit), reference, VALUES[:3])
    rejects(installed, project(work, 'requires-json', ENTRY, ['json-structural'], ROW), b'requires runtime::json')
    rejects(installed, project(work, 'no-vector-root', 'json_decode_as<vector<Row>>("[]");', ['json'], ROW),
            b'requires a concrete data record type')
    rejects(installed, project(work, 'no-nullable-input', ENTRY, ['json'], ROW.replace('string $note', '?string $note')),
            b'No JSON decoder for Row::$note')
    verify_activation(installed, work, package, pin, archive, interface, app, reference)
    verify_primitives(preview, installed, work, package, legacy_selector, archive, provider_ir, sanitize)
    verify_vectors(preview, installed, work, package, prior_selector, archive, provider_ir, sanitize)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-json-nominal-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)

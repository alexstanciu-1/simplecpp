"""Cross transitive source and binary dependencies in a disposable standalone installation."""
import json
import os
from pathlib import Path
import shutil
import subprocess


def launcher_archive(work, command, save):
    provider = work/'launcher provider'
    client = work/'launcher archive client'
    provider.mkdir()
    client.mkdir()
    save(provider/'module.json', dict(name='support', kind='library', sources=['ops.phs']))
    (provider/'ops.phs').write_text('export function copy_one<T>(T $x):T {return $x;}')
    (client/'main.phs').write_text('echo copy_one<string>("a text value longer than inline storage");')

    def invoke(*args, environment=None):
        return subprocess.run([*command, *args], cwd=work, env=environment,
                              text=True, capture_output=True, timeout=30)

    def use(path):
        save(client/'module.json', dict(name='client', sources=['main.phs'],
                                      dependencies={'support': {'path': path}}))

    use('../launcher provider')
    expected = (0, 'a text value longer than inline storage', '')
    source = invoke('run', client)
    assert (source.returncode, source.stdout, source.stderr) == expected, source
    built = invoke('build', provider)
    assert built.returncode == 0 and not built.stderr, built
    archive = work/'launcher relocated archive'
    shutil.copytree(provider/'build/debug'/provider.name, archive)
    provider.rename(work/'launcher detached provider')
    assert {file.suffix for file in archive.rglob('*') if file.is_file()} == {'.a', '.json'}
    use('../launcher relocated archive')
    installed = invoke('run', client)
    assert (installed.returncode, installed.stdout, installed.stderr) == expected, installed
    [linked] = archive.rglob('*.a')
    manifest = json.loads((client/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(linked)]
    assert not any(manifest[key] for key in ('native_sources', 'helper_calls', 'support_sources'))

    executable = client/'build/debug'/client.name
    previous = executable.stat().st_mtime_ns, executable.read_bytes()
    warm = invoke('run', client)
    assert (warm.returncode, warm.stdout, warm.stderr) == expected, warm
    assert (executable.stat().st_mtime_ns, executable.read_bytes()) == previous
    assert not list(client.rglob('*.cpp'))

    no_tools = work/'launcher empty PATH'
    no_tools.mkdir()
    failed = invoke('run', client, '--diagnostics=json', environment=dict(os.environ, PATH=str(no_tools)))
    assert failed.returncode == 1 and not failed.stdout, failed
    assert json.loads(failed.stderr)['diagnostics'][0]['message'] == 'Native executable not found: clang', failed
    assert (executable.stat().st_mtime_ns, executable.read_bytes()) == previous


def launcher_arguments(work, command, save):
    app = work/'launcher arguments'
    app.mkdir()
    save(app/'module.json', dict(name='args', general_api=True, entry='main.phs', sources=['main.phs', 'helper.phs']))
    (app/'helper.phs').write_text('function snapshot():vector<string> {return cli_arguments();}')
    (app/'main.phs').write_text('''
        cli_arguments();
        $first = snapshot();
        $second = cli_arguments();
        if (count($first) !== 4 || count($first) !== cli_argument_count() || $first[0] !== $second[0]) {return 1;}
        $first[1] = "changed";
        echo $second[1], "|", $second[2], "|", $second[3];
    ''')
    long = b'an argument longer than inline text with raw bytes \xff'
    result = subprocess.run([*command, 'run', app, '--', long, b'', b'--release'],
                            capture_output=True, timeout=30)
    assert (result.returncode, result.stdout, result.stderr) == (0, long + b'||--release', b''), result
    assert not list(app.rglob('*.cpp'))


def launcher_environment(work, command, save):
    app = work/'launcher environment'
    app.mkdir()
    save(app/'module.json', dict(name='environment', general_api=True, sources=['main.phs']))
    source = app/'main.phs'
    source.write_text('''
        $held string = "keep";
        $first = getenv("SCPP_RUNTIME_2_TEST_ENV");
        $second = env_get("SCPP_RUNTIME_2_TEST_ENV");
        if (is_success($first) !== is_success($second)) {return 1;}
        $explicit = (string)$second;
        if (take($held, $found) = $first) {
            if ($explicit !== $held) {return 2;}
            echo "present|", $second;
        }
        else {
            if ($explicit !== "" || $second !== false) {return 3;}
            echo "absent|", $held, $second;
        }
    ''')
    env = dict(os.environ)
    env.pop('SCPP_RUNTIME_2_TEST_ENV', None)

    def invoke(chosen):
        return subprocess.run([*command, 'run', app], env=chosen, capture_output=True, timeout=30)

    absent = invoke(env)
    assert (absent.returncode, absent.stdout, absent.stderr) == (0, b'absent|keep', b''), absent
    for value in (b'', b'a long environment value with a raw byte \xff'):
        present = invoke(dict(env, SCPP_RUNTIME_2_TEST_ENV=value))
        assert (present.returncode, present.stdout, present.stderr) == (0, b'present|' + value, b''), present

    source.write_text(r'''
        $held string = "keep";
        try {take($held) = getenv("SCPP_RUNTIME_2_TEST_ENV\0suffix");}
        finally {echo $held;}
    ''')
    invalid = invoke(dict(env, SCPP_RUNTIME_2_TEST_ENV='valid prefix'))
    assert (invalid.returncode, invalid.stdout, invalid.stderr) == (1, b'keep', b'environment name must not contain NUL\n'), invalid

    save(app/'module.json', dict(name='environment', general_api=True, entry='main.phs',
                                 sources=['main.phs', 'environment.phs']))
    (app/'environment.phs').write_text("""
        function authored_text(int $mode):result_or_false<string> {
            echo "P";
            if ($mode < 0) return false_sentinel;
            if ($mode === 0) return "";
            return "managed payload from an authored producer";
        }
        function forward_environment(const string &$name):result_or_false<string> {
            try {echo "E"; return env_get($name);}
            finally {echo "F";}
        }
        function cancel_pending(int $divisor):result_or_false<string> {
            try {return authored_text(1);}
            finally {echo "X"; echo 1/$divisor;}
        }
    """)
    source.write_text(r'''
        $name="SCPP_RUNTIME_2_TEST_ENV";
        $r=forward_environment($name);
        $held string=""; take($held, $found)=$r;
        $missing="SCPP_RUNTIME_2_TEST_ENV\0suffix";
        $stay string = "";
        try {
            $no=authored_text(-1); echo $no===false;
            $empty=authored_text(0); echo is_success($empty),"/",(string)$empty;
            take($stay)=authored_text(1); echo "|",$stay,"|";
            echo $found,"/",$held,"|";
            take($stay)=forward_environment($missing);
        } finally {echo $stay;}
    ''')
    for value, held in [(None, b'false/'), (b'', b'true/'),
                        (b'a retained environment value \xff', b'true/a retained environment value \xff')]:
        run = invoke(env if value is None else dict(env, SCPP_RUNTIME_2_TEST_ENV=value))
        expected = (b'EFPtruePtrue/P|managed payload from an authored producer|' + held
                    + b'|EFmanaged payload from an authored producer')
        assert (run.returncode, run.stdout, run.stderr) == (1, expected, b'environment name must not contain NUL\n'), run

    source.write_text("""
        $held string = "";
        take($held)=authored_text(1);
        try {take($held)=cancel_pending(0);}
        finally {echo "|",$held;}
    """)
    cancelled = invoke(env)
    assert (cancelled.returncode, cancelled.stdout, cancelled.stderr) == (
        1, b'PPX|managed payload from an authored producer', b'division_by_zero\n'), cancelled


def units(work, name):
    return {p.name:p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll')}


def libraries(work, app, module, check, build, save):
    words=work/'words'
    labels=work/'labels'
    words.mkdir()
    labels.mkdir()
    save(words/'module.json',dict(name='words',kind='library',sources=['words.phs'],general_api=True))
    save(labels/'module.json',dict(name='labels',kind='library',sources=['label.phs'],
                                   dependencies=dict(words=dict(path='../words')),general_api=True))
    body=words/'words.phs'
    body.write_text('export function caption(const string &$s):string{return strtoupper(trim($s));}')
    (labels/'label.phs').write_text('export function label(const string &$s,int $n):string{return caption($s).(string)$n;}')
    client='echo consume("  title  ");'
    before=module.copy()
    module.update(entry='main.phs',sources=['main.phs','helper.phs'],dependencies=dict(labels=dict(path='../labels')))
    (app/'helper.phs').write_text('function consume(string $s):string{return label($s,42);}')
    try:
        initial=check(client,out='TITLE42',name='linked')
        warm=check(client,out='TITLE42',name='linked')
        assert not warm['linked'] and not warm['compiled'] and warm['reused']==len(initial['compiled'])
        stamp=body.stat()
        body.write_text(body.read_text().replace('strtoupper','strtolower'))
        os.utime(body, ns=(stamp.st_atime_ns,stamp.st_mtime_ns))
        assert body.stat().st_size==stamp.st_size
        edit=check(client,out='title42',name='linked')
        assert edit['linked'] and not edit['compiled'] and edit['reused']==warm['reused']
        clean=check(client,out='title42',name='from_clean')
        assert units(work,'linked')==units(work,'from_clean')
        assert Path(edit['executable']).read_bytes()==Path(clean['executable']).read_bytes()
        installed=build('', 'installed',labels)
        interface=Path(installed['interface'])
        package=json.loads(interface.read_text())
        assert 'canonical-string' in package['services'] and len(package['archives'])==2
        module['dependencies']['labels']['path']='../installed/bin'
        words.rename(work/'detached_words')
        labels.rename(work/'detached_labels')
        binary=Path(check(client,out='title42',name='binary_client')['executable'])
        old=binary.read_bytes()
        for digest in package['archives']:
            archive=interface.parent/(digest+'.a')
            saved=archive.read_bytes()
            try:
                archive.write_bytes(saved[:-1]+bytes([saved[-1]^1]))
                build(client,'binary_client',reject='Missing or stale archive for labels')
                assert binary.read_bytes()==old
            finally:
                archive.write_bytes(saved)
        restored=check(client,out='title42',name='binary_client')
        assert Path(restored['executable']).read_bytes()==old
    finally:
        module.clear()
        module.update(before)


def provider(work,root,check,build):
    source=root/'string/storage.phs'
    original=source.read_text()
    changed=original.replace('convert_case($out,$s,97,false);','convert_case($out,$s,65,false);')
    assert original!=changed and len(original)==len(changed)
    package=root/'compiler/generated/text.json'
    published=package.read_bytes()
    client='echo strtoupper("MiXeD");'
    binary=Path(check(client,out='MIXED',name='role_edit')['executable'])
    saved=binary.read_bytes()
    def publish(text):
        source.write_text(text)
        subprocess.run([os.getenv('PHP','php'),root/'publish_text.php'],check=True)
    try:
        publish(changed)
        assert package.read_bytes()!=published
        edit=check(client,out='mixed',name='role_edit')
        assert edit['linked'] and binary.read_bytes()!=saved
        clean=check(client,out='mixed',name='role_clean')
        assert units(work,'role_clean')==units(work,'role_edit')
        assert Path(clean['executable']).read_bytes()==binary.read_bytes()
        package.write_bytes(published)
        build(client,'role_edit',reject='damaged canonical-string')
        assert binary.read_bytes()==Path(clean['executable']).read_bytes()
    finally:
        publish(original)
    assert package.read_bytes()==published
    check(client,out='MIXED',name='role_edit')
    assert binary.read_bytes()==saved
    assert not check(client,out='MIXED',name='role_edit')['linked']


def file_invocations(case,verify_ir,work,module,check,build):
    app=work/'app'
    before=module.copy()
    module.update(entry='main.phs',sources=['main.phs','setup.phs','other.phs'])
    setup=app/'setup.phs'
    other=app/'other.phs'
    other.write_text('include as ():void;echo "T";')
    prefix='function mark(int $n):int {echo "A",$n;return 4/$n;} '
    start="require_once 'setup.phs',mark(1);"
    skip="require_once './setup.phs',mark(9);"
    second="require_once 'other.phs';"
    try:
        setup.write_text('include as (int $n): void;echo "S",$n;')
        case('file_claim',prefix+start+skip+second,out='A1S4T')
        def repeated(entry):
            return entry.replace('define i32 @main(', 'define i32 @subject(')+'''
define i32 @main(i32 %argc, ptr %argv) {
  %first = call i32 @subject(i32 %argc, ptr %argv)
  %second = call i32 @subject(i32 %argc, ptr %argv)
  %status = or i32 %first, %second
  ret i32 %status
}
'''
        verify_ir('file_claim',0,'A1S4TA1S4T','',repeated)
        reordered=prefix+second+start+skip
        current=check(reordered,out='TA1S4',name='file_claim')
        clean=check(reordered,out='TA1S4',name='file_clean')
        assert units(work,'file_claim')==units(work,'file_clean')
        assert Path(current['executable']).read_bytes()==Path(clean['executable']).read_bytes()
        assert not check(reordered,out='TA1S4',name='file_claim')['linked']
        case('file_arg_retry',prefix+"""
            try{require_once 'setup.phs',mark(0);}
            finally{require_once './setup.phs',mark(2);require_once 'setup.phs',mark(9);}
        """,1,'A0A2S2','division_by_zero\n')
        setup.write_text('include as (int $n): void;echo "S",$n;$m=4/$n;')
        case('file_body_retry',"""
            try{require_once 'setup.phs',0;}finally{require_once './setup.phs',2;}
        """,1,'S0S2','division_by_zero\n')
        setup.write_text("""include as (int $n):void;function nestedArg():int {echo "bad";return 2;}
                            echo "R";require_once 'setup.phs',nestedArg();""")
        case('file_recursive',"require_once 'setup.phs',1;",1,'R','Recursive require_once\n')
        setup.write_text('include as (int $a,int $b):int;return $a*10+$b;')
        case('file_require',prefix+"echo require __DIR__ . '/setup.phs',mark(2),mark(1);",out='A2A124')
    finally:
        module.clear()
        module.update(before)
        setup.unlink()
        other.unlink()

    library=work/'private_files'
    library.mkdir()
    (library/'module.json').write_text(json.dumps(dict(name='private_files',kind='library',sources=['src.phs','init.phs'],general_api=True)))
    (library/'src.phs').write_text("export function prepare():int {require_once 'init.phs';return 1;}")
    (library/'init.phs').write_text('include as ():void;echo "L";')
    build('', 'private_file_package',library,reject='Unsupported library initialization')


def tables(case,verify_ir,inject,work,module,check):
    before=module.copy()
    source=work/'app'/'catalog.phs'
    module.update(entry='main.phs',sources=['main.phs',source.name])
    catalog=r'''
        const string ENV="constant";
        enum Marker:int {case Open=1;case Close=69;}
        class Catalog {
            public const string Label="label";
            public const fixed_array<Marker,3> Picks=[Marker::Close,Marker::Open,Marker::Close];
            public const fixed_array<string,3> Names=["long text to retain after traversal","","a\0b"];
        }
    '''
    body='''
        $sum=0;foreach(Catalog::Picks as $i=>$entry){$sum+=$i+enum_value($entry);}
        $s="";foreach(Catalog::Names as $k=>$name){if($k===0){$s=$name;}}
        echo $sum,ENV,Catalog::Label,$s,strlen(Catalog::Names[1]),bin2hex(Catalog::Names[2]);
    '''
    expected='142constantlabellong text to retain after traversal0610062'
    try:
        source.write_text(catalog)
        case('constant_rows',body,out=expected)
        ir=b''.join(units(work,'constant_rows').values())
        assert sum(b'@scpp_table_' in s and b'private constant' in s for s in ir.splitlines())==2
        stamp=source.stat()
        source.write_text(catalog.replace('a\\0b','a\\0c'))
        os.utime(source,ns=(stamp.st_atime_ns,stamp.st_mtime_ns))
        for name in ('constant_rows','constant_clean'):
            check(body,out=expected[:-1]+'3',name=name)
        assert units(work,'constant_rows')==units(work,'constant_clean')
        case('constant_missing','echo Catalog::Names[cli_argc()-2];',1,'','sequence_index_out_of_range\n')
        case('constant_cancel','''$s="old";try{$s=Catalog::Names[0];}finally{echo $s;}''',
             out='long text to retain after traversal')
        verify_ir('constant_cancel',1,'old','allocation_failed\n',lambda text:inject(text,1),provider=True)
    finally:
        module.clear()
        module.update(before)
        source.unlink()


def ordinary_vector_result_archive(work, module, check, build, save):
    """Rebind checked results and false sentinels to the consuming collection generation."""
    import hashlib

    provider = work/'vector result provider'
    provider.mkdir()
    save(provider/'module.json', dict(name='vector_results', kind='library', sources=['vector.phs'], general_api=True))
    (provider/'vector.phs').write_text('''
export function checked_names(int $mode):result<vector<string>> {
    if ($mode === 0) {return new Exception("listing failure");}
    if ($mode === 3) {throw new Exception("propagated");}
    $list vector<string> = [];
    if ($mode === 2) {$list[] = "filename with more than twenty four bytes";}
    return move($list);
}
export function false_names(int $mode):result_or_false<vector<string>> {
    if ($mode === 0) {return false_sentinel;}
    $list vector<string> = [];
    if ($mode === 2) {$list[] = "other filename with more than twenty four bytes";}
    return move($list);
}
''')
    client = '''
$kept vector<string> = ["keep"];
$failure = checked_names(0);
take($kept,$err,$ok) = $failure;
if ($ok || $kept[0] !== "keep" || !$err || $err->get_message() !== "listing failure") {return 1;}
$no = false_names(0);
if ($no !== false || is_success($no)) {return 2;}
$empty = checked_names(1);
take($kept,$err,$ok) = $empty;
if (!$ok || count($kept) !== 0 || $err) {return 3;}
$alternate = false_names(1);
if (!(take($empty_vector)=$alternate)) {return 4;}
if (!empty($empty_vector)) {return 4;}
$payload = checked_names(2);
take($kept,$err,$ok) = $payload;
$other = false_names(2);
if (!$ok || $err) {return 5;}
if (!(take($other_names)=$other)) {return 5;}
$saved vector<string> = ["keep"];
try {$late = checked_names(3);take($saved,$err,$ok) = $late;}
catch (Exception $expected) {echo $expected->get_message(),"|",$saved[0],"|";}
echo $kept[0], "|", $other_names[0];
'''
    output = 'propagated|keep|filename with more than twenty four bytes|other filename with more than twenty four bytes'
    config = work/'config.json'
    original_config = config.read_bytes()
    options = json.loads(original_config)
    original_module = module.copy()
    try:
        options['runtime_sources'] = ['collections']
        save(config, options)
        report = build('', 'vector_result_package', provider)
        interface = Path(report['interface'])
        package = json.loads(interface.read_text())
        assert list(package['requires']) == ['collections'] and len(package['requires']['collections']) == 64
        rows = package['functions']
        assert rows['checked_names']['result'] == 'result<vector<string>>'
        assert rows['false_names']['result'] == 'result_or_false<vector<string>>'
        assert all(row['abi'] == 'ordinary-v2' for row in rows.values())
        relocated = work/'relocated vector result archive'
        interface.parent.parent.rename(relocated)
        provider.rename(work/'detached vector result sources')
        module['dependencies'] = {'vector_results': {'path': '../'+relocated.name}}
        cold = check(client, out=output, name='vector_result_consumer')
        warm = check(client, out=output, name='vector_result_consumer')
        assert not warm['linked'] and not warm['compiled'] and warm['reused'] == len(cold['compiled'])
        product = Path(warm['executable'])
        initial = product.read_bytes()
        [owned] = (relocated/interface.parent.name).glob('*.a')
        manifest = json.loads((work/'vector_result_consumer/gen/llvm-manifest.json').read_text())
        assert str(owned) in manifest['link_inputs']
        assert [line.split('[',1)[1].split(']')[0] for line in
                subprocess.check_output(['readelf','-d',product],text=True).splitlines() if '(NEEDED)' in line] == ['libc.so.6']
        for label, required, reason in (
            ('wrong', {'collections': '0'*64}, 'Incompatible Runtime 2 collections generation'),
            ('absent', {}, 'Missing standard collections provider'),
        ):
            stale = work/('vector result archive '+label)
            data = json.dumps(dict(package, requires=required)).encode()
            digest = hashlib.sha256(data).hexdigest()
            shutil.copytree(owned.parent, stale/digest)
            (stale/digest/'interface.json').write_bytes(data)
            save(stale/'module.json', dict(name='vector_results', kind='archive', publication=digest))
            module['dependencies']['vector_results']['path'] = '../'+stale.name
            build(client,'vector_result_consumer',reject=reason)
            assert product.read_bytes() == initial
        module['dependencies']['vector_results']['path'] = '../'+relocated.name
        archive_bytes = owned.read_bytes()
        try:
            owned.write_bytes(archive_bytes+b'damaged')
            build(client,'vector_result_consumer',reject='Missing or stale archive for vector_results')
        finally:
            owned.write_bytes(archive_bytes)
        check(client, out=output, name='vector_result_consumer')
        assert product.read_bytes() == initial
    finally:
        config.write_bytes(original_config)
        module.clear()
        module.update(original_module)


def ordinary_vector_archive(work, root, module, check, build, save):
    """Use the trusted canonical vector with source and relocated library archives."""
    import hashlib

    provider = work / 'vector archive provider'
    provider.mkdir()
    save(provider/'module.json', dict(name='vector_archive', kind='library', sources=['vector.phs'], general_api=True))
    source = provider/'vector.phs'
    source.write_text('''export function repeat_text(const string &$text):vector<string> {return [$text,$text];}
export function pick_text(const vector<string> &$values, int $index):string {
    if ($index >= count($values)) {throw new Exception("missing entry");}
    return $values[$index];
}
''')
    scalar = work / 'vector scalar control'
    scalar.mkdir()
    save(scalar/'module.json', dict(name='scalar_control', kind='library', sources=['word.phs']))
    (scalar/'word.phs').write_text('export function ordinary_word(int $x):int {return $x+1;}')
    client = '''$text="an exported string longer than inline storage";
$pair=repeat_text($text);
$selected=pick_text(index:1,values:$pair);
$pair[1]="changed";
$text="overwritten";
if ($selected!==$pair[0] || $selected!=="an exported string longer than inline storage") {return 11;}
echo ordinary_word(1),":",$selected;'''
    output = '2:an exported string longer than inline storage'
    config = work/'config.json'
    original = config.read_bytes()
    options = json.loads(original)
    saved = module.copy()
    try:
        # Publish the scalar archive first with the collection-free profile.
        scalar_package = build('', 'vector_scalar_package', scalar)
        scalar_interface = Path(scalar_package['interface'])
        assert not json.loads(scalar_interface.read_text())['requires']
        module['dependencies'] = {'scalar_control': {'path': '../vector_scalar_package/bin'}}
        check('echo ordinary_word(1);', out='2', name='vector_scalar_only')

        options['runtime_sources'] = ['collections']
        save(config, options)
        module['dependencies']['vector_archive'] = {'path': '../vector archive provider'}
        check(client, out=output, name='vector_source_archive')
        report = build('', 'vector_ordinary_package', provider)
        interface = Path(report['interface'])
        package = json.loads(interface.read_text())
        rows = package['functions']
        assert rows['repeat_text']['result'] == 'vector<string>'
        assert rows['repeat_text']['parameters'] == [dict(name='text', mode='readonly_reference', type='string')]
        assert rows['pick_text']['result'] == 'string'
        assert rows['pick_text']['parameters'] == [
            dict(name='values', mode='readonly_reference', type='vector<string>'),
            dict(name='index', mode='value', type='int64')]
        assert rows['repeat_text']['abi'] == rows['pick_text']['abi'] == 'managed-v1'
        assert list(package['requires']) == ['collections'] and len(package['requires']['collections']) == 64

        relocated = work / 'relocated vector archive'
        interface.parent.parent.rename(relocated)
        provider.rename(work / 'detached vector source')
        assert {file.suffix for file in relocated.rglob('*') if file.is_file()} == {'.a', '.json'}
        module['dependencies']['vector_archive']['path'] = '../relocated vector archive'
        cold = check(client, out=output, name='vector_installed_archive')
        warm = check(client, out=output, name='vector_installed_archive')
        assert not warm['linked'] and not warm['compiled'] and warm['reused'] == len(cold['compiled'])
        product = Path(warm['executable'])
        initial = product.read_bytes()
        manifest = json.loads((work/'vector_installed_archive/gen/llvm-manifest.json').read_text())
        [owned] = (relocated/interface.parent.name).glob('*.a')
        assert str(owned) in manifest['link_inputs'] and len(manifest['link_inputs']) == 2
        definitions = '\n'.join(path.read_text() for path in (work/'vector_ordinary_package/gen/library-llvm').glob('*.ll'))
        imports = '\n'.join(path.read_text() for path in (work/'vector_installed_archive/gen').glob('llvm-*.ll'))
        producer_shapes = {line for line in definitions.splitlines() if line.startswith('%r_') and line.endswith(' = type { [2 x i64] }')}
        consumer_shapes = {line for line in imports.splitlines() if line.startswith('%r_') and line.endswith(' = type { [2 x i64] }')}
        assert producer_shapes & consumer_shapes
        for export in ('repeat_text', 'pick_text'):
            symbol = rows[export]['symbol']
            assert 'define i64 @'+symbol+'(ptr %result, ptr %p0' in definitions or 'define i64 @'+symbol+'(ptr %out, ptr %p0' in definitions
            assert 'call i64 @'+symbol+'(ptr %' in imports

        check('''$text string = "source"; $pair=repeat_text($text); $kept string = "keep";
try {$kept=pick_text($pair,2);}
finally {echo $kept;}''', 1, 'keep', 'missing entry\n', name='vector_installed_rollback')
        for label, required, reason in (
            ('wrong', {'collections': '0'*64}, 'Incompatible Runtime 2 collections generation'),
            ('absent', {}, 'Missing standard collections provider'),
        ):
            stale = work/('vector archive '+label)
            data = json.dumps(dict(package, requires=required)).encode()
            digest = hashlib.sha256(data).hexdigest()
            shutil.copytree(owned.parent, stale/digest)
            (stale/digest/'interface.json').write_bytes(data)
            save(stale/'module.json', dict(name='vector_archive', kind='archive', publication=digest))
            module['dependencies']['vector_archive']['path'] = '../'+stale.name
            build(client, 'vector_installed_archive', reject=reason)
            assert product.read_bytes() == initial

        module['dependencies']['vector_archive']['path'] = '../relocated vector archive'
        config.write_bytes(original)
        build(client, 'vector_installed_archive', reject='Unavailable Runtime 2 collections provider for vector_archive')
        save(config, options)
        vector_source = root/'runtime_2/collections/vector.phs'
        contents = vector_source.read_bytes()
        try:
            vector_source.write_bytes(contents+b'\n')
            build(client, 'vector_installed_archive', reject='Incompatible Runtime 2 collections generation')
            vector_source.unlink()
            build(client, 'vector_installed_archive', reject='Missing Runtime 2 collections provider: vector')
        finally:
            vector_source.write_bytes(contents)
        assert product.read_bytes() == initial
        check(client, out=output, name='vector_installed_archive')
        assert product.read_bytes() == initial
    finally:
        config.write_bytes(original)
        module.clear()
        module.update(saved)


def readonly_collection_archive(work, root, module, check, build, save):
    """Import the exact standard readonly hash and vector from a detached ordinary archive."""
    import hashlib

    name = 'collection_reader'
    provider = work/'readonly collection source'
    provider.mkdir()
    save(provider/'module.json', dict(name=name, kind='library', sources=['read.phs'], general_api=True))
    (provider/'read.phs').write_text('''export function borrowed_total(const hash<string,int> &$labels, const vector<int> &$numbers):int {
    return strlen($labels[7]) + $numbers[1];
}
''')
    setup = '''$labels hash<string,int> = [7=>"an entry longer than inline storage"];
$numbers vector<int> = [2,3];
'''
    client = setup+'''$sum=borrowed_total(numbers:$numbers,labels:$labels);
if ($sum !== strlen($labels[7]) + 3) {return 51;}
echo $sum,"|",$numbers[1];'''
    config = work/'config.json'
    original = config.read_bytes()
    options = dict(json.loads(original), runtime_sources=['collections'])
    saved = module.copy()
    try:
        save(config, options)
        module['dependencies'] = {name: {'path': '../'+provider.name}}
        check(client, out='38|3', name='readonly_collection_source')
        report = build('', 'readonly_collection_package', provider)
        interface = Path(report['interface'])
        package = json.loads(interface.read_text())
        row = package['functions']['borrowed_total']
        assert row['result'] == 'int64' and row['abi'] == 'ordinary-v2'
        assert row['parameters'] == [
            dict(name='labels', mode='readonly_reference', type='hash<string,int64>'),
            dict(name='numbers', mode='readonly_reference', type='vector<int64>')]
        assert list(package['requires']) == ['collections'] and len(package['requires']['collections']) == 64

        relocated = work/'relocated readonly collections'
        interface.parent.parent.rename(relocated)
        provider.rename(work/'detached readonly collections')
        assert {file.suffix for file in relocated.rglob('*') if file.is_file()} == {'.a', '.json'}
        module['dependencies'][name]['path'] = '../'+relocated.name

        case = 'readonly_collection_installed'
        cold = check(client, out='38|3', name=case)
        warm = check(client, out='38|3', name=case)
        assert not warm['linked'] and not warm['compiled'] and warm['reused'] == len(cold['compiled'])
        product = Path(warm['executable'])
        initial = product.read_bytes()
        generation = relocated/interface.parent.name
        [owned] = generation.glob('*.a')
        manifest = json.loads((work/case/'gen/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(owned)]
        definitions = ''.join(path.read_text() for path in (work/'readonly_collection_package/gen/library-llvm').glob('*.ll'))
        imports = ''.join(path.read_text() for path in (work/case/'gen').glob('llvm-*.ll'))
        signature = '{ i64, i64 } @'+row['symbol']+'(ptr %p0, ptr %p1)'
        assert 'define '+signature in definitions and 'declare '+signature in imports
        assert 'call { i64, i64 } @'+row['symbol']+'(ptr ' in imports
        common = set(definitions.splitlines()) & set(imports.splitlines())
        assert any(line.startswith('%r_') and '_vector_' in line and line.endswith(' = type { [2 x i64] }') for line in common)
        assert any(line.startswith('%r_') and '_hash_' in line
                   and line.endswith(' = type { [2 x i64], [2 x i64], [2 x i64], [2 x i64] }') for line in common)

        bytes_ = owned.read_bytes()
        try:
            owned.write_bytes(bytes_[:-1]+bytes([bytes_[-1] ^ 1]))
            build(client, case, reject='Missing or stale archive for '+name)
            assert product.read_bytes() == initial
        finally:
            owned.write_bytes(bytes_)

        hash_source = root/'runtime_2/collections/hash.phs'
        contents = hash_source.read_bytes()
        try:
            hash_source.write_bytes(contents+b'\n')
            build(client, case, reject='Incompatible Runtime 2 collections generation for '+name)
            assert product.read_bytes() == initial
        finally:
            hash_source.write_bytes(contents)

        cases = [
            ('missing_pin', dict(package, requires={}), 'Missing standard collections provider'),
            ('writable_hash', dict(package, functions={'borrowed_total': dict(row, parameters=[
                dict(row['parameters'][0], mode='reference'), row['parameters'][1]])}), 'Invalid parameter in borrowed_total'),
            ('other_vector', dict(package, functions={'borrowed_total': dict(row, parameters=[
                row['parameters'][0], dict(row['parameters'][1], type='vector<bool_t>')])}),
             'Reference argument requires exact storage type vector<bool_t>, received vector<int64>'),
            ('unpublished_vector', dict(package, functions={'borrowed_total': dict(row, parameters=[
                row['parameters'][0], dict(row['parameters'][1], type='vector<unknown>')])}), 'Invalid parameter in borrowed_total'),
        ]
        for label, bad, reason in cases:
            stale = work/('readonly collection '+label)
            data = json.dumps(bad).encode()
            digest = hashlib.sha256(data).hexdigest()
            shutil.copytree(generation, stale/digest)
            (stale/digest/'interface.json').write_bytes(data)
            save(stale/'module.json', dict(name=name, kind='archive', publication=digest))
            module['dependencies'][name]['path'] = '../'+stale.name
            build(client, case, reject=reason)
            assert product.read_bytes() == initial

        module['dependencies'][name]['path'] = '../'+relocated.name
        config.write_bytes(original)
        build(client, case, reject='Unavailable Runtime 2 collections provider for '+name)
        save(config, options)
        wrong_input = client.replace('$numbers vector<int> = [2,3];', '$numbers vector<bool> = [true,false];')
        build(wrong_input, case, reject='Reference argument requires exact storage type vector<int64>')
        recovered = check(client, out='38|3', name=case)
        assert product.read_bytes() == initial and not recovered['linked']

        symbol = row['symbol'].encode()
        cached = next(path for path in (product.parent/'llvm-objects').glob('*.o') if symbol in path.read_bytes())
        cached.write_bytes(b'broken')
        assert check(client, out='38|3', name=case)['compiled']
        assert product.read_bytes() == initial
    finally:
        config.write_bytes(original)
        module.clear()
        module.update(saved)


def ordinary_record_archive(work, module, check, build, save):
    """Import a compact generic record with tagged methods from a source-detached archive."""
    import hashlib

    name = 'values_reader'
    provider = work/'generic record source'
    provider.mkdir()
    save(provider/'module.json', dict(name=name, kind='library', sources=['record.phs'], general_api=True))
    (provider/'record.phs').write_text('''export data struct Values<T> implements List<T>,Appendable<T> {
    private buffer<T> $items;
    public function append(T $v):void {
        $this->items->grow_to($this->size()+1);
        $this->items->construct_next($v);
    }
    public function size():int {return $this->items->initialized_count();}
    public function at(int $i):T {return $this->items->read_initialized($i);}
}
export function copy_one<T>(T $x):T {return $x;}
''')
    client = '''$numbers Values<int>; $numbers[]=7; $numbers[]=11;
$names vector<string>=["a name longer than the inline limit"];
$index hash<vector<string>,string>=["first"=>$names];
$copy=copy_one<hash<vector<string>,string>>($index);
$names[0]="changed";
$store Values<hash<vector<string>,string>>;
$store[]=$copy;
$store[]=$index;
$copy->clear();
$index["first"]=$names;
echo count($numbers),":",$numbers[0],":",$numbers[1],":";
echo $store[0]["first"][0],":",$store[1]["first"][0],":",$index["first"][0];
$values Values<string>;
$values[]="another heap allocated string";
$outer vector<Values<string>>=[$values];
$values[]="extra";
echo ":",count($outer[0]),":",$outer[0][0];'''
    output = '2:7:11:a name longer than the inline limit:a name longer than the inline limit:changed:1:another heap allocated string'
    config = work/'config.json'
    original = config.read_bytes()
    options = dict(json.loads(original), runtime_sources=['collections'])
    saved = module.copy()
    try:
        save(config, options)
        module['dependencies'] = {name: {'path': '../'+provider.name}}
        check(client, out=output, name='generic_record_source')
        package_case = 'generic_record_package'
        report = build('', package_case, provider)
        interface = Path(report['interface'])
        package = json.loads(interface.read_text())
        record = package['records']['Values']
        assert record['version'] == 4 and record['abi'] == 'tagged-i64' and record['storage'] == 'compact32'
        assert record['fields'] == {'items': 'T'} and record['binders'] == {'T': 'Element'}

        relocated = work/'relocated generic record'
        interface.parent.parent.rename(relocated)
        provider.rename(work/'detached generic record source')
        assert {file.suffix for file in relocated.rglob('*') if file.is_file()} == {'.a', '.json'}
        module['dependencies'][name]['path'] = '../'+relocated.name

        case = 'generic_record_installed'
        cold = check(client, out=output, name=case)
        warm = check(client, out=output, name=case)
        assert not warm['linked'] and not warm['compiled'] and warm['reused'] == len(cold['compiled'])
        product = Path(warm['executable'])
        initial = product.read_bytes()
        generation = relocated/interface.parent.name
        [owned] = generation.glob('*.a')
        manifest = json.loads((work/case/'gen/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(owned)]
        definitions = ''.join(path.read_text() for path in (work/package_case/'gen/library-llvm').glob('*.ll'))
        imports = ''.join(path.read_text() for path in (work/case/'gen').glob('llvm-*.ll'))
        for method, row in record['methods'].items():
            symbol = row['symbol']
            parameters = [*row['projection']['providers'],
                          *(f'p{i}' for i, _ in enumerate(row['projection']['places'])), 'out']
            signature = 'i64 @'+symbol+'('+', '.join('ptr %'+p for p in parameters)+')'
            assert 'define '+signature in definitions, method
            assert 'declare '+signature in imports and 'call i64 @'+symbol+'(ptr ' in imports, method
            assert 'define '+signature not in imports, method
        assert any(line.startswith('%r_') and '_Values_' in line and line.endswith(' = type { [2 x i64] }')
                   for line in imports.splitlines())

        methods = record['methods']
        wrong_symbol = dict(methods, append=dict(methods['append'], symbol=methods['at']['symbol']))
        projection = methods['at']['projection']
        reversed_providers = dict(reversed(list(projection['providers'].items())))
        wrong_order = dict(methods, at=dict(methods['at'], projection=dict(projection, providers=reversed_providers)))
        cases = [
            ('symbol', dict(record, methods=wrong_symbol), 'Invalid member identity: Values::append'),
            ('order', dict(record, methods=wrong_order), 'Unsupported Runtime 2 member projection: Values::at'),
            ('legacy', dict(record, version=2), 'Invalid Runtime 2 record interface: Values'),
        ]
        for label, bad, reason in cases:
            stale = work/('generic record '+label)
            data = json.dumps(dict(package, records={'Values': bad})).encode()
            digest = hashlib.sha256(data).hexdigest()
            shutil.copytree(generation, stale/digest)
            (stale/digest/'interface.json').write_bytes(data)
            save(stale/'module.json', dict(name=name, kind='archive', publication=digest))
            module['dependencies'][name]['path'] = '../'+stale.name
            build(client, case, reject=reason)
            assert product.read_bytes() == initial

        module['dependencies'][name]['path'] = '../'+relocated.name
        archive = owned.read_bytes()
        try:
            owned.write_bytes(archive[:-1]+bytes([archive[-1] ^ 1]))
            build(client, case, reject='Missing or stale archive for '+name)
            assert product.read_bytes() == initial
        finally:
            owned.write_bytes(archive)
        recovered = check(client, out=output, name=case)
        assert product.read_bytes() == initial and not recovered['linked']
    finally:
        config.write_bytes(original)
        module.clear()
        module.update(saved)

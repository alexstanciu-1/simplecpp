"""Qualify the optional Runtime 2 string fields archive in a fresh stage."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess

here = Path(__file__).resolve().parent
repo = here.parents[2]
stage = Path.cwd()
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('work', type=Path)
parser.add_argument('--preview', type=lambda path: Path(path).resolve(), help='matched installed preview scpp launcher')
options = parser.parse_args()
work = options.work.resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off')
catalog = stage/'runtime_2/module.json'
original_catalog = catalog.read_bytes()
package = stage/'runtime_2/fields'
assert not package.exists() and 'fields' not in json.loads(original_catalog).get('defaults', [])

def call(*args, expected=b'', code=0, diagnostic=None, stderr=b''):
    result = subprocess.run([php, *args], cwd=stage, env=env, capture_output=True, timeout=30)
    assert result.returncode == code and (expected is None or result.stdout == expected), result
    if diagnostic is None:
        assert result.stderr == stderr, result
    else:
        assert diagnostic.encode() in result.stderr and b'Fatal error' not in result.stderr, result
        print(result.stderr.decode().strip(), flush=True)
    return result.stdout

def create(name, program, dependencies=None, *, general_api=False, suffix='phs'):
    project = work/name
    project.mkdir()
    main = f'main.{suffix}'
    manifest = dict(name='app', sources=[main], dependencies=dependencies or {}, general_api=general_api)
    (project/'module.json').write_text(json.dumps(manifest))
    (project/main).write_text(program)
    return project

def launch(project, *args, **expected):
    return call(stage/'scpp', 'run', project, '--', *args, **expected)

def deny(name, program, diagnostic, dependencies=None):
    return launch(create(name, program, dependencies), code=1, diagnostic=diagnostic)

def inspect_archive():
    manifest = json.loads((package/'module.json').read_text())
    interface = package/manifest['publication']/'interface.json'
    body = interface.read_bytes()
    assert hashlib.sha256(body).hexdigest() == manifest['publication']
    metadata = json.loads(body)
    assert set(metadata['functions']) == {
        r'fields\split_php', r'fields\split_php_limit', r'fields\implode_strings',
        r'fields\csv', r'fields\csv_separator', r'fields\csv_enclosure', r'fields\csv_fields',
        r'fields\split', r'fields\split_limit', r'fields\split_js', r'fields\join_strings',
        r'fields\implode_integer_keys', r'fields\implode_string_keys',
        r'fields\byte_predicate_first', r'fields\byte_predicate_from', r'fields\byte_set_tail',
        r'fields\last_byte_part', r'fields\last_byte_tail', r'fields\decrement_ascii',
        r'fields\codepoint_at', r'fields\count_codepoints', r'fields\slice_codepoints', r'fields\validate_utf8',
        r'fields\substring_part', r'fields\substring_part_folded', r'fields\substring_tail',
        r'fields\substring_tail_folded', r'fields\replace_one_php',
        r'fields\decode_hex', r'fields\digest_hex', r'fields\fingerprint_hex',
        r'fields\html_default', r'fields\html_encoding', r'fields\html_escaped', r'fields\html_flags',
    }
    assert 'collections' in metadata['requires']
    for export, parameter in (('implode_integer_keys', 'hash<string,int64>'), ('implode_string_keys', 'hash<string,string>')):
        row = metadata['functions']['fields\\'+export]
        assert row['result'] == 'string' and row['abi'] == 'ordinary-v2'
        assert row['parameters'] == [dict(name='separator', mode='readonly_reference', type='string'),
                                     dict(name='array', mode='readonly_reference', type=parameter)]
    archive, = [interface.parent/(digest+'.a') for digest in metadata['archives']]
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    return metadata, archive

def verify_authored_export(frozen_split):
    source = stage/'fields/roles.phs'
    original_source = source.read_bytes()
    manifest = package/'module.json'
    original_manifest = manifest.read_bytes()
    configured_catalog = catalog.read_bytes()
    try:
        source.write_bytes(original_source + br'''
export function label_at(const vector<string> &$values, int $index):string {
    return $values[$index];
}
''')
        generation = call(stage/'publish_fields.php', expected=None).decode().strip()
        published = json.loads((package/generation/'interface.json').read_text())
        row = published['functions'][r'fields\label_at']
        assert row['result'] == 'string' and row['abi'] == 'managed-v1'
        assert row['parameters'] == [dict(name='values', mode='readonly_reference', type='vector<string>'),
                                     dict(name='index', mode='value', type='int64')]
        detached = work/'detached-authored-fields'
        shutil.copytree(package/generation, detached/generation)
        shutil.copyfile(manifest, detached/'module.json')
        launch(frozen_split, expected=b'4b')
        deny('unbound-authored-fields-export', r'fields\label_at(["label"],0);', r'Unknown function: fields\label_at')
        catalog.write_bytes(original_catalog)
        client = create('installed-authored-fields-export', r'''
            $labels vector<string> = ["first", "a managed label from the installed fields archive"];
            $label = \fields\label_at(index:1,values:$labels);
            $labels->clear();
            echo $label;
        ''', {'runtime-fields': {'path': str(detached)}})
        for _ in range(2):
            launch(client, expected=b'a managed label from the installed fields archive')
        generated = client/'.scpp/debug/compiler/generated'
        link = json.loads((generated/'llvm-manifest.json').read_text())
        assert len(link['link_inputs']) == 1 and Path(link['link_inputs'][0]).parent == detached/generation
        assert not any(link[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    finally:
        source.write_bytes(original_source)
        manifest.write_bytes(original_manifest)
        catalog.write_bytes(configured_catalog)

def verify_csv():
    program = (here/'csv.phs').read_text()
    expected = (
        b'1:0:\n'
        b'1:0:\n'
        b'5:0:0:1:a0:0:\n'
        b'3:3:a"b4:x\r\ny1:z\n'
        b'2:7:a,btail3:  c\n'
        b'3:3:a\x00b1:\xff3:c\x00d\n'
        b'3:1:a0:1:b\n'
        b'2:1:a1:b\n'
        b'3:3:a;b0:1:c\n'
        b'2:3:x;y1:z\n'
        b'2:4:a\\"b1:c\n'
        b'2:4:a\\b"1:c\n'
        b'2:5:a~~"b1:c\n'
        b'1:14:unterminated\r\n\n'
        b'3:1:a1:b1:c\n'
    )
    launch(create('csv-bytes', program), expected=expected)

    invalid = (here/'csv_error.phs').read_text()
    error = create('csv-control-error', invalid, general_api=True)
    records = [
        (('', '', 'xx'), 'CSV separator must be one byte'),
        (('é', '"', '\\'), 'CSV separator must be one byte'),
        ((',', '', 'xx'), 'CSV enclosure must be one byte'),
        ((',', 'qq', 'xx'), 'CSV enclosure must be one byte'),
        ((',', '"', 'xx'), 'CSV escape must be empty or one byte'),
        ((',', '"', 'é'), 'CSV escape must be empty or one byte'),
    ]
    for args, message in records:
        launch(error, *args, code=1, expected=b'finally:1234:old\n', stderr=message.encode()+b'\n')

    named = 'str_getcsv(input: "a,b");'
    named_error = 'Named arguments require a direct source function'
    deny('csv-named', named, named_error)
    deny('csv-zero-arity', 'str_getcsv();', 'Argument count mismatch for function: str_getcsv')
    deny('csv-extra-arity', 'str_getcsv("a", ",", "x", "", "y");', 'Argument count mismatch for function: str_getcsv')
    deny('csv-private-export', r'fields\csv("a,b");', r'Unknown function: fields\csv')

    if options.preview is not None:
        oracle = create('preview-csv-bytes', program)
        call(options.preview, 'run', oracle, expected=expected)
        oracle_error = create('preview-csv-control-error', invalid, general_api=True)
        for args, message in records:
            call(options.preview, 'run', oracle_error, '--', *args,
                 code=1, expected=b'finally:1234:old\n', stderr=message.encode()+b'\n')
        call(options.preview, 'run', create('preview-csv-named', named), code=1, diagnostic=named_error)
        print('Matched preview CSV byte, control failure and named-argument oracle passed', flush=True)
    print('All four installed CSV arities, exact byte cases and ordered control failures passed', flush=True)


def verify_members(archive):
    expected = b'a|b||c|;a|b:0;4:a\x00\x00b\x00;1:;a|b:123;old|rest:new;one|two:changed'
    cases = [
        ('cpp-fields', 'cpp', (here/'members.cpp').read_text(), 0, expected, b''),
        ('js-fields', 'js', (here/'members.js').read_text(), 0, expected+b';a|b:0:a|b|c:0', b''),
        ('cpp-empty-separator', 'cpp', (here/'member_error.cpp').read_text(),
         1, b'123:old\n', b'Split requires a nonempty separator\n'),
        ('js-empty-separator', 'js', (here/'member_error.js').read_text(),
         1, b'123:old\n', b'Split requires a nonempty separator\n'),
        ('cpp-negative-cap', 'cpp', (here/'member_error.cpp').read_text().replace('return "";', 'return ",";'),
         1, b'123:old\n', b'Split limit must be nonnegative\n'),
    ]
    for name, suffix, program, status, out, err in cases:
        project = create(name, program, suffix=suffix)
        launch(project, code=status, expected=out, stderr=err)
        if status == 0:
            manifest = project/'.scpp/debug/compiler/generated/llvm-manifest.json'
            links = json.loads(manifest.read_text())
            assert links['link_inputs'] == [str(archive)]
            assert not any(links[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        if options.preview is not None:
            oracle = create('preview-'+name, program, suffix=suffix)
            call(options.preview, 'run', oracle, code=status, expected=out, stderr=err)

    denials = [
        ('cpp-vector-member-join', 'cpp', 'echo "a,b".split(",").join("|"); return 0;', 'Struct methods use -> in the C++ flavor'),
        ('js-free-join', 'js', 'echo join("a,b".split(","), "|"); return 0;', 'Unknown function: join'),
        ('js-join-word-vector', 'js', 'let xs: vector<int> = [1,2]; echo xs.join("|"); return 0;', 'Unknown method'),
        ('js-no-join-separator', 'js', 'echo "a,b".split(",").join(); return 0;', 'Argument count mismatch for function: join'),
        ('cpp-no-split-separator', 'cpp', 'echo count("a,b".split()); return 0;', 'Argument count mismatch for function: split'),
    ]
    for name, suffix, program, diagnostic in denials:
        launch(create(name, program, suffix=suffix), code=1, diagnostic=diagnostic)
        if options.preview is not None:
            oracle = create('preview-'+name, program, suffix=suffix)
            call(options.preview, 'run', oracle, code=1, diagnostic=diagnostic.partition(' for function:')[0])
    print('C++ and JS fields passed bytes, cap policies, ordered effects and source-form denials', flush=True)


def verify_hash_join(archive):
    program = (here/'hash_join.phs').read_text()
    expected = (b'a\x00||b:x\xff\x00\x00y\x00z\nupdated/b/last:updated/y\x00z/last\n[]:[]\n'
                b'changed|b|last:12\nchangedblast:updatedy\x00zlast\n')
    project = create('php-hash-join', program)
    launch(project, expected=expected)
    compiled = project/'.scpp/debug/compiler'
    manifest = json.loads((compiled/'generated/llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)]
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    if options.preview is not None:
        oracle = create('preview-php-hash-join', program)
        call(options.preview, 'run', oracle, expected=expected)

    invalid = 'Unsupported argument type for implode'
    denials = [
        ('join-integer-nontext-values', '$h hash<int,int>=[1=>2]; echo implode("|",$h);', invalid),
        ('join-string-nontext-values', '$h hash<int,string>=["key"=>2]; echo implode("|",$h);', invalid),
        ('join-untyped-integer-keyed', 'echo implode("|",[9=>"a",2=>"b"]);', invalid),
        ('join-untyped-string-keyed', 'echo implode("|",["a"=>"b"]);', invalid),
        ('join-hash-named', '$h hash<string,int>=[8=>"a"]; echo implode(array:$h,separator:"|");',
         'Named arguments require a direct source function'),
    ]
    for name, program, diagnostic in denials:
        deny(name, program, diagnostic)
        if options.preview is not None:
            oracle = create('preview-'+name, program)
            call(options.preview, 'run', oracle, code=1, diagnostic=diagnostic)
    print('Both readonly PHP hash joins passed byte order, argument effects and source-form denials', flush=True)
    return project, expected

def reject_interface(metadata, archive, project, reason):
    body = json.dumps(metadata).encode()
    digest = hashlib.sha256(body).hexdigest()
    generation = package/digest
    shutil.copytree(archive.parent, generation)
    (generation/'interface.json').write_bytes(body)
    package_manifest = package/'module.json'
    pin = package_manifest.read_bytes()
    package_manifest.write_text(json.dumps(dict(json.loads(pin), publication=digest)))
    try:
        launch(project, code=1, diagnostic=reason)
    finally:
        package_manifest.write_bytes(pin)


def verify_queue(archive):
    queue = work/'queue'
    shutil.copytree(repo/'examples/queue-report', queue)
    empty = work/'empty-snapshot'
    empty.touch()
    for args, code, output in (
        ([queue/'snapshot.txt'], 0, (queue/'expected.txt').read_bytes()),
        ([], 2, b'usage: queue-report SNAPSHOT\n'),
        ([work/'absent-snapshot'], 1, b'unable to read snapshot\n'),
        ([empty], 0, b'waiting 0 running 0 failed 0 invalid 0\n'),
    ):
        launch(queue, *args, code=code, expected=output)
    links = json.loads((queue/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())['link_inputs']
    assert len(links) == 2 and str(archive) in links and any('runtime_2/filesystem/' in link for link in links), links
    print('Unchanged installed queue-report passed all 4 CLI cases with both archives', flush=True)

frozen_split = create('frozen-split', '$v=explode(",","a,,b,");echo count($v),$v[2];')
frozen_join = create('frozen-join', '$v vector<string> = ["a","","b"];echo implode(",",$v);')
launch(frozen_split, code=1, diagnostic='Unknown function: explode')
deny('csv-unselected', 'str_getcsv("a,b");', 'Unknown function: str_getcsv')
for suffix in ('cpp', 'js'):
    project = create('unselected-split-'+suffix, 'echo count("a,b".split(",")); return 0;', suffix=suffix)
    launch(project, code=1, diagnostic='Member calls: unknown method split')
error = create('value-error', (here/'value_error.phs').read_text())

try:
    call(stage/'publish_fields.php', expected=None)
    metadata, archive = inspect_archive()
    occupied = work/'detached-source'
    (stage/'fields-build/source').rename(occupied)
    try:
        # Run the two frozen preview rows with the source detached.
        launch(frozen_split, expected=b'4b')
        launch(frozen_join, expected=b'a,,b')
        compiled = frozen_split/'.scpp/debug/compiler'
        link = json.loads((compiled/'generated/llvm-manifest.json').read_text())
        assert link['link_inputs'] == [str(archive)]
        assert not any(link[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        dependencies = subprocess.check_output(['readelf', '-d', compiled/'native/program'], text=True)
        assert [line.split('[')[-1].split(']')[0] for line in dependencies.splitlines() if 'NEEDED' in line] == ['libc.so.6']
        cases = create('split-and-join', r'''
            $a=explode("::","a::::b::c",-1);echo count($a),":",implode("|",$a),";";
            $b=explode(":","a:b:c",0);echo count($b),":",$b[0],";";
            $c=explode(":","a:b:c",2);echo count($c),":",implode("|",$c),";";
            $d=explode(":","a:b:c",-9223372036854775807-1);echo count($d),";";
            $e=explode("\0","a\0b\0");echo count($e),":",implode("\0",$e),";";
            echo implode("-", ["a","b"]), ":", implode("|", explode(",", "")), ":";
            $trace int = 0;
            function separator(int &$trace):string { $trace=1;return "|"; }
            function fields(int &$trace):vector<string> { $trace=$trace*10+2;return ["a","b"]; }
            echo implode(separator($trace),fields($trace)),":",$trace;
        ''')
        launch(cases, expected=b'3:a||b;1:a:b:c;2:a|b:c;0;3:a\0b\0;a-b::a|b:12')
        launch(error, code=1, expected=b'finally:123:old\n', stderr=b'Split requires a nonempty separator\n')
        denied_named = 'Named arguments require a direct source function'
        deny('split-named', 'explode(string: "a,b", separator: ",");', denied_named)
        deny('join-named', 'implode(separator: ",", array: ["a","b"]);', denied_named)
        deny('join-arity', 'implode(["a","b"]);', 'Argument count mismatch for function: implode')
        deny('split-arity', 'explode(",");', 'Argument count mismatch for function: explode')
        deny('private-export', r'fields\split_php(",", "a,b");', r'Unknown function: fields\split_php')
        verify_csv()
        verify_members(archive)
        hash_join, hash_output = verify_hash_join(archive)

        archive_bytes = archive.read_bytes()
        try:
            archive.unlink()
            launch(hash_join, code=1, diagnostic='Missing or stale archive for runtime-fields')
            archive.write_bytes(archive_bytes[:-1]+bytes([archive_bytes[-1]^1]))
            launch(hash_join, code=1, diagnostic='Missing or stale archive for runtime-fields')
        finally:
            archive.write_bytes(archive_bytes)
        launch(frozen_split, expected=b'4b')

        wrong = json.loads(json.dumps(metadata))
        wrong['functions'][r'fields\csv_fields']['result'] = 'string'
        reject_interface(wrong, archive, frozen_split, 'Incompatible Runtime 2 fields exports')
        wrong = json.loads(json.dumps(metadata))
        wrong['functions'][r'fields\implode_string_keys']['parameters'][1]['type'] = 'hash<string,int64>'
        reject_interface(wrong, archive, hash_join, 'Incompatible Runtime 2 fields exports')
        wrong = dict(metadata, requires={'collections': '0'*64})
        reject_interface(wrong, archive, hash_join, 'Incompatible Runtime 2 collections generation for runtime-fields')
        launch(frozen_split, expected=b'4b')
        launch(hash_join, expected=hash_output)

        configured = catalog.read_bytes()
        try:
            catalog.write_bytes(original_catalog)
            launch(frozen_split, code=1, diagnostic='Unknown function: explode')
            deny('ordinary-package', 'explode(",", "a,b");', 'Unknown function: explode',
                 {'runtime-fields': {'path': str(package)}})
        finally:
            catalog.write_bytes(configured)
        launch(frozen_split, expected=b'4b')
        call(stage/'publish_filesystem.php', expected=None)
        verified = json.loads(catalog.read_text())
        assert 'fields' in verified['defaults'] and verified['modules']['filesystem'] == 'filesystem'
        verify_queue(archive)
    finally:
        occupied.rename(stage/'fields-build/source')
    verify_authored_export(frozen_split)
finally:
    catalog.write_bytes(original_catalog)

print('Runtime 2 installed string fields slice passed', flush=True)

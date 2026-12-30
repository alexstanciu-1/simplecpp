"""Exercise the installed public I/O module using a fresh Runtime 2 SDK."""

import hashlib
import json
import os
import shutil
from pathlib import Path
import subprocess
import sys

here = Path(__file__).resolve().parent
stage, work = (Path(arg).resolve() for arg in sys.argv[1:])
work.mkdir()
launcher = stage/'scpp'
catalog = stage/'runtime_2/module.json'
base_catalog = json.loads(catalog.read_bytes())
facts = stage/'compiler/metadata/linux-x86_64.json'
base_facts = facts.read_bytes()
output = stage/'runtime_2/io'
assert 'io' not in base_catalog['modules'] and not output.exists()
original, missing, created = (work/name for name in ('original', 'missing', 'created'))
original.write_bytes(b'unchanged')


def run(*command, code=0, stdout=None, error=b'', extra_env=None, input_bytes=None):
    seen = subprocess.run(command, cwd=work, capture_output=True, timeout=30, input=input_bytes,
                          env=os.environ | (extra_env or {}))
    assert (seen.returncode == code and (stdout is None or seen.stdout == stdout)
            and error in seen.stderr and (error or not seen.stderr)), (command, seen)
    return seen.stdout


def project(name, program, *, general=False, enabled=True, relay=None):
    app = work/name
    app.mkdir()
    sources = ['main.phs']
    if relay is not None:
        sources.append('relay.phs')
        (app/'relay.phs').write_text(relay)
    (app/'module.json').write_text(json.dumps({
        'name':name, 'sources':sources, 'general_api':general,
        'dependencies': {'runtime': {'modules': ['io']}} if enabled else {},
    }))
    (app/'main.phs').write_text(program)
    return app


prestage = project('not-yet-installed', 'fopen("missing", "rb");')
run(launcher, 'build', prestage, code=1, error=b'Unknown submodule: runtime::io')
php = os.getenv('PHP', 'php8.5')
pin = run(php, stage/'publish_io.php').decode().strip()
interface = output/pin/'interface.json'
metadata = json.loads(interface.read_bytes())
[digest] = metadata['archives']
archive = output/pin/(digest + '.a')
assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
assert set(metadata['functions']) == {
    'stream_open', 'stream_close', 'stream_write', 'stream_tell', 'stream_flush', 'stream_eof', 'stream_error',
    'stream_seek_at', 'stream_seek_default', 'stream_rewind',
    'stream_read', 'stream_read_line_default', 'stream_read_line_width',
    'stream_csv', 'stream_csv_separator', 'stream_csv_enclosure', 'stream_csv_escape', 'stream_csv_full',
    'stream_standard_input', 'stream_standard_output', 'stream_standard_error',
    'endpoint_listen', 'endpoint_listening', 'endpoint_close_listener', 'endpoint_connect', 'endpoint_accept',
    'endpoint_connected', 'endpoint_close_connection', 'endpoint_read_line', 'endpoint_set_timeout', 'endpoint_write_all',
}
for role in ('stream_seek_at', 'stream_seek_default'):
    assert metadata['functions'][role]['result'] == 'nullable<int64>'
assert metadata['records'] == {name: {'storage': 'nullable-shared-owner-v3'}
                               for name in ('file_stream', 'unix_listener', 'unix_connection')}
assert len(metadata['requires']['collections']) == 64
assert 'io-stream-owner-v1' in metadata['services']
assert 'io-standard-streams-v1' in metadata['services']
assert 'io-unix-endpoints-v1' in metadata['services']
assert facts.read_bytes() == base_facts
assert json.loads(catalog.read_text())['modules'] == base_catalog['modules'] | {'io': 'io'}

hook = work/'trace.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
source = stage/'io'
source.rename(work/'detached-io')
(stage/'fields'/'csv_format.phs').rename(work/'detached-csv-format.phs')
checks = []
for general, open_name, close_name in ((False, 'fopen', 'fclose'), (True, 'io_open', 'io_close')):
    suffix = 'general' if general else 'php'
    relay = f'''function relay(const string &$path, const string &$mode): result_or_false<file_stream> {{
        return {open_name}($path, $mode);
    }}'''
    lifecycle = project(f'lifecycle-{suffix}', f'''
$path string={json.dumps(str(original))};
$missing string={json.dumps(str(missing))};
$created string={json.dumps(str(created))};
$rb string="rb";
$wb string="w+b";
$stream file_stream=relay($path,$rb);
$alias=$stream;
take($stream,$ok)=relay($missing,$rb);
if ($ok) {{ return 1; }}
$nul string=$path . "\\0ignored";
take($stream,$ok)=relay($nul,$rb);
if ($ok || !{close_name}($alias)) {{ return 2; }}
$last file_stream=relay($created,$wb);
echo "verified";
''', general=general, relay=relay)
    closed = project(f'closed-{suffix}', f'''
$path string={json.dumps(str(original))};
$rb string="rb";
$stream file_stream=relay($path,$rb);
$alias=$stream;
if (!{close_name}($alias)) {{ return 1; }}
try {{ {close_name}($stream); }}
catch (Exception $error) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''', general=general, relay=relay)
    invalid_mode = project(f'invalid-mode-{suffix}', f'''
try {{ {open_name}({json.dumps(str(original))}, "x"); }}
catch (Exception $error) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''', general=general)
    checks.extend([(lifecycle, 0, b'verified', b'', 'lifecycle'),
                   (closed, 1, b'finally', b'stream is closed\n', 'closed'),
                   (invalid_mode, 1, b'finally', b'unsupported stream mode\n', 'empty')])

for app, status, expected, error, observer in checks:
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        executable = Path(os.fsdecode(run(launcher, 'build', *flags, app).strip()))
        emitted = app/'.scpp'/mode/'compiler'/'generated'
        manifest = json.loads((emitted/'llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)], manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        dynamic = run('readelf', '-d', executable).splitlines()
        assert [line.split(b'[')[-1].split(b']')[0] for line in dynamic if b'NEEDED' in line] == [b'libc.so.6']
        run(executable, code=status, stdout=expected, error=error,
            extra_env={'LD_PRELOAD':str(hook), 'SCPP_STREAM_TRACE':observer})

assert original.read_bytes() == b'unchanged' and not missing.exists() and created.read_bytes() == b''
for name, text, diagnostic, options in (
        ('no-grant', 'fopen("missing", "rb");', b'Unknown function: fopen', {'enabled':False}),
        ('no-general', 'io_open("missing", "rb");', b'Unknown function: io_open', {}),
        ('private-host', 'io_host_stream_open("missing", "rb");', b'Unknown function: io_host_stream_open', {}),
        ('private-provider', 'stream_open("missing", "rb");', b'Unknown function: stream_open', {}),
):
    run(launcher, 'build', project(name, text, **options), code=1, error=diagnostic)

core = project('unrelated-core', 'echo "core";', enabled=False)
run(launcher, 'run', core, stdout=b'core')
core_ir = '\n'.join(path.read_text() for path in (core/'.scpp'/'debug'/'compiler'/'generated').glob('*.ll'))
assert 'unsupported stream mode' not in core_ir and 'stream is closed' not in core_ir

write_hook = work/'write-probe.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'write_probe.c', '-o', write_hook)
written = work/'write-observed'
writer = project('file-byte-writes', f'''
$args=cli_arguments();
$path string={json.dumps(str(written))};
$stream file_stream=fopen($path,"wb");
$alias=$stream;
$text string=$args[1] === "empty" ? "" : "A\\0B";
$count int=193;
take($count,$ok)=fwrite($stream,$text);
$position int=194;
take($position,$at)=ftell($alias);
if (!$at) {{ return 3; }}
echo $ok,":",$count,"|",$position,"|",fflush($alias),"|",feof($stream),"|",io_error($alias);
if (!fclose($stream)) {{ return 4; }}
''', general=True)
for mode, flags in [('debug', ()), ('release', ('--release',))]:
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, writer).strip()))
    for probe, expected, bytes_on_disk in (
        ('normal', b'true:3|3|true|false|false', b'A\0B'),
        ('short', b'true:2|2|true|false|false', b'A\0'),
        ('zero', b'true:0|0|true|false|false', b''),
        ('error', b'false:193|0|true|false|true', b''),
        ('empty', b'true:0|0|true|false|false', b''),
        ('flush-error', b'true:3|3|false|false|false', b'A\0B'),
    ):
        run(executable, probe, stdout=expected, extra_env={'LD_PRELOAD':str(write_hook), 'SCPP_STREAM_WRITE_PROBE':probe})
        assert written.read_bytes() == bytes_on_disk, (mode, probe)

csv_output = work/'csv-output'
csv = project('file-csv', f'''
function mutate(vector<string> &$row): string {{
    $row = ["changed"];
    return ",";
}}
$path string={json.dumps(str(csv_output))};
$stream file_stream=fopen($path,"wb");
$empty vector<string> = [];
$comma vector<string> = ["a,b","c\\0"];
$semicolon vector<string> = ["x;y","z"];
$quotes vector<string> = ["a'b"];
$duo vector<string> = ["left","right"];
if (fputcsv($stream,$empty) !== 1 || fputcsv($stream,$comma) !== 9
    || fputcsv($stream,$semicolon,";") !== 8 || fputcsv($stream,$quotes,";","'") !== 7
    || fputcsv($stream,$quotes,";","'","") !== 7
    || fputcsv($stream,$duo,":","'","","") !== 10) {{ return 1; }}
$row vector<string> = ["snapshot"];
if (fputcsv(fields: $row, stream: $stream, separator: mutate($row)) !== 9
    || $row[0] !== "changed" || !fclose($stream)) {{ return 2; }}
echo "verified";
''')
csv_counts = project('csv-write-counts', f'''
$args=cli_arguments();
$path string={json.dumps(str(written))};
$stream file_stream=fopen($path,"wb");
$row vector<string> = [];
if ($args[1] !== "empty") {{ $row[] = "A\\0B"; }}
$count int=193;
take($count,$ok)=fputcsv($stream,$row,",","\\\"","\\\\","");
$position int=194;
take($position,$at)=ftell($stream);
if (!$at) {{ return 3; }}
echo $ok,":",$count,"|",$position,"|",fflush($stream),"|",feof($stream),"|",io_error($stream);
if (!fclose($stream)) {{ return 4; }}
''', general=True)
guards = project('csv-guards-before-write', f'''
function mark(string &$trace, string $next, string $value): string {{
    $trace .= $next;
    return $value;
}}
$args=cli_arguments();
$path string={json.dumps(str(written))};
$stream file_stream=fopen($path,"wb");
$row vector<string> = ["a,b"];
$count int=193;
$trace string="";
try {{
    take($count,$ok)=fputcsv($stream,$row,mark($trace,"1",$args[1]),mark($trace,"2",$args[2]),
        mark($trace,"3",$args[3]),mark($trace,"4","\\r\\n"));
}} finally {{
    echo $trace,"|",$count;
    fclose($stream);
}}
''', general=True)
for profile, flags in [('debug', ()), ('release', ('--release',))]:
    run(launcher, 'run', *flags, csv, stdout=b'verified')
    manifest = json.loads((csv/'.scpp'/profile/'compiler/generated/llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    assert csv_output.read_bytes() == b"\n\"a,b\",c\0\n\"x;y\";z\n'a''b'\n'a''b'\nleft:rightsnapshot\n"
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, csv_counts).strip()))
    for probe, expected, bytes_on_disk in (
        ('normal', b'true:3|3|true|false|false', b'A\0B'),
        ('short', b'true:2|2|true|false|false', b'A\0'),
        ('zero', b'true:0|0|true|false|false', b''),
        ('error', b'false:193|0|true|false|true', b''),
        ('empty', b'true:0|0|true|false|false', b''),
    ):
        run(executable, probe, stdout=expected, extra_env={'LD_PRELOAD':str(write_hook), 'SCPP_STREAM_WRITE_PROBE':probe})
        assert written.read_bytes() == bytes_on_disk
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, guards).strip()))
    for values, expected in (
        (('', '', 'xx'), b'CSV separator must be one byte\n'),
        ((',', '', 'xx'), b'CSV enclosure must be one byte\n'),
        ((',', 'Q', 'xx'), b'CSV escape must be empty or one byte\n'),
    ):
        run(executable, *values, code=1, stdout=b'1234|193', error=expected,
            extra_env={'LD_PRELOAD':str(write_hook), 'SCPP_STREAM_WRITE_PROBE':'guard'})
        assert written.read_bytes() == b''

alias_program = project('byte-aliases', f'''
$path string={json.dumps(str(work/'alias-output'))};
$stream file_stream=fopen($path,"w+b");
$alias=$stream;
$a int=fputs($alias,"left");
$b int=io_write($stream,"right");
if (!io_flush($alias) || io_eof($stream) || io_error($alias)) {{ return 5; }}
$position int=io_tell($stream);
if (!io_close($alias)) {{ return 6; }}
echo $a,"|",$b,"|",$position;
''', general=True)
run(launcher, 'run', alias_program, stdout=b'4|5|9')
assert (work/'alias-output').read_bytes() == b'leftright'
for closed, diagnostic in [(False, b'stream is not writable\n'), (True, b'stream is closed\n')]:
    close = 'fclose($stream);' if closed else ''
    app = project(f'write-read-only-{closed}', f'''
$path string={json.dumps(str(original))};
$stream file_stream=fopen($path,"rb");
{close}
try {{ fwrite($stream,"x"); }}
catch (Exception $error) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''')
    run(launcher, 'run', app, code=1, stdout=b'finally', error=diagnostic)
assert original.read_bytes() == b'unchanged'

seek_hook = work/'seek-probe.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'seek_probe.c', '-o', seek_hook)
seek_path = work/'seek-observed'
seek_path.write_bytes(b'0123456789')
observed = project('file-seek-state', f'''
$path string={json.dumps(str(seek_path))};
$stream file_stream=fopen($path,"rb");
$alias=$stream;
if (!feof($alias) || fseek($stream, 0, 3) !== null || !feof($alias)) {{ return 1; }}
if (fseek($stream, -1) !== null || !feof($alias)) {{ return 2; }}
if (!rewind($alias) || feof($stream) || ftell($stream) !== 0) {{ return 3; }}
if (!fclose($alias)) {{ return 4; }}
echo "verified";
''')
seek_cases = project('file-seek-origins', f'''
$path string={json.dumps(str(seek_path))};
$stream file_stream=io_open($path,"rb");
$alias=$stream;
if (fseek($stream, 2) !== 0 || ftell($alias) !== 2) {{ return 1; }}
if (io_seek($alias, 2, SEEK_CUR) !== 0 || ftell($stream) !== 4) {{ return 2; }}
if (io_seek($alias, -1, SEEK_END) !== 0 || ftell($stream) !== 9) {{ return 3; }}
if (fseek($alias, 0, 3) !== null || ftell($alias) !== 9) {{ return 4; }}
if (!io_rewind($alias) || ftell($stream) !== 0) {{ return 5; }}
if (fseek($stream, -1, SEEK_SET) !== null || ftell($stream) !== 0) {{ return 6; }}
if (!fclose($stream)) {{ return 7; }}
echo "verified";
''', general=True)
pipe = project('pipe-seek', '''
$stream file_stream=fopen("/dev/stdin","rb");
if (fseek($stream, 0) !== null || rewind($stream) || !fclose($stream)) { return 1; }
echo "verified";
''')
for mode, flags in [('debug', ()), ('release', ('--release',))]:
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, observed).strip()))
    run(executable, stdout=b'verified', extra_env={'LD_PRELOAD':str(seek_hook)})
    run(launcher, 'run', *flags, seek_cases, stdout=b'verified')
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, pipe).strip()))
    seen = subprocess.run([executable], input=b'x', capture_output=True, timeout=30)
    assert (seen.returncode, seen.stdout, seen.stderr) == (0, b'verified', b''), seen

read_hook = work/'read-probe.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'read_probe.c', '-o', read_hook)
read_path = work/'read-observed'
read_path.write_bytes(b'A\0B')
observed_reader = project('file-read-failures', f'''
$args=cli_arguments();
$path string={json.dumps(str(read_path))};
$stream file_stream=fopen($path,"rb");
$text string="prior";
$length int=$args[1] === "empty" ? 0 : 127;
try {{
    take($text,$ok)=fread($stream,$length);
    echo $ok,"|",io_error($stream),"|";
}} finally {{
    echo $text;
    fclose($stream);
}}
''', general=True)
read_cases = work/'read-cases'
read_cases.write_bytes(b'A\0B\nnext')
reader = project('file-read-lines', f'''
$path string={json.dumps(str(read_cases))};
$stream file_stream=fopen($path,"rb");
$alias=$stream;
$a string=fread($stream,0);
$b string=fread($alias,2);
$c string=fgets($stream);
$d string=fgets($alias,1);
if ($a !== "" || $b !== "A\\0" || $c !== "B\\n" || $d !== "" || ftell($stream) !== 4) {{ return 1; }}
$e string=io_read_line($stream,3);
$f string=io_read($alias,10);
$empty string=fread($alias,3);
if ($e !== "ne" || $f !== "xt" || $empty !== "" || is_success(fgets($stream)) || !feof($alias)) {{ return 2; }}
$one string=fgets($stream,1);
if ($one !== "" || !fclose($stream)) {{ return 3; }}
echo "verified";
''', general=True)
for mode, flags in [('debug', ()), ('release', ('--release',))]:
    run(launcher, 'run', *flags, reader, stdout=b'verified')
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, observed_reader).strip()))
    for probe, status, expected, message in (
        ('normal', 0, b'true|false|A\0B', b''),
        ('short', 0, b'true|true|A\0', b''),
        ('zero', 0, b'true|false|', b''),
        ('empty', 0, b'true|false|', b''),
        ('error', 0, b'false|true|prior', b''),
        ('allocation', 1, b'prior', b'allocation_failed\n'),
    ):
        run(executable, probe, code=status, stdout=expected, error=message,
            extra_env={'LD_PRELOAD':str(read_hook), 'SCPP_STREAM_READ_PROBE':probe})

for name, mode, operation, message in (
    ('negative-count', 'rb', 'fread($stream,-1);', b'invalid byte count\n'),
    ('read-only-precedence', 'wb', 'fread($stream,-1);', b'stream is not readable\n'),
    ('invalid-line-width', 'wb', 'fgets($stream,0);', b'line width must be positive\n'),
):
    app = project(name, f'''
$path string={json.dumps(str(work/'read-guard'))};
$stream file_stream=fopen($path,{json.dumps(mode)});
try {{ {operation} }}
catch (Exception $error) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''')
    (work/'read-guard').touch()
    run(launcher, 'run', app, code=1, stdout=b'finally', error=message)

standard_hook = work/'standard-probe.so'
ordering_hook = work/'ordering-probe.so'
for probe_source, probe_output in ((here/'standard_probe.c', standard_hook),
                                   (here.parent/'io_stdout'/'ordering_interpose.c', ordering_hook)):
    run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', probe_source, '-o', probe_output)
standard = project('file-standard-streams', r'''
$first = io_stdin();
$alias = $first;
$second = io_stdin();
$bytes string = io_read($first,2);
if ($bytes !== "A\0" || !io_close($alias)) { return 1; }
$line string = io_read_line($second);
if ($line !== "B\n" || !io_close($second)) { return 2; }
$last = io_stdin();
$tail string = fread($last,2);
if ($tail !== "OK") { return 3; }
$out = open_stdout();
$alias_out = $out;
$next = io_stdout();
if (io_write($out, "A") !== 1) { return 4; }
ordered_echo();
if (!io_close($alias_out) || io_write($next,"B") !== 1) { return 5; }
echo "C";
$err = io_stderr();
if (io_write($err,"D\0") !== 2 || !io_close($err)) { return 6; }
''', general=True, relay='''
function open_stdout(): file_stream { return io_stdout(); }
function ordered_echo(): void { echo ":", 42, true, ":"; }
''')
closed_standard = project('file-standard-closed-alias', '''
$out = io_stdout();
$alias = $out;
io_close($out);
try { io_write($alias,"unexpected"); }
finally { echo "finally"; }
''', general=True)
bad_echo = project('file-standard-short-echo', '''
echo "before:";
try { echo "broken"; }
catch (Exception $error) { return 18; }
finally { echo ":finally"; }
''')
bad_flush = project('file-standard-flush-error', '''
$out = io_stdout();
$other = io_stdout();
if (io_write($out,"buffered") !== 8 || io_error($other)) { return 3; }
if (io_close($out) || !io_error($other) || !io_error($other)) { return 4; }
return 19;
''', general=True)
for profile, flags in [('debug', ()), ('release', ('--release',))]:
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, standard).strip()))
    run(executable, stdout=b'A:42true:BC', error=b'D\0', input_bytes=b'A\0B\nOK',
        extra_env={'LD_PRELOAD':str(standard_hook)})
    manifest = json.loads((standard/'.scpp'/profile/'compiler/generated/llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    run(launcher, 'run', *flags, closed_standard, code=1, stdout=b'finally', error=b'stream is closed\n')
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, bad_echo).strip()))
    run(executable, code=1, stdout=b'before:br:finally', error=b'echo: stdout write failed\n',
        extra_env={'LD_PRELOAD':str(ordering_hook), 'SCPP_FORCE_SHORT_ECHO':'1'})
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, bad_flush).strip()))
    with Path('/dev/full').open('wb') as stdout:
        seen = subprocess.run([executable], stdout=stdout, stderr=subprocess.PIPE, timeout=10)
        assert (seen.returncode, seen.stderr) == (19, b''), seen

provider = project('archived-echo-provider', '''
export function archived_echo(int $word, bool $truth): int {
    echo "archive:", $word, $truth, ":";
    return 0;
}
export function archived_short(): int {
    try { echo "broken"; }
    finally { echo ":archive-finally"; }
    return 0;
}
''', enabled=False)
provider_config = json.loads((provider/'module.json').read_text())
(provider/'module.json').write_text(json.dumps(provider_config | {'kind':'library'}))
published = Path(os.fsdecode(run(launcher, 'build', provider).strip()))
detached = work/'archived-echo'
shutil.copytree(published, detached)
shutil.rmtree(provider)
published_pin = json.loads((detached/'module.json').read_text())['publication']
info = json.loads((detached/published_pin/'interface.json').read_text())
assert 'archive-stdout-v1' in info['services'], info
[echo_digest] = info['archives']
echo_archive = detached/published_pin/(echo_digest + '.a')

archived_output = project('archived-output-client', '', general=True)
manifest_path = archived_output/'module.json'
config = json.loads(manifest_path.read_text())
for with_io in (False, True):
    deps = {'archived-echo-provider': {'path':str(detached)}}
    if with_io:
        deps |= config['dependencies']
    manifest_path.write_text(json.dumps(config | {'dependencies':deps}))
    main = archived_output/'main.phs'
    first_output = '$stream = io_stdout(); if (io_write($stream,"first:") !== 6) { return 1; }' if with_io else 'echo "first:";'
    main.write_text(first_output + '\narchived_echo(-42,true);\necho "last";\n')
    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        run(launcher, 'run', *flags, archived_output, stdout=b'first:archive:-42true:last')
        generated = archived_output/'.scpp'/profile/'compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        expected = {str(echo_archive), str(archive)} if with_io else {str(echo_archive)}
        assert set(manifest['link_inputs']) == expected, manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        ir = ''.join(path.read_text() for path in generated.glob('*.ll'))
        assert 'define hidden i64 @r2.stdout.bytes' in ir and 'define hidden i64 @r2.stdout.word' in ir
        assert ('@fwrite' in ir) == with_io

main.write_text('''
echo "before:";
try { archived_short(); }
catch (Exception $error) { return 18; }
finally { echo ":application-finally"; }
''')
for flags in [(), ('--release',)]:
    executable = Path(os.fsdecode(run(launcher, 'build', *flags, archived_output).strip()))
    run(executable, code=1, stdout=b'before:br:archive-finally:application-finally', error=b'echo: stdout write failed\n',
        extra_env={'LD_PRELOAD':str(ordering_hook), 'SCPP_FORCE_SHORT_ECHO':'1'})

first = checks[0][0]
contents = archive.read_bytes()
try:
    archive.unlink()
    run(launcher, 'build', first, code=1, error=b'Missing or stale archive for runtime-io')
    archive.write_bytes(contents + b' ')
    run(launcher, 'build', '--release', first, code=1, error=b'Missing or stale archive for runtime-io')
finally:
    archive.write_bytes(contents)
run(launcher, 'run', first, stdout=b'verified')
print(f'Installed I/O lifecycle, byte, line, position, CSV, standard stream and detached stdout operations passed in debug and release, generation {pin}, archive {digest}.')

"""On-demand stream gate using fields.py's SDK layout built with SCPP_ENABLE_IO.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/streams.py WORK --sanitize
"""
from hashlib import sha256
import json
from pathlib import Path
import selectors
import shutil
import subprocess
import sys
import tempfile

from fields import clients
from run import Client, ENV, ROOT, execute

IO = ('io',)
EXCHANGE = (ROOT / 'compiler/tests/fixtures/resource_modules/standard_streams.phs').read_text()
FILE = r'''
function file_result(string $path): result_or_false<file_stream> {
    if ($path === "") { return false_sentinel; }
    return fopen($path, "w+b");
}
function forward_stream(string $path): result_or_false<file_stream> {
    $saved = file_result($path);
    return $saved;
}
interface Output { public function get(): result_or_false<file_stream>; }
class Sink implements Output {
    public override function get(): result_or_false<file_stream> { return io_stdout(); }
}
if (is_success(forward_stream(""))) { return 10; }
$live = forward_stream("stream.dat");
$h file_stream = $live;
$alias file_stream = $live;
take($alias, $found) = forward_stream("");
if ($found) { return 11; }
$items vector<file_stream> = [$h];
$streams hash<file_stream,string> = ["file" => $alias];
$n int = fputs($items[0],"a\0b\nx");
if ($n !== 5 || !fflush($streams["file"]) || !rewind($n === 5 ? $h : $alias)) { return 1; }
$zero int = ftell($alias);
$empty string = io_read_line($alias, 1);
$first string = fgets($h);
$last string = fgets($alias);
if ($zero !== 0 || $empty !== "" || $first !== "a\0b\n" || $last !== "x") { return 2; }
if (is_success(fgets($h)) || !io_eof($alias) || io_error($h)) { return 3; }
$bytes string = io_read($alias,4);
if ($bytes !== "" || isset(fseek($h,-1,SEEK_SET))) { return 4; }
$ok int = io_seek($h,-3,SEEK_END);
$pos int = io_tell($alias);
if ($ok !== 0 || feof($alias) || $pos !== 2) { return 5; }
$m int = fseek($alias, 1, SEEK_CUR);
$tail string = fread($h,2);
if ($m !== 0 || $tail !== "\nx" || !fclose($alias)) { return 6; }
if (is_success(io_open("missing","rb")) || is_success(fopen("stream.dat\0suffix","rb"))) { return 7; }
$in file_stream = io_open("stream.dat","rb");
$rewound int = io_seek($in,0);
if ($rewound !== 0 || !io_rewind($in) || !io_close($in)) { return 8; }
$sink Output = new Sink();
$out file_stream = $sink->get();
$count int = io_write($out, "ok");
if ($count !== 2 || !io_flush($out)) { return 9; }
return 0;
'''


CSV = Path(__file__).with_name('write_csv.phs').read_text()
CSV_BYTES = b"\"left;right\";a\0b\n\"a,b\",c\n'a;b';'it''s'\n'a''b';c\nq:r\r\ns:t\n"


CSV_BYTES += b',"a b","a\tb","a\rb","a\nb",\v,\f\nqaqqbq,qqqq\0q!!qq,q!qq,qqqq,q!!q\nqaqqqqbq,qqqqqq\n'


def check_csv(program):
    result = subprocess.run([program], cwd=program.parent, env=ENV, capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == (0, CSV_BYTES, b''), result


def exchange(program):
    # The first response must be flushed while the input pipe is still open.
    with subprocess.Popen([program], cwd=program.parent, env=ENV, stdin=subprocess.PIPE,
                          stdout=subprocess.PIPE, stderr=subprocess.PIPE) as proc:
        try:
            with selectors.DefaultSelector() as ready:
                ready.register(proc.stdout, selectors.EVENT_READ)
                for data in (b'first\n', b'second\0line\n'):
                    proc.stdin.write(data)
                    proc.stdin.flush()
                    assert ready.select(5) and proc.stdout.readline() == data
            proc.stdin.close()
            assert proc.wait(timeout=5) == 0 and proc.stdout.read() == b'done\n'
            assert proc.stderr.read() == b'read complete\n'
        finally:
            if proc.poll() is None:
                proc.kill()


def check_constants(client):
    """Repin copied SDKs so validation and admission see the edited profiles."""
    for omit in (True, False):
        api = json.loads((client.pkg / 'interface.json').read_text())
        profile = api['modules']['io']
        if omit:
            del profile['constant:const:SEEK_END'], profile['constant:general:const:SEEK_END']
        else:
            profile['constant:const:SEEK_END']['value'] = 1
        data = json.dumps(api, separators=(',', ':')).encode()
        with tempfile.TemporaryDirectory(dir=client.base) as root:
            base = Path(root)
            pkg = base / sha256(data).hexdigest()
            shutil.copytree(client.pkg, pkg)
            (pkg / 'interface.json').write_bytes(data)
            probe = Client(base, client.consumer, pkg, client.target)
            probe.build('profile', 'echo SEEK_END;', modules=IO,
                        error='Unknown.*SEEK_END' if omit else 'Incompatible SDK module profile')


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='streams-', dir=work))
    print('Streams trial', trial, flush=True)
    for client, sanitized in clients(work, trial):
        for label, source, check in [('exchange', EXCHANGE, exchange), ('file', FILE, lambda path: execute(path, 'ok')),
                                     ('csv', CSV, check_csv)]:
            out, _, paths = client.build(label, source, modules=IO)
            assert client.pkg / 'modules/io/provider.a' in paths
            check(out/'bin/program')
            if sanitized:
                check(client.instrument(out, paths, sanitized))
            _, report, _ = client.build(label, source, modules=IO)
            assert not report['rebuilt'] and not report['native'].get('linked'), report
        for source, expected in [
            ('$in=io_stdin();$alias=$in;$ok=fclose($alias);$bad=fread($in,2);', 'stream is closed'),
            ('$bad=fopen("missing","x");', 'unsupported stream mode'),
            ('$out=io_stdout();fputcsv($out,["a"],"","","xx");', 'CSV separator must be one byte'),
            ('$out=io_stdout();fputcsv($out,["a"],",","","xx");', 'CSV enclosure must be one byte'),
            ('$in=io_stdin();fputcsv($in,["a"],"");', 'CSV separator must be one byte'),
            ('$in=io_stdin();fputcsv($in,["a"]);', 'stream is not writable'),
            ('$out=io_stdout();fputcsv($out,["a"],",","q","xx");', 'CSV escape must be empty or one byte'),
        ]:
            out, _, _ = client.build('errors', source, modules=IO)
            execute(out/'bin/program', expected, failure=True)
        client.build('no-io', 'echo SEEK_SET;', error='Unknown.*SEEK_SET')
        client.build('no-io', '$s=io_stdin();', error='runtime-io')
        client.build('no-io', '$s file_stream;', error='runtime-io')
        out, _, _ = client.build('constants', 'echo SEEK_SET,SEEK_CUR,SEEK_END;return 0;', suffix='cpp', modules=IO)
        execute(out/'bin/program', '012')
        check_constants(client)
        print(client.name, 'stream IO, aliases, constants and module gates passed', flush=True)


if __name__ == '__main__':
    main()

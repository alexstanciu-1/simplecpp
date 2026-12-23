"""Compile module callers, link exactly their published inputs and check resident recovery."""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from app_namespace_native import artifacts, invoke, service

root = Path(__file__).resolve().parents[2]
# specs/error_values_and_take.md#php-result-operations uses is_success for result protocols.
# fseek returns ?int, so its ordinary presence test remains isset.
io = r'''
$h file_stream=fopen("stream.dat","w+b"); $alias=$h;
$n int=fputs($h,"a\0b\nx"); if($n!==5 || !fflush($alias) || !rewind($h)){return 1;}
$zero int=ftell($alias); $empty string=fgets($alias,1); $first string=fgets($h);
$last string=fgets($alias); if($zero!==0 || $empty!=="" || $first!=="a\0b\n" || $last!=="x"){return 2;}
if(is_success(fgets($h)) || !feof($alias)){return 3;}
$bytes string=fread($alias,4); if($bytes!=="" || isset(fseek($h,-1,SEEK_SET))){return 4;}
$ok int=io_seek($h,0,origin()); if($ok!==0 || feof($alias)){return 5;}
if(!fclose($alias) || is_success(fopen("missing","rb"))){return 6;}
return 0;
'''
def prove(module, source, disabled_call, helper='', failures=(), runner=None):
    with tempfile.TemporaryDirectory(prefix=module+'-source-') as directory:
        work = Path(directory)
        app, out = work/'app', work/'out'
        app.mkdir()
        manifest = app/'module.json'
        deps = dict(general_api=True, dependencies={'runtime': {'modules': module.split('+')}})
        manifest.write_text(json.dumps(deps))
        main = app/'main.phs'
        main.write_text(source)
        if helper:
            (app/'helper.cpp').write_text(helper)
        proc = service(app, out)
        try:
            result = invoke(proc)
            assert 'error' not in result, result
            baseline = artifacts(out)
            bundle = json.loads((out/'manifest.json').read_text())
            selected = set(module.split('+'))
            inputs = {Path(arg).name for arg in bundle['link_inputs']}
            for name in ('io','process','curl'):
                assert ('libscpp_'+name+'.a' in inputs) == (name in selected), inputs
            assert ('libcurl.so' in inputs) == ('curl' in selected), inputs
            def link():
                current = json.loads((out/'manifest.json').read_text())
                subprocess.run([sys.argv[1], '-std=c++23', '-stdlib=libc++', '-I', root/'runtime/generated/public',
                                *(out/u for u in current['translation_units']), *current['link_inputs'], '-o', work/'run'], check=True)
            link()
            if runner: runner(work)
            else: subprocess.run([work/'run'], cwd=work, check=True, timeout=30)
            for invalid_source, diagnostic in failures:
                main.write_text(invalid_source)
                result = invoke(proc)
                assert 'error' not in result, result
                link()
                run = subprocess.run([work/'run'], cwd=work, capture_output=True, timeout=30)
                assert run.returncode and diagnostic.encode() in run.stderr, run
            manifest.write_text(json.dumps({'general_api': True}))
            main.write_text(disabled_call+'; return 0;')
            assert 'requires module runtime-'+module.split('+')[0] in invoke(proc).get('error','')
            manifest.write_text(json.dumps({'dependencies': deps['dependencies']}))
            if module in ('io', 'curl') or disabled_call.startswith('shell_exec('):
                assert 'error' not in invoke(proc)
            general_call = {'io': 'io_open("a","r")', 'process': 'process_start("/bin/true",[],"",0)',
                            'curl': 'curl_request_init()'}[module.split('+')[0]]
            main.write_text(general_call + '; return 0;')
            assert 'Unknown function: '+general_call.split('(')[0] in invoke(proc).get('error','')
            manifest.write_text(json.dumps(deps))
            main.write_text(source)
            assert 'error' not in invoke(proc) and artifacts(out) == baseline
            fresh = service(app, work/'fresh')
            try:
                assert 'error' not in invoke(fresh) and artifacts(work/'fresh') == baseline
            finally:
                fresh.stdin.close()
                fresh.wait()
        finally:
            proc.stdin.close()
            proc.wait()

if sys.argv[2] == 'streams':
    def exchange(work):
        import selectors
        with subprocess.Popen([work/'run'], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE) as p:
            try:
                with selectors.DefaultSelector() as ready:
                    ready.register(p.stdout, selectors.EVENT_READ)
                    for line in [b'first\n', b'second\x00line\n']:
                        p.stdin.write(line)
                        p.stdin.flush()
                        assert ready.select(3) and p.stdout.readline() == line
                p.stdin.close()
                assert p.wait(timeout=3) == 0 and p.stdout.read() == b'done\n' and p.stderr.read() == b'read complete\n'
            finally:
                if p.poll() is None: p.kill()
    prove('io',(root/'compiler/tests/fixtures/resource_modules/standard_streams.phs').read_text(),'fopen("a","r")',runner=exchange)

if sys.argv[2] == 'io':
    prove('io', io, 'fopen("a","r")', 'int origin(){return SEEK_SET;}', [
        ('$bad=str_getcsv("row", ""); return 0;', 'CSV separator must be one byte'),
        ('$bad=str_getcsv("row", ",", ""); return 0;', 'CSV enclosure must be one byte'),
        ('$h file_stream=fopen("csv","wb"); $bad=fputcsv($h,["a"],",","q","xx"); return 0;', 'CSV escape must be empty or one byte'),
        ('$bad=fopen("a","x"); return 0;', 'unsupported stream mode'),
        ('$h file_stream=fopen("stream.dat","rb"); $a=$h; $closed=fclose($h); $bad=fread($a,1); return 0;', 'stream is closed'),
    ])

if sys.argv[2] == 'process' and not sys.platform.startswith('linux'):
    prove('process', '$a vector<string> = []; if(is_success(process_start("/bin/true",$a,"",0))){return 1;} return 0;',
          'process_start("/bin/true",[],"",0)')

if sys.argv[2] == 'process' and sys.platform.startswith('linux'):
    # Fill both outputs before consuming stdin. Distinct binary patterns expose
    # truncation, interleaving and swapping the streams.
    child = """import sys
for stream, marker in [(sys.stdout.buffer, b'O'), (sys.stderr.buffer, b'E')]:
    stream.write((marker + bytes(1)) * 524288)
    stream.flush()
sys.stdout.buffer.write(sys.stdin.buffer.read())
"""
    prove('process', r'''
$rss=memory_get_usage(); $peak=memory_get_peak_usage();
if($rss<=0 || $peak<=0 || memory_get_usage(false)<=0 || memory_get_peak_usage(true)<=0){return 10;}
$memoryProbe=str_repeat("x",8388608);
if(strlen($memoryProbe)!==8388608 || memory_get_usage(true)-$rss<4194304 || memory_get_peak_usage(false)<4194304){return 13;}
$binary string=shell_exec("printf 'a\\000b'; exit 7");
$empty string=shell_exec("exit 3");
if($binary!=="a\0b" || $empty!==""){return 11;}
try {shell_exec("printf x\0ignored");return 12;} catch(Exception $error){}
$args vector<string> =[];
$h process_handle=process_start("/bin/cat",$args,"a\0b",0); $alias=$h;
$done bool=process_poll($h); while(!$done){$done=(bool)process_poll($alias);}
$o process_output=process_result($alias); $ok bool=process_close($h);
if(!$ok || is_success(process_poll($alias)) || $o->stdout_text!=="a\0b" || $o->exit_code!==0){return 1;}
$ok=(bool)process_close($alias); if(!$ok || is_success(process_start("/missing/scpp-program",$args,"",0))){return 2;}
$args=["-c","echo problem >&2; exit 127"];
$h=(process_handle)process_start("/bin/sh",$args,"",0,"/tmp");
$done=(bool)process_poll($h); while(!$done){$done=(bool)process_poll($h);}
$o=(process_output)process_result($h); if($o->exit_code!==127 || $o->stderr_text!=="problem\n"){return 3;}
$args=["10"]; $h=(process_handle)process_start("/bin/sleep",$args,"",1);
$done=(bool)process_poll($h); while(!$done){$done=(bool)process_poll($h);}
$o=(process_output)process_result($h); if(!$o->timed_out || $o->stopped){return 4;}
$h=(process_handle)process_start("/bin/sleep",$args,"",0); $done=(bool)process_poll($h);
if($done || is_success(process_result($h))){return 5;}
$ok=(bool)process_stop($h); $done=(bool)process_poll($h); while(!$done){$done=(bool)process_poll($h);}
$o=(process_output)process_result($h); if(!$ok || !$o->stopped || $o->timed_out || $o->signal===0){return 6;}
$input string=str_repeat("I\0",1048576);
$args=["-c",CHILD_SCRIPT];
$h=(process_handle)process_start(PYTHON_EXE,$args,$input,0);
$done=(bool)process_poll($h); while(!$done){$done=(bool)process_poll($h);}
$o=(process_output)process_result($h);
if($o->exit_code!==0 || $o->stdout_text!==(str_repeat("O\0",524288).$input)){return 7;}
if($o->stderr_text!==str_repeat("E\0",524288)){return 8;}
$args=["-c","import os, sys; print(os.getcwd(), *sys.argv[1:], sep=chr(10))","",'a b;$x'];
$h=(process_handle)process_start(PYTHON_EXE,$args,"",0,"/tmp");
$done=(bool)process_poll($h); while(!$done){$done=(bool)process_poll($h);}
$o=(process_output)process_result($h);
if($o->exit_code!==0 || $o->stdout_text!==("/tmp\n\n".'a b;$x'."\n")){return 9;}
return 0;
'''.replace('CHILD_SCRIPT', json.dumps(child)).replace('PYTHON_EXE', json.dumps(sys.executable)),
          'shell_exec("true")')

if sys.argv[2] == 'fragment':
    with tempfile.TemporaryDirectory(prefix='fragment-worker-') as tmp:
        pid_log = Path(tmp)/'workers'
        wrapper = Path(tmp)/'worker.php'
        wrapper.write_text('<?php file_put_contents(' + json.dumps(str(pid_log))
                           + ', getmypid()."\\n", FILE_APPEND); require '
                           + json.dumps(str(root/'compiler/host/fragment_worker.php')) + ';')
        broken = Path(tmp)/'broken.php'
        broken.write_text('<?php echo "SCPP-FN/1\\n"; fflush(STDOUT); fgets(STDIN); '
                          'fwrite(STDERR, str_repeat("x", 262144) . "fragment stderr marker"); exit(17);')
        source = (root/'compiler/tests/fixtures/resource_modules/function_fragment.phs').read_text()
        php = json.dumps(shutil.which('php'))
        worker = json.dumps(str(wrapper))
        prove('process', source.replace('PHP_BINARY_PATH', php).replace('WORKER_PATH', worker)
              .replace('FAILING_WORKER', json.dumps(str(broken))), 'fragment_open("/php","/worker")')

        pids = pid_log.read_text().splitlines()
        assert len(pids) == 2 and len(set(pids)) == 2, 'Expected one worker per session'
        assert all(not Path('/proc', pid).exists() for pid in pids), 'Worker survived session cleanup'

if sys.argv[2] == 'curl':
    with tempfile.TemporaryDirectory(prefix='curl-file-') as tmp:
        file = Path(tmp)/'bytes'
        file.write_bytes(b'a\0b')
        empty = Path(tmp)/'empty'
        empty.touch()
        prove('curl', r'''
$h curl_handle=curl_init("URL"); $alias=$h; $status=curl_getinfo($h);
$r curl_response=curl_request_exec($h); $bytes string=curl_exec($alias);
if($bytes!=="a\0b" || $r->body!==$bytes || $r->effective_url!=="URL"){return 1;}
$code mixed=curl_request_getinfo($h,CURLINFO_RESPONSE_CODE);
$info=curl_getinfo($h); $headers=$r->headers;
$url string=$info["effective_url"]; $zero int=$code;
if($url!=="URL" || $zero!==0 || curl_errno($h)!==0){return 2;}
if(!curl_setopt($h,option_id(),"EMPTY") || !curl_setopt($h,CURLOPT_RETURNTRANSFER,true)){return 3;}
$empty=curl_exec($h); if(!is_success($empty)){return 4;} $body string=$empty; if($body!==""){return 5;}
$v mixed="URL"; if(!curl_setopt($h,CURLOPT_URL,$v)){return 6;}
$ok bool=curl_request_setopt($h,CURLOPT_CONNECTTIMEOUT,1);
if(!$ok || curl_setopt($h,CURLOPT_SSL_VERIFYHOST,1) || curl_errno($h)===0){return 7;}
if(!curl_reset($alias) || is_success(curl_exec($h)) || curl_error($h)===""){return 8;}
if(!curl_close($alias) || is_success(curl_request_exec($h)) || $r->body!=="a\0b"){return 9;}
return 0;
'''.replace('URL"',file.as_uri()+'"').replace('EMPTY"',empty.as_uri()+'"'), 'curl_init()', 'int option_id(){return CURLOPT_URL;}')

if sys.argv[2] == 'http':
    from http.server import BaseHTTPRequestHandler, HTTPServer
    from threading import Thread

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def do_GET(self):
            if self.path == '/redirect':
                self.send_response(302)
                self.send_header('Location', '/done')
            else:
                self.send_response(404)
            self.end_headers()

        def do_POST(self):
            body = self.rfile.read(int(self.headers['Content-Length']))
            self.send_response(201 if self.headers.get('X-Test') == 'yes' else 400)
            self.send_header('Content-Type', 'application/octet-stream')
            self.end_headers()
            self.wfile.write(body)

    with HTTPServer(('127.0.0.1', 0), Handler) as server:
        worker = Thread(target=server.serve_forever)
        worker.start()
        try:
            prove('curl', r'''
$h curl_handle=curl_request_init("BASE/redirect");
$ok bool=curl_request_setopt($h,CURLOPT_FOLLOWLOCATION,true);
$r curl_response=curl_request_exec($h);
if(!$ok || $r->status_code!==404 || $r->redirect_count!==1 || $r->body!==""){return 1;}
if(!curl_setopt($h,CURLOPT_URL,"BASE/post") || !curl_setopt($h,CURLOPT_HTTPHEADER,["X-Test: yes"])){return 2;}
if(!curl_setopt($h,CURLOPT_POSTFIELDS,"a\0b")){return 3;}
$p curl_response=curl_request_exec($h); $lines=$p->headers;
if($p->status_code!==201 || $p->body!=="a\0b" || $p->content_type!=="application/octet-stream"){return 4;}
if($p->header_size<=0 || $p->request_size<=0 || $lines[0]==="" || $r->status_code!==404){return 5;}
$status int=curl_getinfo($h,CURLINFO_RESPONSE_CODE);
$http int=curl_getinfo($h,CURLINFO_HTTP_CODE);
if($http!==201 || $http!==$status){return 6;}
return 0;
'''.replace('BASE', 'http://127.0.0.1:'+str(server.server_port)), 'curl_init()')
        finally:
            server.shutdown()
            worker.join()

if sys.argv[2] == 'all':
    with tempfile.TemporaryDirectory(prefix='combined-modules-') as directory:
        path = Path(directory)/'input'
        prove('io+process+curl', r'''
$stream file_stream=fopen("FILE","wb"); $written int=fwrite($stream,"x\0y");
if(!fclose($stream) || $written!==3){return 1;}
$curl curl_handle=curl_init("URL"); $payload string=curl_exec($curl);
$args vector<string> = []; $child process_handle=process_start("/bin/cat",$args,$payload,0);
$done bool=process_poll($child); while(!$done){$done=(bool)process_poll($child);}
$capture process_output=process_result($child);
if(!matches($capture->stdout_text)){return 2;} return 0;
'''.replace('FILE', str(path)).replace('URL', path.as_uri()), 'fopen("a","r")',
              'bool matches(string bytes){return bytes=="x\\0y";}')

if sys.argv[2] == 'headers':
    public = root/'runtime/generated/public'
    for module in sys.argv[3:]:
        headers = sorted((public/'scpp'/module).glob('*.hpp'))
        assert headers, module
        for header in headers:
            command = [sys.argv[1], '-std=c++23', '-stdlib=libc++', '-x', 'c++', '-I', public]
            source = '#include "' + header.relative_to(public).as_posix() + '"\n'
            includes = subprocess.check_output([*command, '-fsyntax-only', '-MD', '-MF', '-', '-'], input=source, text=True)
            assert header.relative_to(public).as_posix() in includes
            for forbidden in ('/curl/curl.h','/sys/wait.h','/stdio.h','/private/', '/scpp/php/', '/scpp/js/', '/gtk/', '/webkit2/', '/webkit/', '/mysql.h'):
                assert forbidden not in includes, (header, forbidden)

if sys.argv[2] == 'channel':
    def check_channel(work):
        (work/'worker.php').write_text('<?php fwrite(STDERR,"channel stderr"); '
                                       'echo str_repeat("r", 1048576); '
                                       'if (stream_get_contents(STDIN,1048576) === str_repeat("q",1048576)) echo "!";')
        run = subprocess.run([work/'run'], cwd=work, capture_output=True, timeout=10)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'', b'channel stderr'), run

    prove('process', r'''
class Holder {
    public ?process_channel $channel = null;
    public ?vector<string> $arguments = null;
}
$holder = new Holder();
$args vector<string> = ["worker.php"];
if (isset($holder->channel) || isset($holder->arguments)) { return 3; }
$holder->arguments = $args;
$args[0] = "changed";
$saved vector<string> = $holder->arguments;
if ($saved[0] !== "worker.php") { return 4; }
$holder->arguments = null;
if (isset($holder->arguments)) { return 5; }
$c = new process_channel(PHP_BIN,$saved,"");
$holder->channel = $c;
$wire = str_repeat("q",1048576);
$pending = "";
$sent int = 0;
$c->renew(5000);
while (strlen($pending) < 1048577) {
    $pending .= $c->step($wire,$sent);
}
if ($sent !== 1048576 || $pending !== str_repeat("r",1048576)."!") { return 1; }
$retained process_channel = $holder->channel;
$holder->channel = null;
if (isset($holder->channel)) { return 6; }
$retained->close();
$c->close();
try { $c->renew(100); return 2; } catch (Exception $closed) {}
return 0;
'''.replace('PHP_BIN', json.dumps(shutil.which('php'))),
          'process_channel_open("/bin/true",[],"")', runner=check_channel)

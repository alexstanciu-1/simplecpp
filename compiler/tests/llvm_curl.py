"""Both curl surfaces against a local HTTP server; snapshots retain response bytes after reset and close."""
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
from threading import Thread

php, clang, facts, archive, curl, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]

class Handler(BaseHTTPRequestHandler):
    def do_POST(self):
        data = self.rfile.read(int(self.headers['Content-Length']))
        self.send_response(409)
        self.send_header('Content-Type', 'application/octet-stream')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, *args):
        pass

source = r'''
$url string=cli_argv()[1];$h curl_handle=curl_request_init($url);$alias curl_handle=$h;
$headers vector<string>=["X-Source: scpp"];
$ok bool=curl_request_setopt($alias,CURLOPT_HTTPHEADER,$headers);
$ok=curl_request_setopt($h,CURLOPT_POST,true);$ok=curl_request_setopt($h,CURLOPT_TIMEOUT,3);
$ok=curl_request_setopt($alias,CURLOPT_POSTFIELDS,"A\0B");
$r curl_response=curl_request_exec($h);echo $r->status_code,$r->body,$r->content_type;
echo $r->effective_url===$url && $r->header_size>0 && $r->request_size>0 && count($r->headers)>0 && $r->total_time_ms>=0?"Y":"?";
echo $r->redirect_count;
$info mixed=curl_request_getinfo($alias,CURLINFO_RESPONSE_CODE);echo (int)$info;
$ok=curl_request_reset($alias);$fail=curl_request_exec($h);echo isset($fail)?"?":"F";
$ok=curl_request_close($h);echo $r->body;
$other curl_handle=curl_init();$boxed mixed=$url;
curl_setopt($other,CURLOPT_URL,$boxed);curl_setopt($other,CURLOPT_POSTFIELDS,"C\0D");
$out string=curl_exec($other);$meta mixed=curl_getinfo($other);echo $out,(int)$meta["http_code"];
echo curl_errno($other);curl_close($other);return 0;
'''
with tempfile.TemporaryDirectory() as directory, HTTPServer(('127.0.0.1', 0), Handler) as server:
    work = Path(directory)
    (work/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["curl"]}}}')
    (work/'main.phs').write_text(source)
    result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', work, facts, work/'main.ll', work/'main.cpp'],
                            input='build\n', text=True, capture_output=True)
    assert result.returncode == 0 and json.loads(result.stdout).get('emitted') == 1, (result.stdout, result.stderr)
    thread = Thread(target=server.serve_forever)
    thread.start()
    try:
        for suffix in ['.cpp', '.ll']:
            exe = work/'program'
            subprocess.run([clang, '-w', '-stdlib=libc++', '-std=c++23', '-O2', '-I', repo/'runtime/generated/public',
                            work/('main'+suffix), archive, curl, runtime, '-o', exe], check=True)
            run = subprocess.run([exe, f'http://127.0.0.1:{server.server_port}/'], cwd=work, capture_output=True,
                                 timeout=10, env={**os.environ, 'no_proxy': '127.0.0.1'})
            expected = b'409A\x00Bapplication/octet-streamY0409FA\x00BC\x00D4090'
            assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), (suffix, run)
    finally:
        server.shutdown()
        thread.join()

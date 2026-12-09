"""Run typed frontend streams through the published io module and verify listener and connection ownership."""
import json
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory
repo = Path(__file__).resolve().parents[5]

service = (repo/'compiler-scpp/host/frontend_service.phs').read_text()
model = service[service.index('final class frontend_unix_listener'):service.index('/** App-local')]
main = '''
function open_pair(string $path):frontend_unix_stream {
    $listener=frontend_unix_listener::bind($path);
    if (frontend_unix_stream::accept($listener,0.01)!==null) {throw new Exception("Expected timeout");}
    $client=frontend_unix_stream::connect($path);
    if ($client===null) {throw new Exception("Connect failed");}
    $server=frontend_unix_stream::accept($listener,0.2);
    if ($server===null) {throw new Exception("Accept after timeout failed");}
    $server->set_timeout(1);
    $server->close(); $server->close(); $client->close();
    $second=frontend_unix_stream::connect($path);
    if ($second===null) {throw new Exception("Second connect failed");}
    $peer=frontend_unix_stream::accept($listener,0.2);
    if ($peer===null) {throw new Exception("Second accept failed");}
    $alias=$listener;
    $listener->close(); $alias->close();
    if (frontend_unix_stream::accept($alias,0.0)!==null) {throw new Exception("Closed listener accepted");}
    $second->write_all("abc\\ndef\\n");
    $second->close();
    return $peer;
}
$peer=open_pair(@path@);
if ($peer->read_line(10)!=="abc\\n" || $peer->read_line(3)!=="de" || $peer->read_line(10)!=="f\\n" ||
    $peer->read_line(10)!==null) {return 1;}
$peer->close();
$again=frontend_unix_listener::bind(@path@);
return 8;
'''
with TemporaryDirectory() as work:
    path = Path(work)/'frontend.sock'
    work = Path(work)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text(json.dumps({'entry':'main.phs','general_api':True,'dependencies':{'runtime':{'modules':['io']}}}))
    (app/'model.phs').write_text(model)
    (app/'main.phs').write_text(main.replace('@path@',json.dumps(str(path))))
    build = repo/'build/clang'
    out = work/'out'
    subprocess.run(['php',repo/'compiler/main.php','project',app,build/'native-layout/facts.json',out],check=True,stdout=subprocess.DEVNULL)
    units = [out/path for path in json.loads((out/'manifest.json').read_text())['translation_units']]
    subprocess.run(['clang++','-std=c++23','-stdlib=libc++','-I',repo/'runtime/generated/public',*units,
                    build/'libscpp_io.a',build/'libscpp_runtime.a','-o',work/'program'],check=True)
    tested = subprocess.run([work/'program'],timeout=5)
    assert tested.returncode == 8, tested
    assert not path.exists(), 'last listener release must remove its bound pathname'

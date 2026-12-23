"""Exercise the installed IR host against an explicit SDK toolchain without invoking the source compiler."""
import hashlib
import json
import os
from pathlib import Path
import shlex
import shutil
import subprocess
import sys
import tempfile

COMPILER = Path(__file__).resolve().parents[2]
HOST = r'''
namespace scpp\compiler;
require "$argv[1]/boot.php";
require "$argv[1]/host/llvm_build.php";
require "$argv[1]/host/library.php";
$config = Native_Build::configuration("toolchain.json");
$facts = "$config->sdk/native-layout/facts.json";
$config->bind_sdk($facts, "native");
if ($argv[2] === "archive") {
    $host = new Library_Build($config, $facts, "dependencies", true);
    $name = hash("sha256", "library");
    echo json_encode($host->archive("archive", ["$name.o"=>"$name.ll"]));
} else {
    $data = json_decode(file_get_contents("bundle/llvm-manifest.json"), true);
    $run = fn() => Llvm_Build::run("bundle", "native", $config, $facts, $data["inventory_digest"]);
    if ($argv[2] === "retained") {
        $first = $run();
        $warm = $run();
        $driver = $config->cxx;
        $stamp = filemtime($driver);
        file_put_contents($driver, str_replace("# A", "# B", file_get_contents($driver)));
        touch($driver, $stamp);
        echo json_encode([$first, $warm, $run()]);
    } else {
        echo json_encode($run());
    }
}
'''


def verify(work, config, executor=None):
    config.update(llvm_independent=True, cache=str(work / 'qualification'), jobs=1)
    toolchain = work / 'toolchain.json'
    toolchain.write_text(json.dumps(config))

    def host(action='build', error=None):
        p = subprocess.run(['php', '-r', HOST, COMPILER, action], cwd=work, text=True, capture_output=True,
                           env={**os.environ, 'XDEBUG_MODE': 'off'})
        if error:
            assert p.returncode and error in p.stderr, (p.stdout, p.stderr)
            return
        assert p.returncode == 0, (p.stdout, p.stderr)
        return json.loads(p.stdout)

    bundle = work / 'bundle'
    bundle.mkdir()
    unit = 'llvm-' + hashlib.sha256(b'main').hexdigest() + '.ll'
    ir = b'''@scpp_source_root = external constant [0 x i8]
define i32 @main() {
    %char = load i8, ptr @scpp_source_root
    %value = zext i8 %char to i32
    ret i32 %value
}
'''
    (bundle / unit).write_bytes(ir)

    def publish(**changes):
        data = dict(format='scpp-llvm-text-v1', entry='main', entry_digits=31, sources={'main': unit},
                    artifacts={unit: hashlib.sha256(ir).hexdigest()}, bindings=None, adapters={'main': []},
                    helper_calls=[], support_sources=[], native_sources=[], link_inputs=[], source_root=str(work))
        data.update(changes)
        encoded = json.dumps(data, separators=(',', ':')).replace('/', r'\/')
        data['inventory_digest'] = hashlib.sha256(encoded.encode()).hexdigest()
        (bundle / 'llvm-manifest.json').write_text(json.dumps(data))

    publish()
    cold = host()
    assert not cold['qualification_cached'] and cold['linked'] and len(cold['compiled']) == 2, cold
    assert subprocess.run([cold['executable']]).returncode == ord('.')
    warm = host()
    assert warm['qualification_cached'] and not warm['linked'] and not warm['compiled'], warm
    assert not list((work / 'native').rglob('*.hpp'))
    objects = list((work / 'native/llvm-objects').glob('*.o'))
    original = objects[0].read_bytes()
    objects[0].write_bytes(objects[1].read_bytes())
    objects[0].with_suffix('.o.sha256').write_bytes(objects[1].with_suffix('.o.sha256').read_bytes())
    assert len(host()['compiled']) == 1 and objects[0].read_bytes() == original
    # Concurrency changes neither qualification nor generated objects. Verify a replaced
    # wrapper with unchanged file size and timestamp in the same PHP process.
    toolchain.write_text(json.dumps({**config, 'jobs': 2}))
    parallel = host()
    assert parallel['qualification_cached'] and not parallel['compiled'] and not parallel['linked'], parallel
    wrapper = work / 'driver'
    wrapper.write_text(f'#!/bin/sh\n# A\nexec {shlex.quote(config["cxx"])} "$@"\n')
    wrapper.chmod(0o755)
    toolchain.write_text(json.dumps({**config, 'jobs': 2, 'cxx': str(wrapper)}))
    first, retained, changed = host('retained')
    assert first['linked'] and len(first['compiled']) == 2 and not first['qualification_cached']
    assert retained['qualification_cached'] and not retained['compiled'] and not retained['linked']
    assert changed['qualification_key'] != first['qualification_key'] and not changed['qualification_cached']
    assert len(changed['compiled']) == 2 and changed['linked']
    toolchain.write_text(json.dumps(config))
    assert host()['linked']
    for changes in (dict(native_sources=['injected.cpp']), dict(adapters={'main': ['x']})):
        publish(**changes)
        host(error='cannot use native sources or C++ adapters')
    publish(link_inputs=['/tmp/injected.cpp'])
    host(error='Expected prebuilt LLVM link input')
    publish()
    toolchain.write_text(json.dumps({**config, 'flags': [*config['flags'], '-x', 'c++']}))
    host(error='Unsupported LLVM compile option')
    toolchain.write_text(json.dumps(config))
    # A previous executable and clean receipt cannot excuse a missing or stale SDK.
    published = config['sdk']
    root = work / 'sdk'
    package = root / published['sha256']
    shutil.copytree(Path(published['root']) / package.name, package)
    selected = dict(root=str(root), sha256=package.name)
    toolchain.write_text(json.dumps({**config, 'sdk': selected}))
    archive_file = package / 'independent.a'
    archive_file.rename(package / 'missing')
    host(error='Incompatible string SDK artifact independent.a')
    (package / 'missing').rename(archive_file)
    api = json.loads((package / 'interface.json').read_text())
    def repin():
        nonlocal package
        stale = json.dumps(api).encode()
        digest = hashlib.sha256(stale).hexdigest()
        package = package.rename(root / digest)
        (package / 'interface.json').write_bytes(stale)
        toolchain.write_text(json.dumps({**config, 'sdk': dict(root=str(root), sha256=digest)}))

    # A legitimate manifest digest cannot make a mismatched physical signature valid.
    service = next(v for k, v in api['independent'].items() if k.startswith('scpp_runtime_'))
    signature = service[1][1]
    signature[-1] = not signature[-1]
    repin()
    host(error='Incompatible independent LLVM SDK service')
    signature[-1] = not signature[-1]
    del api['independent']['scpp_resolve_source_path']
    repin()
    host(error='Incomplete independent LLVM SDK profile')
    toolchain.write_text(json.dumps(config))
    archive = work / 'archive'
    archive.mkdir()
    name = hashlib.sha256(b'library').hexdigest()
    (archive / f'{name}.ll').write_text('define i32 @library() { ret i32 1 }\n')
    assert host('archive') and not host('archive')
    obj = archive / f'{name}.o'
    original = obj.read_bytes()
    obj.write_bytes(b'wrong object')
    assert host('archive') and obj.read_bytes() == original
    assert "'-x' 'ir'" in (archive / 'build.ninja').read_text()

    if executor is None:
        return
    worker = work / 'scpp_llvm_executor'
    companion = worker.with_suffix('.sdk')
    threaded = dict(config, llvm_executor='threaded', llvm_executor_path=str(worker))
    toolchain.write_text(json.dumps(threaded))
    host(error='Unavailable scpp_llvm_executor')
    shutil.copy(executor, worker)
    host(error='must share the same LLVM SDK')
    installation = Path(str(executor) + '.sdk').read_text()
    companion.write_text(installation)
    shutil.copy('/usr/bin/true', worker)
    host(error='must load the qualified Clang LLVM library')
    shutil.copy(executor, worker)
    switched = host()
    assert switched['executor'] == 'threaded' and switched['imported'] == switched['cpp_objects'] == 0
    assert switched['linked'] and len(switched['compiled']) == 2 and switched['worker_ms']['codegen'] > 0
    assert subprocess.run([switched['executable']]).returncode == ord('.')
    toolchain.write_text(json.dumps({**threaded, 'jobs': 2}))
    warm = host()
    assert not warm['linked'] and not warm['compiled'] and warm['qualification_cached']
    assert host('archive') and not host('archive')
    assert "'-x' 'ir'" not in (archive / 'build.ninja').read_text()
    obj.write_bytes(b'wrong object')
    assert host('archive') and not host('archive')
    for change, error in ((dict(llvm_imports='owners'), 'without imports'),
                          (dict(link_flags=['-pie']), 'isolated SDK link'),
                          (dict(flags=[*config['flags'], '-Os']), 'Unsupported threaded LLVM option')):
        toolchain.write_text(json.dumps({**threaded, **change}))
        host(error=error)
    toolchain.write_text(json.dumps(threaded))
    for bad in ('18.1\n' + installation.splitlines()[1], installation.splitlines()[0] + '\n/usr/bin/ld'):
        companion.write_text(bad)
        host(error='must share the same LLVM SDK')
    companion.write_text(installation)
    # A binary change creates fresh object identities even when the SDK and Clang are unchanged.
    with worker.open('ab') as stream:
        stream.write(b'new build')
    assert len(host()['compiled']) == 2
    assert host('archive')
    # One lane makes the valid sibling finish before the malformed second input.
    other = 'llvm-' + hashlib.sha256(b'other').hexdigest() + '.ll'
    ir = ir.replace(b'ret i32 %value', b'ret i32 42')
    (bundle / unit).write_bytes(ir)

    def sibling(text):
        (bundle / other).write_bytes(text)
        publish(sources={'main': unit, 'other': other}, adapters={'main': [], 'other': []},
                artifacts={unit: hashlib.sha256(ir).hexdigest(), other: hashlib.sha256(text).hexdigest()})

    sibling(b'bad input')
    host(error='LLVM compilation failed')
    assert subprocess.run([switched['executable']]).returncode == ord('.')
    sibling(b'define i32 @other() { ret i32 1 }\n')
    recovered = host()
    assert recovered['compiled'] == [str(bundle / other)] and recovered['reused'] == 2, recovered
    assert subprocess.run([recovered['executable']]).returncode == 42
    assert not host()['linked']
    toolchain.write_text(json.dumps(config))
    reference = host()
    assert reference['executor'] == 'clang' and reference['linked'] and len(reference['compiled']) == 3
    assert subprocess.run([reference['executable']]).returncode == 42
    assert host('archive') and not host('archive')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as root:
        verify(Path(root), json.loads(Path(sys.argv[1]).read_text()), Path(sys.argv[2]) if len(sys.argv) > 2 else None)

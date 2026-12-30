"""On-demand partial SDK module gate. Configure with -DSCPP_ENABLE_FILESYSTEM=ON.
Add -DSCPP_ENABLE_REGEX=ON to include scalar regex and pinned PCRE2 checks.

    python3 compiler/tests/compiler_capabilities/standard_collections/modules.py OUT --sanitize

The consumer sees only the installed files and compiler, without native source trees.
"""
import argparse
from hashlib import sha256
import json
from pathlib import Path
import shutil
import tempfile

from regex_module import exercise_regex
from run import Client, ROOT, TARGETS, execute, package

FS = ('filesystem',)
NUMBERS = '''
$a int8 = -8;
$b int16 = -32768;
$c uint16 = 65535;
$d int32 = 123456;
$e uint32 = 4294967295;
$f uint64 = stable_hash_string_u64("abc");
echo $a, " ", $b, " ", $c, " ", $d, " ", $e, " ", $f;
'''
NUMERIC_OUTPUT = '-8 -32768 65535 123456 4294967295 16654208175385433931'
CLOCK = '''
$start = dt_monotonic_ms();
dt_sleep_ms(0);
$us uint64 = dt_monotonic_us();
$ns uint64 = dt_monotonic_ns();
if (dt_monotonic_ms() < $start || time() <= 0 || dt_now() <= 0 || dt_now_ms() <= 0) { return 1; }
if (strlen(microtime()) < 12 || dt_format("U", 0) !== "0" || dt_format_now("x") !== "x") { return 2; }
if (dt_format_iso_utc(0) !== "1970-01-01T00:00:00Z") { return 3; }
if (date("x") === "" || date("Y-m-d", 0) !== "1970-01-01" || date("x", null) === "") { return 4; }
$stamp = 17;
take($stamp, $error, $ok) = dt_parse_iso_utc(dt_format_iso_utc(0));
if (!$ok || $stamp !== 0) { return 5; }
take($stamp, $error, $ok) = dt_parse_iso_utc("invalid");
if ($ok || !$error || $stamp !== 0) { return 6; }
take($stamp, $error, $ok) = dt_parse("1970-01-02");
if (!$ok || dt_format("Y-m-d", $stamp) !== "1970-01-02") { return 7; }
take($stamp, $error, $ok) = dt_parse("not a local timestamp");
if ($ok || !$error || dt_format("Y-m-d", $stamp) !== "1970-01-02") { return 8; }
$second = 13;
take($second, $found) = strtotime("+1 day", 0);
if (!$found || $second !== 86400) { return 9; }
take($second, $found) = strtotime("this is not a date", null);
if ($found || $second !== 86400) { return 10; }
take($second, $found) = strtotime("1970-01-01 00:00:00 UTC");
if (!$found || $second !== 0) { return 11; }
'''
SOURCE = r'''
function names(string $path): result<vector<string>> {
    return fs_scan($path);
}
if (fs_is_windows() || !mkdir("dir") || !is_dir("dir") || file_exists("dir/missing")) { return 1; }
if (!touch("dir/a") || !fs_exists("dir/a") || !is_file("dir/a") || is_link("dir/a")) { return 2; }
if (file_exists("dir/a\0suffix") || fs_is_file("dir/a\0suffix")) { return 3; }
if (!copy("dir/a", "dir/b") || !rename("dir/b", "dir/c")) { return 4; }
if (basename("dir/a\0suffix") !== "a\0suffix" || dirname("dir/file") !== "dir") { return 5; }
$entries vector<string> = ["seed"];
take($entries, $error, $ok) = names("dir");
if (!$ok || implode(":", $entries) !== "a:c") { return 11; }
take($entries, $error, $ok) = fs_scan("dir/a");
if ($ok || $error->get_message() !== "fs_scan: cannot enumerate directory" || $entries[1] !== "c") { return 12; }
take($entries, $error, $ok) = fs_scan("dir\0extra");
if ($ok || $error->get_message() !== "fs_scan: invalid path") { return 13; }
$listing = scandir("dir");
if (take($first) = $listing) {
    $first[0] = "changed";
} else { return 14; }
if (take($second) = $listing) {
    if (implode("", $second) !== "ac") { return 15; }
} else { return 16; }
if (is_success(scandir("missing"))) { return 17; }
if (!mkdir("emptydir")) { return 18; }
if (take($none, $why) = fs_scan("emptydir")) {
    if (count($none) !== 0) { return 19; }
} else { return 20; }
if (!rmdir("emptydir")) { return 21; }
$bytes = "contents with embedded\0bytes and heap storage";
$written int = -1;
take($written, $error, $ok) = fs_put("dir/a", $bytes);
if (!$ok || $written !== strlen($bytes)) { return 22; }
$contents string = "unchanged";
take($contents, $error, $ok) = fs_get("dir/a");
if (!$ok || $contents !== $bytes) { return 23; }
take($contents, $error, $ok) = fs_get("dir/a\0suffix");
if ($ok || $contents !== $bytes || $error->get_message() !== "fs_get: path contains a NUL byte") { return 24; }
if (file_get_contents("missing") !== false || file_put_contents("dir/missing/child","x") !== false) { return 25; }
if (!(take($n) = file_put_contents("dir/c", $bytes))) { return 26; }
if (!(take($copy) = file_get_contents("dir/c"))) { return 27; }
if ($copy !== $bytes || $n !== $written) { return 28; }
if (!(take($mtime) = filemtime("dir/a"))) { return 29; }
if (!(take($size) = filesize("dir/a"))) { return 30; }
if (!(take($full) = realpath("dir/a"))) { return 31; }
if ($size !== $written || fs_size($full) !== $size || fs_mtime($full) !== $mtime) { return 32; }
if (!(take($snapshot) = fs_read_snapshot($full, $mtime, $size))) { return 33; }
if ($snapshot !== $bytes || is_success(fs_read_snapshot($full, $mtime, $size + 1))) { return 34; }
if (!(take($reserved) = fs_stage("dir"))) { return 35; }
if (!is_file($reserved) || !unlink($reserved)) { return 36; }
if (!unlink("dir/a") || !fs_remove("dir/c") || !rmdir("dir")) { return 6; }
echo fs_basename("abc/def");
return 0;
'''


def verify_datetime_package(published, mode):
    """Match the configured leaves exactly and keep C-only flags away from C++."""
    api = json.loads((published / 'interface.json').read_text())
    reference = ROOT / 'runtime/generated/public/scpp/datetime'
    expected = {p.name: p.read_bytes() for p in reference.glob('*.hpp')}
    assert bool(expected) == ('datetime' in api['modules'])
    assert expected == {p.name: p.read_bytes() for p in (published / 'scpp/datetime').glob('*.hpp')}
    if not expected:
        assert not (published / 'datetime.module.json').exists()
        assert not (published / 'modules/datetime').exists()
        return
    assert {Path(row['header']).name for row in api['modules']['datetime'].values()} == set(expected)
    if 'php_strtotime.hpp' in expected:
        graph = published.parent / f'work/library-{mode}/modules/datetime/build.ninja'
        text = graph.read_text()
        c = text.split('rule compile_c\n', 1)[1].splitlines()[0]
        cpp = text.split('rule compile\n', 1)[1].splitlines()[0]
        assert '-DHAVE_STRTOLL=1' in c and '-stdlib=' not in c and '-std=c++' not in c
        assert '-DHAVE_STRTOLL' not in cpp


def verify_profile(client):
    """Use new pins so incompatible declarations reach validation beyond the file hashes."""
    def reject(profile, diagnostic, manifest=None):
        data = {} if manifest is None else {'filesystem.module.json': json.dumps(manifest, separators=(',', ':')).encode()}
        for name, content in data.items():
            profile['files'][name] = sha256(content).hexdigest()
        data['interface.json'] = json.dumps(profile, separators=(',', ':')).encode()
        with tempfile.TemporaryDirectory(dir=client.base) as root:
            base = Path(root)
            pkg = base / sha256(data['interface.json']).hexdigest()
            shutil.copytree(client.pkg, pkg)
            for name, content in data.items():
                (pkg / name).write_bytes(content)
            probe = Client(base, client.consumer, pkg, client.target)
            probe.build('profile', 'echo 1;', modules=FS, error=diagnostic)

    profile = (client.pkg / 'interface.json').read_text()
    if 'scpp/mt_segment.hpp' in json.loads(profile)['files']:
        api = json.loads(profile)
        del api['collections']['segment_storage']
        reject(api, 'Incompatible SDK segment storage')
        api = json.loads(profile)
        api['collections']['requirements']['hash']['fields'][:2] = [0, 1]
        reject(api, 'Incompatible SDK segment projection')
    for header in ['scpp/boxed_key.hpp', 'scpp/detail/concrete_index.hpp']:
        api = json.loads(profile)
        if header in api['files']:
            del api['files'][header]
            reject(api, 'Incompatible string SDK')
    api = json.loads(profile)
    if 'mysqli' in api['modules']:
        native = api['collections']['native']
        for key in ['general:func:db_batch_add_ints', 'php:mysqli_batch:add_ints']:
            native[key] = native['general:func:db_batch_add_floats']
        reject(api, 'Incompatible collection ABI signature')
        api = json.loads(profile)
        api['collections']['native']['php:mysqli_stmt:execute_id_slice'] = 'another_tail'
        reject(api, 'Incompatible collection ABI signature')
        api = json.loads(profile)
        api['modules']['mysqli']['php:mysqli_stmt:bind_param']['pack']['tags'].reverse()
        reject(api, 'Incompatible SDK module profile')
        api = json.loads(profile)
    if 'regex' in api['modules']:
        native = api['collections']['native']
        # The same arity and scalar operands can still write incompatible list and map layouts.
        native['general:func:regex_match_named'] = native['general:func:regex_match']
        reject(api, 'Incompatible collection ABI signature')
        api = json.loads(profile)
        native = api['collections']['native']
        numbered = 'overload:3:vector<string>:php:func:preg_match'
        named = 'overload:3:hash<string,string>:php:func:preg_match'
        native[named] = native[numbered]
        reject(api, 'Incompatible collection ABI signature')
        api = json.loads(profile)
        callbacks = api['modules']['regex'].get('callback:php:func:preg_replace_callback')
        if callbacks:
            callbacks['allowed'] = 0
            reject(api, 'Incompatible SDK module profile')
    for change in ['mode', 'arity']:
        api = json.loads(profile)
        signature = api['modules']['filesystem']['general:func:fs_exists']
        if change == 'mode':
            signature['inputs'][0][2] = False
        else:
            signature['required'] = 0
        reject(api, 'Incompatible SDK module profile')
    api = json.loads(profile)
    if 'numeric' in api['modules']:
        api['modules']['numeric']['type:uint64']['value_bits'] = 32
        reject(api, 'Incompatible SDK module profile')
    api = json.loads(profile)
    if 'process' in api['modules']:
        field = api['modules']['process']['field:function_fragment:parameters']
        field['symbol'] = 'another_copy_out'
        reject(api, 'Incompatible SDK module profile')
    for options, message in [({'path': '../../foreign'}, 'SDK dependency conflict'),
                             ({'modules': ['missing']}, 'Missing SDK requirement')]:
        manifest = json.loads((client.pkg / 'filesystem.module.json').read_text())
        manifest['dependencies']['runtime'] = options
        reject(json.loads(profile), message, manifest)


def generated(out):
    root = out / 'gen'
    return {p.relative_to(root): p.read_bytes() for p in root.rglob('*') if p.suffix in ('.cpp', '.ll', '.hpp')}


def source_flavors(client):
    """General module names use the same physical bindings in each frontend."""
    for suffix in ('cpp', 'js', 'py'):
        source = ('if fs_basename("abc/def") != "def":\n    return 1\nreturn 0\n' if suffix == 'py' else
                  'if (fs_basename("abc/def") != "def") { return 1; } return 0;')
        label = 'flavor-' + suffix
        for program in [source, source.replace('abc/', 'edited/'), None, source]:
            if program is None:
                client.build(label, source, suffix=suffix, error='requires module runtime-filesystem')
                continue
            out, _, _ = client.build(label, program, modules=FS, suffix=suffix)
            execute(out / 'bin/program', '')
        fresh, _, _ = client.build(label + '-fresh', source, modules=FS, suffix=suffix)
        assert generated(fresh) and generated(fresh) == generated(out)


def exercise(client, sanitized):
    verify_profile(client)
    source_flavors(client)
    archive = client.pkg / 'modules/filesystem/provider.a'
    if (client.pkg / 'scpp/filesystem/file_lock_handle.hpp').exists():
        resources = (ROOT / 'compiler/tests/fixtures/lowered_ir/runtime_module/locks.phs').read_text() + r'''
if (fs_put("receipt.csv", "old") !== 3) { return 1; }
$meta file_stamp = fs_file_stamp("receipt.csv");
if ($meta->size !== 3 || $meta->mtime !== fs_mtime("receipt.csv")) { return 2; }
$pin file_pin_handle = fs_pin_open("receipt.csv");
if (!fs_pin_present($pin) || !fs_pin_matches($pin, "receipt.csv")) { return 3; }
$second = $pin;
if (!unlink("receipt.csv") || fs_put("receipt.csv", "new") !== 3) { return 4; }
if (fs_pin_matches($second, "receipt.csv") || fs_pin_read($second) !== "old") { return 5; }
$missing file_pin_handle = fs_pin_open("absent");
if (fs_pin_present($missing) || is_success(fs_pin_read($missing))) { return 6; }
if (check_locks(false) !== 0) { return 7; }
try { echo check_locks(true); return 8; }
catch (Exception $expected) {
    if ($expected->get_message() !== "release on exit") { return 9; }
}
if (!unlink("snapshot.lock") || !unlink("receipt.csv")) { return 10; }
echo "ok";
'''
        out, _, paths = client.build('resources', resources, modules=FS)
        execute(out / 'bin/program', 'ok')
        if sanitized:
            client.sanitize(out, paths, sanitized, 'ok')


    def check(label, source=SOURCE, expected='def'):
        out, report, paths = client.build(label, source, modules=FS)
        assert paths.count(archive) == 1, paths
        execute(out / 'bin/program', expected)
        return out, report, paths

    _, _, links = client.check('module', 'echo 1;', '1')
    assert archive not in links
    client.build('module', SOURCE, error='requires module runtime-filesystem')
    check('module')
    _, report, _ = check('module')
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    changed = SOURCE.replace('abc/def', 'abc/edited')
    check('module', changed, 'edited')
    client.build('module', changed, error='requires module runtime-filesystem')
    recovered, _, _ = check('module', changed, 'edited')
    fresh, _, _ = check('clean', changed, 'edited')

    assert generated(fresh) and generated(fresh) == generated(recovered)
    client.build('module', 'function leak(file_lock_handle $h): int {return 1;} echo 1;',
                 error='requires module runtime-filesystem')
    client.build('module', 'use function fs_lock_empty as lock_file; echo 1;',
                 error='requires module runtime-filesystem')
    check('module')
    client.build('module', 'echo 1;', modules=('not_qualified',), error='Unknown submodule')
    for path in [client.pkg / 'filesystem.module.json', archive, client.pkg / 'scpp/filesystem/fs_exists.hpp']:
        original = path.read_bytes()
        try:
            path.write_bytes(original + b' ')
            client.build('module', SOURCE, modules=FS, error='Incompatible string SDK artifact')
        finally:
            path.write_bytes(original)
    out, _, links = check('module')
    if sanitized:
        client.sanitize(out, links, sanitized, 'def')
    profiles = json.loads((client.pkg / 'interface.json').read_text())['modules']
    if 'regex' in profiles:
        exercise_regex(client, sanitized, generated)
    else:
        assert not any((client.pkg / name).exists() for name in ('regex.module.json', 'regex-deps', 'scpp/regex'))
    if 'numeric' in profiles:
        client.build('numbers', NUMBERS, modules=FS, error='requires module runtime-numeric')
        out, _, links = client.build('numbers', NUMBERS, modules=('numeric',))
        assert client.pkg / 'modules/numeric/provider.a' in links and archive not in links
        execute(out / 'bin/program', NUMERIC_OUTPUT)
        if sanitized:
            client.sanitize(out, links, sanitized, NUMERIC_OUTPUT)
    if 'datetime' not in profiles:
        client.build('clock', 'echo 1;', modules=('datetime',), error='Unknown submodule')
    else:
        client.build('clock', CLOCK, modules=('numeric',), error='requires module runtime-datetime')
        client.build('clock', 'echo strtotime("x");', modules=('numeric',), error='requires module runtime-datetime')
        out, _, links = client.build('clock', CLOCK + NUMBERS, modules=('datetime',))
        for alias in ('numeric', 'datetime'):
            assert links.count(client.pkg / f'modules/{alias}/provider.a') == 1
        execute(out / 'bin/program', NUMERIC_OUTPUT)
        if sanitized:
            client.sanitize(out, links, sanitized, NUMERIC_OUTPUT)
        # No explicit numeric request. Removing datetime must also withdraw its type grants.
        client.build('clock', NUMBERS, error='requires module runtime-numeric')
        recovered, _, _ = client.build('clock', CLOCK + NUMBERS, modules=('datetime',))
        execute(recovered / 'bin/program', NUMERIC_OUTPUT)
    if 'process' in profiles:
        memory = ('if (memory_get_usage() <= 0 || memory_get_peak_usage(true) <= 0 || '
                  'memory_get_usage(false) <= 0 || memory_get_peak_usage() <= 0) { return 7; }')
        client.build('memory', memory, modules=FS, error='requires module runtime-process')
        client.build('memory', 'fragment_open("unused","unused");', modules=FS,
                     error='requires module runtime-process')
        out, _, links = client.build('memory', memory + SOURCE, modules=(*FS, 'process', 'process'))
        assert links.count(archive) == 1 and links.count(client.pkg / 'modules/process/provider.a') == 1
        execute(out / 'bin/program', 'def')
        if sanitized:
            client.sanitize(out, links, sanitized, 'def')
    print(client.name, 'partial module admission, linking, execution, pinning and recovery passed', flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('out', type=Path)
    parser.add_argument('--reuse', action='store_true')
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    work = args.out.resolve()
    work.mkdir(parents=True, exist_ok=args.reuse)
    trial = Path(tempfile.mkdtemp(dir=work))
    consumer = trial / 'consumer'
    shutil.copytree(ROOT / 'compiler', consumer / 'compiler', ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    for src in ('tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT / src, consumer / src)
    (consumer / 'app').mkdir()
    for mode in TARGETS:
        published = package(work, mode, False, args.reuse)
        verify_datetime_package(published, mode)
        pkg = trial / 'installed' / published.name
        shutil.copytree(published, pkg)
        assert 'filesystem' in json.loads((pkg / 'interface.json').read_text()).get('modules', {}), 'Enable filesystem'
        sanitized = package(work, mode, True, args.reuse) if args.sanitize else None
        base = trial / mode
        base.mkdir()
        for target in TARGETS:
            exercise(Client(base, consumer, pkg, target), sanitized)


if __name__ == '__main__':
    main()

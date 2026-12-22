"""On-demand partial SDK module gate. Configure with -DSCPP_ENABLE_FILESYSTEM=ON.

    python3 compiler/tests/compiler_capabilities/standard_collections/modules.py OUT --sanitize

The consumer sees only the installed files and compiler, without native source trees.
"""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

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
if (!unlink("dir/a") || !fs_remove("dir/c") || !rmdir("dir")) { return 6; }
echo fs_basename("abc/def");
return 0;
'''


def exercise(client, sanitized):
    archive = client.pkg / 'modules/filesystem/provider.a'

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

    def generated(out):
        root = out / 'gen'
        return {p.relative_to(root): p.read_bytes() for p in root.rglob('*') if p.suffix in ('.cpp', '.ll', '.hpp')}

    assert generated(fresh) and generated(fresh) == generated(recovered)
    for bad in ['echo file_get_contents("a");', 'echo fs_lock_empty();',
                'use function fs_get as read; echo 1;']:
        client.build('module', bad, modules=FS, error='not published by installed module runtime-filesystem')
    client.build('module', 'function leak(file_lock_handle $h): int {return 1;} echo 1;', modules=FS,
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
    if 'numeric' in profiles:
        client.build('numbers', NUMBERS, modules=FS, error='requires module runtime-numeric')
        out, _, links = client.build('numbers', NUMBERS, modules=('numeric',))
        assert client.pkg / 'modules/numeric/provider.a' in links and archive not in links
        execute(out / 'bin/program', NUMERIC_OUTPUT)
        if sanitized:
            client.sanitize(out, links, sanitized, NUMERIC_OUTPUT)
    if 'datetime' in profiles:
        client.build('clock', CLOCK, modules=('numeric',), error='requires module runtime-datetime')
        client.build('clock', 'echo dt_parse("x");', modules=('datetime',),
                     error='not published by installed module runtime-datetime')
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
        client.build('memory', 'echo shell_exec("unused");', modules=('process',),
                     error='not published by installed module runtime-process')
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

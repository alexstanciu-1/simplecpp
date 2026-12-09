"""Compile the PHS snapshot against the filesystem provider and observe the actual close syscall."""
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from app_namespace_native import invoke, service

bundle = (repo / 'compiler-scpp/05_backend/cpp_support/bundle.phs').read_text()
snapshot = bundle[bundle.index('final class cpp_bundle_snapshot'):bundle.index('/** Publishes a generated program')]
operations = bundle[bundle.index('private static function check_parents'):bundle.index('/** A corrupt inventory')]
# The declaration mirror has no executable manifest decoder yet. Supply that dependency only.
source = '''
interface cpp_bundle_prior {
    public function contents():cpp_manifest_contents;
    public function checked_manifest(string $directory):cpp_manifest_contents;
}
class cpp_manifest_contents {
    public string $text = "";
    public vector<string> $translation_units = [];
    public vector<string> $headers = [];
    public function __construct(mixed $document) {}
}
''' + snapshot + 'class Cpp_Bundle {\n' + operations + '''
    private static function decode_manifest(string $text):cpp_manifest_contents {
        if ($text === "invalid") {throw Exception::make("invalid manifest");}
        $contents = new cpp_manifest_contents((mixed)[]);
        $contents->text = $text;
        return $contents;
    }
}
function retain_snapshot():cpp_bundle_snapshot {
    $original = Cpp_Bundle::snapshot(".");
    $alias = $original;
    return $alias;
}
function replace_manifest():void {
    $alias = retain_snapshot();
    if ($alias->checked_manifest(".")->text !== "same") {throw Exception::make("wrong bytes");}
    $moved bool = fs_rename("replacement", "manifest.json");
    if (!$moved) {throw Exception::make("rename failed");}
    try {
        $alias->checked_manifest(".");
        throw Exception::make("accepted replacement");
    } catch (Exception $error) {
        if ($error->get_message() !== "Program bundle changed during compilation: retry the build") {throw $error;}
    }
    if (fs_exists("closed")) {throw Exception::make("early close");}
}
if (fs_exists("reject-decode")) {
    try {
        Cpp_Bundle::snapshot(".");
        return 3;
    } catch (Exception $error) {
        if ($error->get_message() !== "invalid manifest" || !fs_exists("closed")) {return 4;}
    }
    return 0;
}
replace_manifest();
if (!fs_exists("closed")) {return 1;}
$absent = Cpp_Bundle::snapshot("absent");
if (!$absent->matches("absent/manifest.json") || $absent->matches("manifest.json")) {return 2;}
return 0;
'''
# Save the original device and inode before main. Observe close without retaining the file.
wrapper = r'''
#include <fcntl.h>
#include <sys/stat.h>
#include <unistd.h>
#include <cerrno>
static struct stat expected;
__attribute__((constructor)) static void remember_manifest() {
    if (stat("manifest.json", &expected) != 0) _exit(89);
}
extern "C" int __real_close(int);
extern "C" int __wrap_close(int fd) {
    static int watched = -1;
    struct stat actual{};
    int saved = errno;
    bool valid = fstat(fd, &actual) == 0;
    bool same = valid &&
        actual.st_dev == expected.st_dev && actual.st_ino == expected.st_ino;
    if (same || (fd == watched && !valid)) {
        watched = fd;
        int marker = open("closed", O_CREAT | O_WRONLY | O_APPEND, 0600);
        if (marker < 0 || write(marker, "x", 1) != 1) _exit(90);
        __real_close(marker);
    }
    errno = saved;
    return __real_close(fd);
}
'''
with TemporaryDirectory() as tmp:
    work = Path(tmp)
    app, out = work/'app', work/'out'
    app.mkdir()
    (app/'module.json').write_text(json.dumps({'entry':'main.phs', 'general_api':True,
                                               'dependencies':{'runtime':{'modules':['filesystem']}}}))
    (app/'main.phs').write_text(source)
    compiler = service(app, out)
    try:
        report = invoke(compiler)
        assert 'error' not in report, report
    finally:
        compiler.stdin.close()
        compiler.wait()
    manifest = json.loads((out/'manifest.json').read_text())
    (work/'wrap.cpp').write_text(wrapper)
    units = [out/file for file in manifest['translation_units']]
    if '--llvm' in sys.argv[1:]:
        llvm = work/'llvm'
        subprocess.run(['php', repo/'compiler/tools/lowered_ir.php', 'llvm', app/'module.json', llvm], check=True)
        units = sorted(llvm.rglob('*.ll'))
        assert units
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        native = repo/'compiler/05_backend/emit_llvm/native'
        units += [llvm/'runtime_bindings.cpp', *(native/(name+'.cpp') for name in
                                                 ('entry', 'owners', 'cleanup', 'errors', 'packs', 'boxed'))]
    subprocess.run(['clang++','-std=c++23','-stdlib=libc++','-I',repo/'runtime/generated/public',
                    *units,work/'wrap.cpp','-Wl,--wrap=close',*manifest['link_inputs'],'-o',work/'probe'],check=True)
    (work/'manifest.json').write_bytes(b'same')
    (work/'replacement').write_bytes(b'same')
    subprocess.run([work/'probe'],cwd=work,check=True)
    assert (work/'closed').read_bytes() == b'x'
    (work/'closed').unlink()
    (work/'manifest.json').write_bytes(b'invalid')
    (work/'reject-decode').touch()
    subprocess.run([work/'probe'],cwd=work,check=True)
    assert (work/'closed').read_bytes() == b'x'

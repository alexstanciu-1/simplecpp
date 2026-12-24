"""Cross the installed SDK, an independent exported library and the application.

Run library_clients.py WORK using the two publications described by fields.py.
"""
from pathlib import Path
import hashlib
import json
import shutil
import sys
import tempfile
from fields import clients
from library_delivery import PROVIDER, CLIENT
from run import run, execute

LIBRARY = """
export function advance_if(bool $enabled, int &$total):bool {
    if ($enabled) { ++$total; }
    return $enabled;
}
export function lookup_offset(const ?int &$offset):result_or_false<int> {
    if ($offset === null) { return false_sentinel; }
    return $offset ?? 0;
}
export function lookup_label(const ?string &$label, bool $fail):result_or_false<string> {
    if ($label === null) { return false_sentinel; }
    $copy = ($label ?? "") . "!";
    if ($fail) { throw new Exception("label rollback"); }
    return move($copy);
}
export function repeat_text(const string &$text):vector<string> {return [$text,$text];}
export function pick_text(const vector<string> &$values, int $index):string {
    if ($index >= count($values)) {throw new Exception("missing entry");}
    return $values[$index];
}
function private_count(const vector<string> &$values):int {return count($values)+0;}
export function text_count(const vector<string> &$values):int {return private_count($values);}
export function borrowed_total(const hash<string,int> &$labels, const vector<int> &$numbers):int {
    return strlen($labels[7]) + $numbers[1];
}
export function copy_one<T>(T $x):T {return $x;}
export data struct Values<T> implements List<T>,Appendable<T> {
    private buffer<T> $items;
    public function append(T $v):void {
        $this->items->grow_to($this->size()+1);
        $this->items->construct_next($v);
    }
    public function size():int {return $this->items->initialized_count();}
    public function at(int $i):T {return $this->items->read_initialized($i);}
}
"""
APPLICATION = """
$labels hash<string,int> = [7=>"an entry longer than inline storage"];
$numbers vector<int> = [2,3];
if (borrowed_total(numbers:$numbers,labels:$labels) !== strlen($labels[7]) + 3) {return 51;}
$total = 7;
if (!advance_if(total:$total,enabled:true) || advance_if(false,$total) || $total !== 8) {return 41;}
$offset ?int = null;
if (take($missing_offset) = lookup_offset($offset)) {return 42;}
$offset = 0;
if (take($found_offset) = lookup_offset($offset)) {
    if ($found_offset !== 0) {return 43;}
} else {return 44;}
$label ?string = null;
if (take($nothing) = lookup_label($label,false)) {return 45;}
$label = "a label longer than inline storage";
if (take($found_label) = lookup_label($label,false)) {
    if ($found_label !== "a label longer than inline storage!") {return 46;}
} else {return 47;}
try {
    if (take($aborted) = lookup_label($label,true)) {return 48;}
    return 49;
} catch (Exception $failure) {
    if ($failure->get_message() !== "label rollback") {return 50;}
}
$text="an exported string longer than inline storage";
$pair=repeat_text($text);
$selected=pick_text(index:1,values:$pair);
$pair[1]="changed";
$text="overwritten";
if ($selected!==$pair[0] || $selected!=="an exported string longer than inline storage" || text_count($pair)!==2) {return 11;}
try {
    $selected=pick_text($pair,2);
    return 12;
} catch (Exception $error) {
    if ($error->get_message()!=="missing entry" || $selected!==$pair[0]) {return 13;}
}
$names vector<string>=["a name longer than the inline limit"];
$index hash<vector<string>,string>=["first"=>$names];
$copy=copy_one<hash<vector<string>,string>>($index);
$names[0]="changed";
$store Values<hash<vector<string>,string>>;
$store[]=$copy;
$store[]=$index;
$copy->clear();
$index["first"]=$names;
echo $store[0]["first"][0],":",$store[1]["first"][0],":",$index["first"][0];
$values Values<string>;
$values[]="another heap allocated string";
$outer vector<Values<string>>=[$values];
$values[]="extra";
echo ":",count($outer[0]),":",$outer[0][0];
return 0;
"""
LIBRARY += PROVIDER
APPLICATION = CLIENT + APPLICATION
EXPECTED = "a name longer than the inline limit:a name longer than the inline limit:changed:1:another heap allocated string"


def build(client, app, out, mode, error=None):
    flags = [] if mode is None else ["--ir-" + mode]
    result = run("php", "compiler/main.php", "build", app, client.pkg / "native-layout/facts.json",
                 out / "gen", out / "bin", client.config, *flags, cwd=client.consumer, status=1 if error else 0)
    if error:
        assert error in result.stderr and "Fatal error" not in result.stderr, result.stderr
        return
    return json.loads(result.stdout)


def changed_imports(client, library, app, out, mode):
    source = library / "ops.phs"
    program = out / "bin/program"
    # Change only a private body. The caller must link to the new generation without recompiling.
    source.write_text(LIBRARY.replace("count($values)+0", "count($values)+1"))
    native = build(client, app, out, mode)["native"]
    assert native.get("linked", True) and not native.get("compiled") and " -c " not in native.get("stdout", ""), native
    run(program, status=11)
    source.write_text(LIBRARY.replace("$index", "$position"))
    build(client, app, out, mode, "Unknown named argument: index")
    run(program, status=11)
    source.write_text(LIBRARY.replace("export function text_count(const vector<string> &$values):int {return private_count($values);}",
                                      "export function text_count(const string &$values):int {return 2;}"))
    build(client, app, out, mode, "exact storage type")
    source.write_text(LIBRARY.replace("const string &$text", "string &$text"))
    build(client, app, out, mode, "Unsupported export parameter")
    run(program, status=11)
    source.write_text(LIBRARY)
    build(client, app, out, mode)
    execute(program, EXPECTED)


def rejected_package(client, package, app, out, mode):
    # Re-pin an otherwise intact package so verification reaches the provider checks.
    manifest = package / "module.json"
    original = manifest.read_bytes()
    info = json.loads(original)
    directory = package / info["publication"]
    for pin, error in ((None, "Missing standard collections provider"), ("0" * 64, "Conflicting library generation")):
        api = json.loads((directory / "interface.json").read_bytes())
        if pin is None:
            del api["requires"]["collections"]
        else:
            api["requires"]["collections"] = pin
        data = json.dumps(api).encode()
        digest = hashlib.sha256(data).hexdigest()
        generation = package / digest
        generation.mkdir()
        try:
            (generation / "interface.json").write_bytes(data)
            for archive in directory.glob("*.a"):
                (generation / archive.name).hardlink_to(archive)
            manifest.write_text(json.dumps(dict(info, publication=digest)))
            build(client, app, out, mode, error)
            execute(out / "bin/program", EXPECTED)
        finally:
            manifest.write_bytes(original)
            shutil.rmtree(generation)
    main = app / "main.phs"
    main.write_text(APPLICATION.replace("text_count($pair)", "private_count($pair)"))
    build(client, app, out, mode, "Unknown function")
    main.write_text(APPLICATION)
    build(client, app, out, mode)
    execute(out / "bin/program", EXPECTED)


def check(client, producers=("cpp", "llvm"), *, default=False):
    folder = client.base / (client.name + "-libraries")
    library = folder / "support"
    library.mkdir(parents=True)
    (library / "module.json").write_text(json.dumps(dict(name="support", kind="library", sources=["ops.phs"])))
    (library / "ops.phs").write_text(LIBRARY)
    app = folder / "app"
    app.mkdir()
    (app / "main.phs").write_text(APPLICATION)

    def verify(dep, name, installed=False):
        out = folder / name
        manifest = dict(name="app", general_api=True, sources=["main.phs"],
                        dependencies={"support": dict(path="../"+dep)})
        (app / "module.json").write_text(json.dumps(manifest))
        report = build(client, app, out, None if default else client.target)
        program = out / "bin/program"
        execute(program, EXPECTED)
        if installed:
            package = folder / dep
            manifest = json.loads(Path(report["manifest"]).read_text())
            links = [Path(p).resolve() for p in manifest["link_inputs"]]
            assert any(p.is_relative_to(package) for p in links), links
            assert all(p.is_relative_to(package) or p.is_relative_to(client.pkg) for p in links), links
            interface = json.loads(next(package.glob("*/interface.json")).read_text())
            functions = interface["functions"]
            for key in ("advance_if", "lookup_offset", "lookup_label"):
                assert functions[key]["abi"] == "ordinary-v2"
            assert functions["advance_if"]["parameters"][1]["mode"] == "reference"
            assert functions["lookup_label"]["result"] == "result_or_false<string>"
            assert functions["pick_text"]["parameters"] == [
                dict(name="values", mode="readonly_reference", type="vector<string>"),
                dict(name="index", mode="value", type="int64"),
            ]
            assert functions["borrowed_total"]["abi"] == "ordinary-v2"
            assert functions["borrowed_total"]["parameters"] == [
                dict(name="labels", mode="readonly_reference", type="hash<string,int64>"),
                dict(name="numbers", mode="readonly_reference", type="vector<int64>"),
            ]
            assert functions["pick_text"]["result"] == "string"
            assert functions["repeat_text"]["result"] == "vector<string>"
            assert functions["text_count"]["result"] == "int64"
            assert "collections" in interface["requires"]
            symbols = [functions["copy_one"]["abi"]["symbol"]]
            symbols.extend(functions[name]["symbol"] for name in ("repeat_text", "pick_text", "text_count", "borrowed_total"))
            symbols.extend(m["symbol"] for m in interface["records"]["Values"]["methods"].values())
            definitions = [line.split()[-1] for line in run("nm", "--defined-only", program).stdout.splitlines() if line.strip()]
            assert len(symbols) == 8 and all(definitions.count(s) == 1 for s in symbols), symbols
        cached = build(client, app, out, None if default else client.target)
        assert not cached["rebuilt"] and not cached["native"].get("linked"), cached
        print(client.name, name, dep, "passed", flush=True)

    verify("support", "source")
    mode = None if default else client.target
    changed_imports(client, library, app, folder / "source", mode)
    for backend in producers:
        build(client, library, folder / backend, None if default else backend)
        if default:
            assert list((folder / backend / "gen/library-llvm").glob("*.ll"))
            assert not list((folder / backend).rglob("*.cpp"))
        shutil.move(folder / backend / "bin", folder / ("package-" + backend))
    shutil.rmtree(library)
    for backend in producers:
        verify("package-" + backend, "installed-" + backend, True)
        verify("package-" + backend, "source", True)
        if backend == client.target:
            rejected_package(client, folder / ("package-" + backend), app, folder / "source", mode)


if __name__ == "__main__":
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix="libraries-", dir=root))
    print(work, flush=True)
    for client, _ in clients(root, work):
        check(client)

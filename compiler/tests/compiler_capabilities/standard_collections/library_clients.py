"""Cross the installed SDK, an independent exported library and the application.

Run library_clients.py WORK using the two publications described by fields.py.
"""
from pathlib import Path
import json
import shutil
import sys
import tempfile
from fields import clients
from run import run, execute

LIBRARY = """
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
EXPECTED = "a name longer than the inline limit:a name longer than the inline limit:changed:1:another heap allocated string"


def build(client, app, out, mode):
    flags = [] if mode is None else ["--ir-" + mode]
    result = run("php", "compiler/main.php", "build", app, client.pkg / "native-layout/facts.json",
                 out / "gen", out / "bin", client.config, *flags, cwd=client.consumer)
    return json.loads(result.stdout)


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
            symbols = [interface["functions"]["copy_one"]["abi"]["symbol"]]
            symbols.extend(m["symbol"] for m in interface["records"]["Values"]["methods"].values())
            definitions = [line.split()[-1] for line in run("nm", "--defined-only", program).stdout.splitlines() if line.strip()]
            assert len(symbols) == 4 and all(definitions.count(s) == 1 for s in symbols), symbols
        cached = build(client, app, out, None if default else client.target)
        assert not cached["rebuilt"] and not cached["native"].get("linked"), cached
        print(client.name, name, dep, "passed", flush=True)

    verify("support", "source")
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


if __name__ == "__main__":
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix="libraries-", dir=root))
    print(work, flush=True)
    for client, _ in clients(root, work):
        check(client)

"""On-demand proof of source-only runtime extension in a configured checkout.

Run runtime_export.py WORK [cpp|llvm] with the same prerequisites as fields.py.
The disposable publisher uses the existing checkout's generated build inputs.
"""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from independent import Independent
from run import Client, ENV, ROOT, execute, run

EXTRA = """
export function label_at(const vector<string> &$values, int $index, const string &$suffix):string {
    return $values[$index] . $suffix;
}
"""
CALL = r'''
$words vector<string> = ["first", "a long string that lives outside inline storage"];
$suffix = "!";
$result = fields\label_at(suffix:$suffix, index:1, values:$words);
$words[1] = "changed";
echo $result;
'''
UNPUBLISHED = CALL.replace("suffix:$suffix, index:1, values:$words", "$words, 1, $suffix")
EXPECTED = "a long string that lives outside inline storage!"


def publish(root, mode, reject=False):
    sdk = root / "sdk"
    source = root / "runtime_next/string"
    command = ["php", source / "package.php", "publish-collections", sdk, mode,
               source / "src", source / "provider.json"]
    if reject:
        pin = (sdk / "current").read_bytes()
        result = subprocess.run(command, cwd=root, env=ENV, capture_output=True, text=True)
        assert result.returncode and "Unsupported export parameter" in result.stderr, result.stderr
        assert (sdk / "current").read_bytes() == pin
        return
    package = Path(run(*command, cwd=root).stdout.strip())
    assert package == sdk / (sdk / "current").read_text().strip()
    return package


def interfaces(package, module):
    sdk = json.loads((package / "interface.json").read_bytes())
    profile = sdk["collections"]
    pin = profile["fields"]
    assert json.loads((package / module / "module.json").read_bytes())["publication"] == pin
    api = json.loads((package / module / pin / "interface.json").read_bytes())
    assert api["requires"] == {"collections": profile["publication"]}
    return profile, api["functions"]


def exercise(client, module):
    out, _, links = client.check("added", CALL, EXPECTED)
    assert any(path.is_relative_to(client.pkg / module) for path in links)
    for name in (r"fields\field_capacity", "label_at", "__scpp_bytes"):
        client.build("added", UNPUBLISHED.replace(r"fields\label_at", name), error="Unknown function")
        execute(out / "bin/program", EXPECTED)
    client.check("added", CALL, EXPECTED)


def check(work, mode):
    root = work / "publisher"
    shutil.copytree(ROOT / "runtime_next", root / "runtime_next")
    for folder in ("compiler", "runtime", "tools", "build"):
        (root / folder).symlink_to(ROOT / folder, target_is_directory=True)
    (root / "app").mkdir()
    fields = root / "runtime_next/src/fields"
    module = json.loads((fields / "module.json").read_bytes())["name"]
    source = fields / "join.phs"
    before = publish(root, mode)
    old, exports = interfaces(before, module)
    Client(root, root, before, mode).build("added", UNPUBLISHED, error="Unknown function")
    extended = source.read_text() + EXTRA
    source.write_text(extended)
    package = publish(root, mode)
    current, functions = interfaces(package, module)
    assert current["fields"] != old["fields"]
    assert current == dict(old, fields=current["fields"])
    added = functions.pop(r"fields\label_at")
    assert functions == exports and added["result"] == "string"
    assert [param["name"] for param in added["parameters"]] == ["values", "index", "suffix"]
    exercise(Client(root, root, package, mode), module)
    source.write_text(extended.replace("const string &$suffix", "string &$suffix"))
    publish(root, mode, reject=True)
    source.write_text(extended)
    assert publish(root, mode) == package

    # Only verified generation files cross into the consumer. Retire the entire provider work area.
    installed = work / "sdk" / package.name
    shutil.copytree(package, installed)
    assert not list(installed.rglob("*.phs"))
    shutil.rmtree(root)
    for backend in ("cpp", "llvm"):
        consumer = work / backend
        omit = ["tests", "docs", "examples"]
        if backend == "llvm":
            omit.extend(["emit_cpp", "*.cpp", "*.hpp"])
        shutil.copytree(ROOT / "compiler", consumer / "compiler", ignore=shutil.ignore_patterns(*omit))
        for folder in ("tools/api_generator/php", "tools/layout_probe"):
            shutil.copytree(ROOT / folder, consumer / folder)
        (consumer / "app").mkdir()
        client = Independent(consumer, consumer, installed) if backend == "llvm" else Client(consumer, consumer, installed, backend)
        exercise(client, module)
        print(mode, backend, "source-only export and relocated lookup passed", flush=True)


if __name__ == "__main__":
    with tempfile.TemporaryDirectory(prefix="runtime-export-", dir=sys.argv[1]) as folder:
        check(Path(folder).resolve(), sys.argv[2] if len(sys.argv) > 2 else "llvm")

"""Run with the PHP bootstrap and the repository's Clang preset runtime."""
from pathlib import Path
import re
import subprocess
import tempfile

here = Path(__file__).resolve().parent
repo = here.parents[4]
abstract = (repo / "compiler/03_parse/structures/abstract.php").read_text()
api = re.findall(r"^(?:enum (?:import_kind|declaration_duplicate_category):|interface ast_declaration_interface \{).*?^}", abstract, re.M | re.S)
assert len(api) == 3
def measure(out, root):
    # Instrument only the temporary generated output, after the unmodified run.
    header = out / "units/support/application_handles.hpp"
    text = header.read_text()
    lock = "Owner lock() const noexcept {"
    assert text.count(lock) == 1
    text = text.replace(lock, lock + """
        ++attempts;
        if (this->ptr && this->ptr->count) ++successes;
""")
    header.write_text('#pragma once\n#include <cstdio>\ninline unsigned attempts, successes;\n' + text)
    node = out / "units/Probe/node.cpp"
    text = node.read_text()
    start = text.index("struct owner_FuncNode::allocation")
    pos = text.index("value{} {}", start)
    text = text[:pos] + text[pos:].replace("value{} {}", """value{} {
        static bool reported = false;
        if (!reported) {
            reported = true;
            struct Empty : virtual scpp_records::ast_declaration_interface {};
            std::printf("bytes: node=%zu empty=%zu allocation=%zu owner=%zu weak=%zu position=%zu\\n",
                sizeof(value), sizeof(Empty), sizeof(*this), sizeof(owner_ast_declaration_interface),
                sizeof(weak_ast_declaration_interface), sizeof(::uint32_t));
        }
    }""", 1)
    node.write_text(text)
    unit = out / "units/Probe/relink.cpp"
    text, count = re.subn(r'(measure(Local|Head|Resolve|Chain)_\([^;\n]*\)\n\{)',
                          lambda m: m[1] + '\n CountLocks sample{"' + m[2] + '"};', unit.read_text())
    assert count == 4
    unit.write_text('''#include "../support/application_handles.hpp"
struct CountLocks {
    const char* name;
    unsigned a = attempts, s = successes;
    ~CountLocks() { std::printf("%s %u %u\\n", name, attempts-a, successes-s); }
};
''' + text)
    subprocess.run(["clang++", "-O2", "-std=c++23", "-stdlib=libc++", "-Iruntime/generated/public",
                    *out.rglob("*.cpp"), "build/clang/libscpp_runtime.a", "-o", root / "measure"],
                   cwd=repo, check=True)
    lines = subprocess.check_output([root / "measure"], text=True).splitlines()
    print("\n".join(lines))
    assert lines[0].startswith("bytes:")
    assert lines[1:] == ["Local 0 0", "Local 0 0", "Head 1 1", "Resolve 2 2",
                         "Chain 3 2", "Resolve 2 1", "Resolve 1 0"]


with tempfile.TemporaryDirectory() as temp:
    root = Path(temp)
    app, out = root / "app", root / "out"
    app.mkdir()
    (app / "module.json").write_text('{"name":"Probe","dependencies":{"runtime":{"modules":["numeric"]}}}')
    (app / "api.phs").write_text("\n".join(api))
    (app / "node.phs").write_bytes((here / "node.phs").read_bytes())
    (app / "relink.phs").write_bytes((here / "relink.phs").read_bytes())
    subprocess.run(["php", here / "oracle.php", root / "oracle"], cwd=repo, check=True)
    main = (here / "main.phs").read_text()
    cmd = ["php", "compiler/main.php", "project", app, "build/clang/native-layout/facts.json", out, "--force"]

    def compile_source(source, error=None):
        (app / "main.phs").write_text(source)
        run = subprocess.run(cmd, cwd=repo, text=True, capture_output=True)
        if error:
            assert run.returncode and error in run.stderr, run.stderr
        else:
            assert run.returncode == 0, run.stderr
            subprocess.run(["clang++", "-std=c++23", "-stdlib=libc++", "-Iruntime/generated/public",
                            *out.rglob("*.cpp"), "build/clang/libscpp_runtime.a", "-o", root / "run"],
                           cwd=repo, check=True)
            subprocess.run([root / "run"], check=True)

    compile_source(main)
    for write in ('$p->functions["x"]=(uint32)2;', '$p->imports[]=$v[0];', '$p->imports=$v;'):
        compile_source(main.replace("clean($v);", write+" clean($v);"), "Cannot modify readonly property")
    for default, error in [("", "Readonly property requires"), ("=0", "Cannot modify readonly property")]:
        compile_source('class Late {public readonly int $n'+default+';public function complete():void {$this->n=1;}}\n'+main, error)
    compile_source(main)
    measure(out, root)
print("Interface identity, relinking, import positions, readonly publication and recovery passed.")

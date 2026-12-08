"""Temporary C++ layout experiment. Run --bench only on dev002."""
from pathlib import Path
import os
import re
import statistics
import subprocess
import sys
import tempfile

here = Path(__file__).resolve().parent
repo = here.parents[4]
abstract = (repo / "compiler/03_parse/structures/abstract.php").read_text()
api = re.findall(r"^(?:enum (?:import_kind|declaration_duplicate_category):|interface ast_declaration_interface \{).*?^}", abstract, re.M | re.S)
assert len(api) == 3


def build(root, sparse, flagged):
    app, out = root / "app", root / "out"
    app.mkdir(parents=True)
    (app / "module.json").write_text('{"name":"Probe","dependencies":{"runtime":{"modules":["numeric"]}}}')
    (app / "api.phs").write_text("\n".join(api))
    node = (here / "node.phs").read_text()
    if sparse:
        node = re.sub(r" private weak<.*?next;\n", "", node)
        node, count = re.subn(r"(function (?:duplicate_element|link_duplicate|clear_duplicate)\(.*?\{).*?}",
                              r'\1throw new Exception("scope required");}', node)
        assert count == 3
    (app / "node.phs").write_text(node)
    (app / "main.phs").write_text("return relink();")
    source = (here / "relink.phs").read_text()
    source = source.replace("$single = new Session();", """
    $invalidSingle = new Session();
    $invalidSingle->files[] = new FileGeneration(false,true);
    try { $entry->publish($invalidSingle); return 34; } catch (Exception $error) {}
    if (measureResolve($entry) !== 2 || measureChain($entry) !== 2 ||
        lock($entry->head) !== $head || $entry->status !== "none") { return 35; }
    $single = new Session();
""").replace("$none = new Session();", """
    try { $entry->publish($bad); return 36; } catch (Exception $error) {}
    if (measureResolve($entry) !== 1 || measureChain($entry) !== 1 ||
        lock($entry->head) !== $second || $entry->status !== "changed") { return 37; }
    $none = new Session();
""").replace("$fresh = lock", "if (measureResolve($entry) !== 2 || measureChain($entry) !== 2) { return 38; }\n $fresh = lock")
    modules = (repo / "compiler-scpp/01_prepare_inputs/modules.phs").read_text()
    status = re.search(r"enum change_status: int \{[^}]+}", modules)[0]
    flag = "public bool $ambiguous = false;" if flagged else ""
    source += "\n" + status + """
final class Symbol {
    public change_status $status = change_status::removed;
    """ + flag + """
    public weak<ast_declaration_interface> $head;
}
"""
    if flagged:
        source = source.replace("class Entry {", "class Entry {\n" + flag)
        # Each validated file contributes exactly one declaration for this symbol.
        source = source.replace("$this->status = $tail", "$this->ambiguous = count($candidate->files) > 1;\n $this->status = $tail")
        source = source.replace("return $node->duplicate_element() === null ? 1 : 2;",
                                "return $entry->ambiguous ? 2 : 1;")
        source = source.replace("if ($entry->status !== \"removed\"", "if ($entry->ambiguous || $entry->status !== \"removed\"")
    (app / "relink.phs").write_text(source)
    subprocess.run(["php", "compiler/main.php", "project", app, "build/clang/native-layout/facts.json",
                    out, "--force"], cwd=repo, check=True, stdout=subprocess.DEVNULL)
    unit = out / "units/Probe/relink.cpp"
    text = unit.read_text()
    links = (here / "links.inc").read_text()
    for token, method in [("NEXT_SLOT", "duplicate_element"), ("LINK_SLOT", "link_duplicate")]:
        links = links.replace(token, re.search(r"scpp_slot_" + method + r"_\w+", text)[0])
    bench = (here / "lookup.inc").read_text().replace("PROJECT_NODE", re.search(r"scpp_adapter_shared_view\w+(?=\(var_main\))", text)[0])
    # Route the existing assertions and publication through the same scope as the benchmark.
    text, reads = re.subn(r"\(\[&\]\(\) -> owner_ast_declaration_interface \{ auto receiver_owner = (var_\w+); [^{}]*?scpp_slot_duplicate_element_\w+\(\); \}\(\)\)",
        lambda m: ("scpp_self." if m[1] == "var_cursor" else "var_entry->") + "scope.next(" + m[1] + ")", text)
    assert reads == source.count("->duplicate_element()")
    text, clears = re.subn(r"\{ auto receiver_owner = var_cursor; [^{}]*scpp_virtual_clear_duplicate\(\); }",
                           "scpp_self.scope.clear(var_cursor);", text)
    text, writes = re.subn(r"\{ auto receiver_owner = var_tail; [^{}]*?::require\((var_\w+)\); [^{}]*scpp_slot_link_duplicate_[^{}]*}",
                           r"scpp_self.scope.link(var_tail, \1);", text)
    assert clears == writes == 1
    text = text.replace("namespace scpp_records {\nstruct Entry {", links + "\nnamespace scpp_records {\nstruct Entry {\n Links scope;", 1)
    marker = "::scpp::int64 relink_()\n{"
    assert marker in text
    text = text.replace(marker, bench + "\n" + marker + '\n if (auto p = std::getenv("PROBE_PERCENT")) return benchmark(std::atoi(p));')
    headers = "algorithm cstdio cstdlib ctime malloc.h numeric random unordered_map vector".split()
    unit.write_text("".join(f"#include <{h}>\n" for h in headers) + text)
    exe = root / "run"
    subprocess.run(["clang++", "-O2", "-std=c++23", "-stdlib=libc++", f"-DSPARSE={int(sparse)}", f"-DFLAG={int(flagged)}",
                    "-Iruntime/generated/public", *out.rglob("*.cpp"), "build/clang/libscpp_runtime.a",
                    "-o", exe], cwd=repo, check=True)
    subprocess.run([exe], check=True)
    return exe


with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    os.environ.pop("PROBE_PERCENT", None)
    subprocess.run(["php", here / "oracle.php", root / "oracle"], cwd=repo, check=True)
    programs = {name: build(root/name, name != "weak", name == "flag") for name in ("weak", "sparse", "flag")}
    print("All three relinking variants passed.", flush=True)
    if "--bench" in sys.argv:
        print("heads percent variant entry status node scope cleared_buckets heap_B/decl median_cpu_ns/lookup min max")
        for n, pct in [(size, rate) for size in (1000, 100000) for rate in (0, 1, 10, 100)]:
            if n == 1000:
                os.environ["SMALL_SCOPE"] = "1"
            else:
                os.environ.pop("SMALL_SCOPE", None)
            results = {name: [] for name in programs}
            for trial in range(9):
                names = list(programs)
                offset = trial % len(names)
                for name in names[offset:] + names[:offset]:
                    line = subprocess.check_output([programs[name]], env=dict(os.environ, PROBE_PERCENT=str(pct)), text=True)
                    results[name].append(list(map(float, line.split())))
            for name, runs in results.items():
                times = [r[-1] for r in runs]
                print(n, pct, name, *map(statistics.median, zip(*runs)), min(times), max(times), flush=True)

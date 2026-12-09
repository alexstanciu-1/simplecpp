"""Compile the native scope with the ported interface and a minimal AST fixture."""
from pathlib import Path
import re
import subprocess
import tempfile

here = Path(__file__).resolve().parent
repo = here.parents[4]
src = repo / "compiler-scpp"
with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    app, out = root / "app", root / "out"
    app.mkdir()
    (app / "module.json").write_text('{"name":"Probe","dependencies":{"runtime":{"modules":["numeric"]}}}')
    abstract = (src / "03_parse/structures/abstract.phs").read_text()
    api = re.findall(r"^(?:enum declaration_duplicate_category:|interface ast_declaration_interface \{).*?^}",
                     abstract, re.M | re.S)
    assert len(api) == 2
    api.append("interface ast_take_output {} interface ast_file_declaration extends ast_declaration_interface {} "
               "interface reference_call_node {}")
    api.append(re.search(r"enum change_status: int \{[^}]+}", (src / "01_prepare_inputs/modules.phs").read_text())[0])
    api.extend(re.findall(r"^interface (?:prepared_name_target|indirect_name_target|name_binding)\b.*?^}", abstract, re.M | re.S))
    constants = (src / "03_parse/structures/constants.phs").read_text()
    api.append(constants[constants.index("final class php_source_path "):constants.index("/** Published integer")])
    api.append("class ast_literal_declaration extends Node implements name_binding {}")
    names = (src / "03_parse/structures/common.phs").read_text()
    api.append(re.search(r"^class ast_name_expression .*?^}", names, re.M | re.S)[0])
    guard = (src / "03_parse/structures/object_access.phs").read_text()
    api.append("class ast_object_access_expression extends ast_expression implements indirect_name_target {"
               "public ast_expression $operand; public bool $used_as_guard = false;"
               "public function __construct(set:$operand) {}\n"
               + re.search(r"public override function bound_name.*?^\t}", guard, re.M | re.S)[0] + "}")
    api.append((here / "name_targets.inc").read_text())
    for path, declaration in [
        ("compiler/dependencies.phs", "interface reference_call_target"),
        ("compiler/dependencies.phs", "interface reference_callable_site"),
        ("compiler/dependencies.phs", "interface prepared_call_target"),
        ("compiler/dependencies.phs", "interface named_callable_target"),
        ("03_parse/structures/functions.phs", "interface callable_signature"),
        ("03_parse/structures/functions.phs", "final class ast_callable_reference"),
        ("04_analyze/prepare/called_methods.phs", "final class called_method_instance"),
    ]:
        api.append(re.search(rf"^{declaration}\b.*?^}}", (src / path).read_text(), re.M | re.S)[0])
    api.append(re.search(r"^abstract class ast_invocation_expression\b.*?^}", abstract, re.M | re.S)[0])
    # Exercise the actual binding fields and methods independently of the unported call parser.
    functions = (src / "03_parse/structures/functions.phs").read_text()
    call = re.search(r"^class ast_call_expression\b.*?^}", functions, re.M | re.S)[0]
    methods = ["direct_signature", "bind_target", "function_def", "runtime_binding", "settle_runtime",
               "reset_preparation", "blocking_producer", "settle_blocking_wait", "settle_function", "implementation", "constructed_record"]
    body = [line for line in call.splitlines() if line.endswith(";") and re.match(r"\s*(?:public|private).*?\$"
            r"(?:arguments|function_symbol|runtime_target|conversions|ancestor_dispatch|interface_dispatch|"
            r"cardinality|mt_operation|segment_borrow|suspending_operands)\b", line)]
    body.extend(re.search(r"^\s*(?:public|private) (?:(?:override|static) )?function " + method + r"\(.*?^\t}", call, re.M | re.S)[0]
                for method in methods)
    api.append("class ast_call_expression extends ast_invocation_expression implements prepared_call_target {"
               + "\n".join(body) + "\npublic function __construct() { parent::__construct(0, 0, []); } }")
    decl = functions.split('class ast_function_declaration extends', 1)[1]
    backlink = re.search(r'^\tpublic private\(set\) weak<called_method_instance> \$instance;', decl, re.M)[0]
    bind = re.search(r'^\tpublic function bind_instance\(.*?^\t}', decl, re.M | re.S)[0]
    fixture = (here / "callable_targets.inc").read_text()
    api.append(fixture.replace("implements callable_signature {", "implements callable_signature {\n" + backlink + "\n" + bind, 1))
    (app / "conversion.phs").write_bytes((src / "types/conversion.phs").read_bytes())
    (app / "api.phs").write_text("namespace scpp\\compiler {\n" + "\n".join(api) + "\nclass ast_record_declaration extends Node {}\n}")
    (app / "structures.phs").write_bytes((src / "03_parse/collect/structures.phs").read_bytes())
    # Exclude only the unported PHP signatures for ordering and partial/reference publication.
    collection = (src / "03_parse/collect/scope.phs").read_text()
    collection, count = re.subn(r"^\t###:migration_stub:.*?^\t}", "", collection, flags=re.M | re.S)
    assert count == 4
    (app / "scope.phs").write_text(collection)
    (app / "main.phs").write_bytes((here / "native.phs").read_bytes())
    subprocess.run(["php","compiler/main.php","project",app,"build/clang/native-layout/facts.json",out,"--force"],
                   cwd=repo, check=True, stdout=subprocess.DEVNULL)
    subprocess.run(["clang++","-O2","-std=c++23","-stdlib=libc++","-Iruntime/generated/public",
                    *out.rglob("*.cpp"),"build/clang/libscpp_runtime.a","-o",root/"run"],cwd=repo,check=True)
    subprocess.run(["/usr/bin/time", "-f", "Native %U user %S sys %M KiB peak", root/"run"], check=True)
print("Native scope publication passed.")

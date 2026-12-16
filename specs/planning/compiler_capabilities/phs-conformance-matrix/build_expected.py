"""Generate expectations exclusively from contract-rules and the rules below."""
import csv
import hashlib
from itertools import product
from pathlib import Path

HERE = Path(__file__).resolve().parent
STAGES = dict(zip("GPSALE", ("00-generation", "01-parse", "02-symbols", "03-preparation", "04-lowering", "05-emission")))
SCALAR = "specs/compiler_scalars_v0_2.md"
NUMERIC = {"int64", "uint8", "float64"}
INTEGER = NUMERIC - {"float64"}
TYPES = {
    "int64": ("int", "10"), "uint8": ("byte", "(byte) 2"),
    "float64": ("float", "2.5"), "bool": ("bool", "true"),
    "string": ("string", '"12"'), "null": ("null", "null"),
}
OPS = {
    "add": ("+", "O01"), "subtract": ("-", "O01"), "multiply": ("*", "O01"), "divide": ("/", "O01"),
    "remainder": ("%", "O02"), "power": ("**", "O02"), "bit_and": ("&", "O03"), "bit_or": ("|", "O03"),
    "bit_xor": ("^", "O03"), "shift_left": ("<<", "O03"), "shift_right": (">>", "O03"),
    "equal": ("==", "O05"), "not_equal": ("!=", "O05"), "less": ("<", "O05"),
    "less_equal": ("<=", "O05"), "greater": (">", "O05"), "greater_equal": (">=", "O05"),
    "identical": ("===", "O06"), "not_identical": ("!==", "O06"), "compare": ("<=>", "O06"),
    "logical_and": ("&&", "O07"), "logical_or": ("||", "O07"), "logical_xor": ("xor", "O07"),
    "concatenate": (".", "O09"),
}
CASE_COLUMNS = ("case_id", "capability", "kind", "profile", "left", "operation", "right", "context",
                "expected_stage", "expected_type", "expected_execution", "expected_left_conversion",
                "expected_right_conversion", "expected_write_back", "expected_obligation",
                "inspect", "contract", "source")


def table(filename, fields, records):
    with (HERE / filename).open("w", newline="") as output:
        writer = csv.DictWriter(output, fieldnames=fields, delimiter="\t", lineterminator="\n")
        writer.writeheader()
        writer.writerows(records)


def seeds():
    group = None
    for line in (HERE / "capability-seed.tsv").read_text().splitlines():
        if line.startswith("@"):
            group = line[1:]
        else:
            cap, stages, title, variants = line.split("\t")
            yield dict(capability=cap, group=group, stages=stages, title=title, partitions=variants)


def promoted(left, right):
    if left == right:
        return left
    if "float64" in (left, right):
        return "float64"
    return "int64"


def binary(operation, left, right):
    pair = {left, right}
    if operation in {"add", "subtract", "multiply", "divide"}:
        ok = pair <= NUMERIC
        result = promoted(left, right)
        return ok, result, result, "selected numeric domain and checked zero for divide"
    if operation == "remainder" and "float64" in pair:
        return pair <= NUMERIC, "float64", "float64", "truncating remainder, check either sign of zero"
    if operation in {"remainder", "bit_and", "bit_or", "bit_xor"}:
        ok = pair <= INTEGER
        result = promoted(left, right)
        return ok, result, result, "integer domain with zero check for remainder"
    if operation in {"shift_left", "shift_right"}:
        return pair <= INTEGER, left, left, "preserve left width and check count against that width"
    if operation == "power":
        if "float64" in pair:
            return pair <= NUMERIC, "float64", "float64", "retain integer exponents and reject zero to negative powers"
        return pair <= INTEGER, "int64", "int64", "check exponent domain and overflow"
    if operation in {"equal", "not_equal", "less", "less_equal", "greater", "greater_equal", "compare"}:
        equality = operation in {"equal", "not_equal"}
        ok = pair <= NUMERIC or pair == {"string"} or (equality and pair in ({"bool"}, {"null"}))
        execution = promoted(left, right) if pair <= NUMERIC else left
        return ok, "int64" if operation == "compare" else "bool", execution, "compare in selected domain with IEEE or bytewise rules"
    if operation in {"identical", "not_identical"}:
        return True, "bool", "", "retain evaluation and compare canonical identity without numeric promotion"
    if operation in {"logical_and", "logical_or", "logical_xor"}:
        return "null" not in pair, "bool", "", "apply truthiness and skip RHS only for lazy AND or OR"
    if operation == "concatenate":
        return pair == {"string"}, "string", "string", "concatenate exact bytes"
    raise ValueError(operation)


def operand_conversions(operation, left, right, execution):
    if not execution or {left, right} - NUMERIC:
        return {}, "identity"
    if operation in {"shift_left", "shift_right"}:
        # Count remains in its checked source domain.
        return dict(expected_left_conversion="identity", expected_right_conversion="identity"), "identity"
    def select(source):
        if source == execution:
            return "identity"
        if execution == "float64":
            return "numeric_floating"
        return "integer_widen"
    write_back = "integer_checked" if left == "uint8" and execution == "int64" else "identity"
    exponent = operation == "power" and execution == "float64"
    return dict(expected_left_conversion=select(left), expected_right_conversion="identity" if exponent else select(right)), write_back


def case(case_id, capability, kind, expected_stage, source, **fields):
    row = dict.fromkeys(CASE_COLUMNS, "")
    row.update(case_id=case_id, capability=capability, kind=kind, profile="base",
               expected_stage=expected_stage, source=source)
    row.update(fields)
    return row


def scalar_cases():
    for (operation, (symbol, cap)), left, right in product(OPS.items(), TYPES, TYPES):
        ok, result, execution, obligation = binary(operation, left, right)
        lt, lhs = TYPES[left]
        rt, rhs = TYPES[right]
        yield case(f"BIN.{operation}.{left}.{right}", cap, "binary", "admit" if ok else "reject-prepare",
                   f"$a {lt} = {lhs}; $b {rt} = {rhs}; echo ($a {symbol} $b);",
                   left=left, operation=operation, right=right,
                   expected_type=result if ok else "", expected_execution=execution if ok else "",
                   expected_obligation=obligation if ok else "reject operand pair before lowering",
                   inspect="echo", contract=SCALAR, **(operand_conversions(operation,left,right,execution)[0] if ok else {}))
    for (spelling, name), typ in product((("+", "plus"), ("-", "minus"), ("~", "bit_not"), ("!", "logical_not")), TYPES):
        ok = typ in (NUMERIC if spelling in "+-" else INTEGER if spelling == "~" else set(TYPES) - {"null"})
        type_name, literal = TYPES[typ]
        yield case(f"UN.{name}.{typ}", "O07" if spelling == "!" else "O04", "unary",
                   "admit" if ok else "reject-prepare", f"$a {type_name} = {literal}; echo ({spelling}$a);",
                   left=typ, operation=name, expected_type=("bool" if spelling == "!" else typ) if ok else "",
                   expected_obligation="one evaluation and declared result representation", inspect="echo", contract=SCALAR)
    # Add, subtract, multiply, divide, remainder, three bitwise operations, two shifts, power, concat.
    operators = [(name,OPS[name]) for name in (
        "add","subtract","multiply","divide","remainder","power","bit_and","bit_or","bit_xor","shift_left","shift_right","concatenate")]
    for (operation, (symbol, _)), left, right in product(operators, TYPES, TYPES):
        ok, _, execution, _ = binary(operation, left, right)
        if left in INTEGER and right == "float64":
            ok = False
        conversions, write_back = operand_conversions(operation,left,right,execution)
        lhs_type, lhs_literal = TYPES[left]
        rhs_type, rhs_literal = TYPES[right]
        yield case(f"CMP.{operation}.{left}.{right}", "O10", "compound", "admit" if ok else "reject-prepare",
                   f"$a {lhs_type} = {lhs_literal}; $b {rhs_type} = {rhs_literal}; $a {symbol}= $b;",
                   left=left, operation=operation, right=right, expected_execution=execution if ok else "",
                   expected_obligation="snapshot old destination before RHS and check result write-back before the store",
                   inspect="compound", contract=SCALAR, expected_write_back=write_back if ok else "",
                   **(conversions if ok else {}))
    for typ, op, position, context in product(TYPES, ("++", "--"), ("prefix","postfix"), ("discarded", "whole-RHS")):
        type_name, literal = TYPES[typ]
        ok = typ in NUMERIC if context == "discarded" else typ == "int64"
        expression = op+"$a" if position == "prefix" else "$a"+op
        statement = expression if context == "discarded" else "$capture = " + expression
        yield case(f"UPD.{typ}.{op}.{position}.{context}", "O10", "update", "admit" if ok else "reject-prepare",
                   f"$a {type_name} = {literal}; {statement};", left=typ, operation=op, context=f"{position}/{context}",
                   expected_obligation="exact destination type, one update, prefix new value or postfix old value when used",
                   contract=SCALAR)
    for source, target, context in product(TYPES, TYPES, ("cast", "typed-local", "argument", "default", "return", "assignment", "reference")):
        source_name, value = TYPES[source]
        target_name, initial = TYPES[target]
        identity = source == target
        numeric = {source,target} <= NUMERIC | {"bool"}
        format_text = source in NUMERIC | {"bool"} and target == "string" and context == "cast"
        parse_text = source == "string" and target == "int64" and context in {"cast","typed-local"}
        ok = identity or (context not in {"assignment","reference"} and (numeric or format_text or parse_text))
        decl = f"$v {source_name} = {value}; "
        inspect = ""
        if context == "cast":
            decl += f"echo ({target_name}) $v;"
            inspect = "echo"
        elif context == "typed-local":
            decl += f"$out {target_name} = $v;"
        elif context == "argument":
            decl += f"function consume_value({target_name} $x): void {{}} consume_value($v);"
        elif context == "default":
            # Byte has no dedicated literal. Its representative above is an explicit cast,
            # outside the parameter-default grammar. Test an equivalent optional case separately.
            if source == "uint8":
                yield case(f"CONV.{context}.{source}.{target}", "C01", "conversion", "grammar-limited", "",
                           left=source, right=target, context=context, contract=SCALAR,
                           expected_obligation="no direct byte literal and cast expressions outside literal-default grammar; test typed byte admission with another context")
                continue
            decl = f"function consume_value({target_name} $x = {value}): void {{}} consume_value();"
        elif context == "return":
            decl += f"function make(): {target_name} {{ $input {source_name} = {value}; return $input; }} make();"
        elif context == "assignment":
            decl += f"$target {target_name} = {initial}; $target = $v;"
        elif context == "reference":
            decl += f"function consume_value({target_name} &$x): void {{}} consume_value($v);"
        yield case(f"CONV.{context}.{source}.{target}", "C03" if format_text or parse_text else "C02" if numeric else "C01",
                   "conversion", "admit" if ok else "reject-prepare", decl, left=source, right=target, context=context,
                   expected_type=target if ok and inspect else "", inspect=inspect, contract=SCALAR,
                   expected_obligation="apply only the conversion admitted in the written context")
    for typ in TYPES:
        value = TYPES[typ][1]
        yield case(f"INFER.{typ}", "S01", "inference", "admit" if typ != "null" else "reject-prepare",
                   f"$a = {value}; echo $a;", left=typ, context="first-write inference",
                   expected_type=typ if typ != "null" else "", inspect="echo", contract=SCALAR,
                   expected_obligation="keep initializer identity and reject bare null inference")


def explicit_cases():
    fields = ("case_id","capability","expected_stage","contract","expected_obligation","source")
    with (HERE / "contract-witnesses.psv").open() as source:
        for record in csv.DictReader(source, fieldnames=fields, delimiter="§"):
            if None in record or None in record.values():
                raise ValueError(record)
            yield case(kind="witness", **record)


def contract_path(path):
    return path if path.startswith(("compiler/", "tools/", "specs/")) else "specs/" + path


def main():
    rules = {}
    for line in (HERE / "contract-rules.psv").read_text().splitlines():
        cap, contract, *expectations = line.split("|")
        rules[cap] = (contract, dict(zip(STAGES, expectations, strict=True)))
    catalog = list(seeds())
    assert len({c["capability"] for c in catalog}) == 87 == len(rules)
    table("capabilities.tsv", ("capability","group","title","stages","partitions","contract"),
          [dict(**entry, contract=contract_path(rules[entry["capability"]][0])) for entry in catalog])
    for stage, name in STAGES.items():
        rows = []
        for entry in catalog:
            cap = entry["capability"]
            contract, expectations = rules[cap]
            note = expectations[stage].strip()
            applicable = stage in entry["stages"]
            assert (note not in {"", "—"}) == applicable, (cap, stage, note)
            targets = ("C++","LLVM") if stage == "E" and applicable else ("shared",)
            for backend in targets:
                rows.append(dict(capability=cap, group=entry["group"], rule=entry["title"], backend=backend,
                                 expected="required" if applicable else "inapplicable",
                                 expected_behavior=note if applicable else "No decision owned by this stage for this rule.",
                                 partitions=entry["partitions"], contract=contract_path(contract)))
        table(name + "-expected.tsv", ("capability","group","rule","backend","expected","expected_behavior","partitions","contract"), rows)
    cases = [*scalar_cases(),*explicit_cases()]
    assert len({w["case_id"] for w in cases}) == len(cases)
    assert all(w["capability"] in rules for w in cases)
    table("cases-expected.tsv", CASE_COLUMNS, cases)
    paths = sorted(HERE.glob("*-expected.tsv")) + [HERE/"capabilities.tsv"]
    (HERE/"expected.sha256").write_text("".join(f"{hashlib.sha256(path.read_bytes()).hexdigest()}  {path.name}\n" for path in paths))


if __name__ == "__main__":
    main()

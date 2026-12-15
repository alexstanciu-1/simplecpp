"""Join independent expected cases, source routes and bounded compiler observations."""
from collections import Counter, defaultdict
import csv
import hashlib
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
EVIDENCE = HERE / "evidence"
STAGES = ("00-generation", "01-parse", "02-symbols", "03-preparation", "04-lowering", "05-emission")
PHASES = ("parse", "symbols", "prepare", "lower", "cpp", "llvm")
SOURCE_ROUTES = {
    "01-parse": {
        "T": "compiler/03_parse/structures/types.php", "O": "compiler/03_parse/parser.php",
        "C": "compiler/03_parse/structures/expressions.php", "S": "compiler/03_parse/parser.php",
        "K": "compiler/03_parse/structures/collections.php", "F": "compiler/03_parse/structures/functions.php",
        "B": "compiler/03_parse/parser.php", "D": "compiler/03_parse/structs.php",
        "D01": "compiler/03_parse/namespaces.php", "D02": "compiler/03_parse/collect/scope.php",
        "D11": "compiler/01_prepare_inputs/expression_provider.php",
        "K13": "compiler/03_parse/interpolation.php", "K15": "compiler/03_parse/structures/selector.php",
    },
    "02-symbols": {"all": "compiler/compiler/symbols.php", "D01":"compiler/04_analyze/prepare/imports.php",
                   "D05":"compiler/compiler/traits.php", "D06":"compiler/compiler/traits.php",
                   "D07":"compiler/04_analyze/prepare/methods.php", "D08":"compiler/compiler/traits.php"},
}
GROUPED_FIXTURES = {
    "floating_boolean": ("O01","O07","C02","C04","F07"),
    "integer_control": ("T04","O03","O04","B02","B03"),
    "integer_enums": ("T08","B02","D12"),
    "null_presence": ("T10","O05","O08","K05","C05"),
    "scalar_local_writes": ("S01","O10","C01","C02","C04","F05"),
    "scalar_payload_enums": ("T08","B02","D12"),
    "void_never": ("T06","F07","B04","B08"),
}
REPRESENTATIVE = {
    "S03.float-field-default": "S03",
    "C06.boxed-default": "C06",
    "D06.trait-alias": "D06",
    "S05.copy-record": "S05",
}
SYNONYMS = {"bool_t": "bool", "null_t": "null", "positive": "plus", "negative": "minus"}
GAP_PATHS = {"O10.index-float-compound", "O10.index-float-update"}


def load(name):
    with (HERE/name).open() as source:
        return list(csv.DictReader(source, delimiter="\t"))


def write(name, fields, records):
    with (HERE/name).open("w", newline="") as output:
        writer = csv.DictWriter(output, fieldnames=fields, delimiter="\t", lineterminator="\n")
        writer.writeheader()
        writer.writerows(records)


def verified_expectations():
    for line in (HERE/"expected.sha256").read_text().splitlines():
        digest, name = line.split("  ", 1)
        if hashlib.sha256((HERE/name).read_bytes()).hexdigest() != digest:
            raise ValueError(f"Expected artifact changed: {name}")


def observations():
    result = {}
    for filename in ("focused.jsonl", "runtime-frontends.jsonl", "dev002-full.jsonl"):
        path = EVIDENCE/filename
        if not path.exists():
            continue
        for line in path.read_text().splitlines():
            row = json.loads(line)
            row["source_log"] = f"evidence/{filename}"
            result[row["case_id"]] = row
    return result


def normalized(value):
    return SYNONYMS.get(value, value)


def compare(case, obs, runtime_proven):
    expectation = case["expected_stage"]
    if expectation == "policy-open":
        return "policy-open" if obs else "policy-open/unobserved"
    if expectation in ("contract-only", "grammar-limited"):
        return expectation
    if not obs:
        return "unverified"
    if expectation.startswith("reject-"):
        phase = {"symbol": "symbols"}.get(expectation[7:], expectation[7:])
        return "expected-rejection" if obs.get(phase) == "diagnostic" else "unexpected-rejection-stage"
    if any(obs.get(phase) != "ok" for phase in ("parse", "symbols", "prepare", "lower")):
        return "unexpected-rejection-stage"
    if case["kind"] in {"binary","unary","compound"}:
        if normalized((obs.get("parsed_facts") or {}).get("op")) != case["operation"]:
            return "unexpected-operator"
    for fact in ("type", "execution", "left_conversion", "right_conversion", "write_back"):
        if (expected := case["expected_" + fact]) and normalized((obs.get("prepared_facts") or {}).get(fact)) != expected:
            return f"unexpected-{fact}"
    if any(obs.get(backend) != "emitted" for backend in ("cpp", "llvm")):
        return "backend-unverified" if any(obs.get(backend) == "unmeasured" for backend in ("cpp", "llvm")) else "unexpected-emission"
    if expectation == "runtime":
        return "runtime-witness" if case["case_id"] in runtime_proven else "emitted-runtime-unverified"
    return "admission-and-emission-match"


def assigned_path(capability, stage, backend, route):
    if stage == "00-generation":
        return route["generation"]
    if stage in SOURCE_ROUTES:
        choices = SOURCE_ROUTES[stage]
        return choices.get(capability, choices.get(capability[0], choices.get("all")))
    if stage == "03-preparation":
        return route["preparation"]
    if stage == "04-lowering":
        return route["lowering"]
    return "compiler/05_backend/" + ("emit_cpp" if backend == "C++" else "emit_llvm") + "/unit.php"


def test_passes(stem):
    p = EVIDENCE / f"{stem}.log.time"
    return p.exists() and p.read_text().strip().endswith("exit=0")


def phase_for(stage, backend):
    return {"01-parse":"parse", "02-symbols":"symbols", "03-preparation":"prepare",
            "04-lowering":"lower", "05-emission":"cpp" if backend == "C++" else "llvm"}.get(stage)


def main():
    verified_expectations()
    routes = {}
    with (HERE/"source-routes.psv").open() as src:
        names = ("capability","generation","preparation","lowering","linked_fixture","trace")
        routes = {route["capability"]: route for route in csv.DictReader(src, fieldnames=names, delimiter="|")}
    compiler_obs = observations()
    runtime_proven = REPRESENTATIVE if all(test_passes("representative-"+b) for b in ("cpp","llvm")) else {}
    runtime_fixtures = defaultdict(list)
    for fixture, capabilities in GROUPED_FIXTURES.items():
        if test_passes("native-"+fixture):
            for capability in capabilities:
                runtime_fixtures[capability].append("evidence/native-" + fixture + ".log.time")
    for capability in runtime_proven.values():
        runtime_fixtures[capability] += [f"evidence/representative-{b}.log" for b in ("cpp","llvm")]

    by_capability = defaultdict(list)
    case_summaries = []
    statuses = Counter()
    for case in load("cases-expected.tsv"):
        case_id = case["case_id"]
        observed = compiler_obs.get(case_id, {})
        verdict = compare(case, observed, runtime_proven)
        statuses[verdict] += 1
        by_capability[case["capability"]].append((case, observed, verdict))
        facts = observed.get("prepared_facts") or {}
        case_summaries.append(dict(
            case_id=case_id, capability=case["capability"], expected=case["expected_stage"],
            expected_type=case["expected_type"], expected_execution=case["expected_execution"],
            verdict=verdict, **{phase:observed.get(phase, "") for phase in PHASES},
            expected_conversions="/".join(case[k] for k in ("expected_left_conversion","expected_right_conversion","expected_write_back") if case[k]),
            actual_type=facts.get("type",""), actual_execution=facts.get("execution",""),
            actual_conversions="/".join(facts[k] for k in ("left_conversion","right_conversion","write_back","conversion") if k in facts),
            message=" | ".join(observed[k] for k in ("message","cpp_message","llvm_message") if k in observed),
            evidence=observed.get("source_log","") + ("; evidence/representative-native.phs and both representative logs" if case_id in runtime_proven else ""),
        ))
    fields = ("case_id","capability","expected","expected_type","expected_execution","verdict",*PHASES,
              "expected_conversions","actual_type","actual_execution","actual_conversions","message","evidence")
    write("cases-comparison.tsv", fields, case_summaries)

    generation_witnesses = {"T02","T08","T09"} if (EVIDENCE/"generation.log").exists() and '"status":"verified"' in (EVIDENCE/"generation.log").read_text() else set()
    stage_counts = {}
    observed_capabilities = set()
    for stage in STAGES:
        compiled_rows = []
        counts = Counter()
        for row in load(stage+"-expected.tsv"):
            cap = row["capability"]
            route = routes[cap]
            backend = row["backend"]
            phase = phase_for(stage, backend)
            hits = [(case, obs, verdict) for case, obs, verdict in by_capability[cap] if phase in obs]
            ids = [case["case_id"] for case, _, _ in hits]
            for _, _, verdict in hits:
                if verdict != "unverified":
                    observed_capabilities.add(cap)
            outcome = Counter(observation[phase] for _, observation, _ in hits)
            filepath = assigned_path(cap, stage, backend, route)
            if row["expected"] == "inapplicable":
                status = "inapplicable"
                filepath = ""
                hits, ids, outcome = [], [], {}
            elif stage == "00-generation" and cap in generation_witnesses:
                status = "focused generation check"
            elif not hits:
                status = "source-traced / execution unverified"
            elif any(case["case_id"] in GAP_PATHS for case, _, _ in hits):
                status = "focused observations + open policy"
            else:
                status = "focused observations"
            counts[status] += 1
            compiled_rows.append(dict(**row, status=status, observed_outcomes=json.dumps(outcome, sort_keys=True),
                                      observed_cases=", ".join(ids), compiler_route=filepath,
                                      route_note=route["trace"] if filepath else "",
                                      linked_fixture=route["linked_fixture"] if filepath else "",
                                      executed_related_fixtures=", ".join(runtime_fixtures[cap]) if stage == "05-emission" and filepath else "",
                                      evidence="cases-comparison.tsv" if ids else "evidence/generation.log" if status == "focused generation check" else ""))
        additional = ("status","observed_outcomes","observed_cases","compiler_route","route_note","linked_fixture",
                      "executed_related_fixtures","evidence")
        write(stage+".tsv", [k for k in compiled_rows[0] if k not in additional]+list(additional), compiled_rows)
        stage_counts[stage] = counts
    results = dict(cases=len(case_summaries), measured_cases=len(compiler_obs), capabilities_with_source_probe=len(observed_capabilities),
                   case_status=statuses, stage_status=stage_counts,
                   stages_measured={phase:sum(phase in obs for obs in compiler_obs.values()) for phase in PHASES},
                   phases_succeeded={phase:sum(obs.get(phase) in ("ok","emitted") for obs in compiler_obs.values()) for phase in PHASES},
                   grouped_runtime_pass=[f for f in GROUPED_FIXTURES if test_passes("native-"+f)],
                   representative_runtime=len(runtime_proven))
    (HERE/"summary-counts.json").write_text(json.dumps(results, indent=2, sort_keys=True)+"\n")
    print(json.dumps(results, indent=2, sort_keys=True))


if __name__ == "__main__":
    main()

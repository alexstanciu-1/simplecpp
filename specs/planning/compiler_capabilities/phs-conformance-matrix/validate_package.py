"""Cross-check matrix coverage, expected digests, references and evidence uniqueness."""
import csv
import json
from pathlib import Path
import re
import sys
from build_comparison import verified_expectations

HERE = Path(__file__).resolve().parent
REPO = Path(sys.argv[1]).resolve()

def rows(name):
    with (HERE/name).open() as source:
        values = list(csv.DictReader(source, delimiter="\t"))
    assert not any(None in row or None in row.values() for row in values), name
    return values

verified_expectations()
capabilities = rows("capabilities.tsv")
ids = {r["capability"] for r in capabilities}
assert len(capabilities) == len(ids) == 87
counts = dict()
for stage, count in zip(("00-generation","01-parse","02-symbols","03-preparation","04-lowering","05-emission"), (66,83,53,87,84,168), strict=True):
    expected = rows(stage+"-expected.tsv")
    comparison = rows(stage+".tsv")
    assert len(expected) == len(comparison)
    assert all(all(c[k] == value for k,value in e.items()) for e,c in zip(expected,comparison,strict=True))
    assert {r["capability"] for r in expected} == ids
    assert sum(r["expected"]=="required" for r in expected) == count
    for row in comparison:
        if row["compiler_route"] and row["compiler_route"] != "—":
            assert (REPO/row["compiler_route"]).is_file(), row
        if row["linked_fixture"] and row["linked_fixture"] != "—":
            assert (REPO/row["linked_fixture"]).is_file(), row
    counts[stage] = count
cases = rows("cases-expected.tsv")
comparison = rows("cases-comparison.tsv")
assert len(cases) == len(comparison) == len({r["case_id"] for r in cases}) == 1733
assert {r["capability"] for r in cases} == ids
for expect, actual in zip(cases, comparison, strict=True):
    assert expect["case_id"] == actual["case_id"]
    assert expect["expected_stage"] == actual["expected"]
    assert expect["expected_type"] == actual["expected_type"]
    assert expect["capability"] == actual["capability"]
for row in [*cases,*capabilities,*rows("profiles.tsv")]:
    reference = row["contract"]
    filename, _, anchor = reference.partition("#")
    assert (REPO/filename).is_file(), reference
    if anchor:
        headings = re.findall(r"^#{1,6} (.*)$",(REPO/filename).read_text(),re.M)
        assert any(re.sub(r"[^\w -]","",title.lower()).replace(" ","-") == anchor for title in headings), reference
crosswalk = rows("implementation-crosswalk.tsv")
assert len(crosswalk) == 182 and all(set(r["related_capabilities"].split()) <= ids for r in crosswalk)
measured = []
for name in ("focused.jsonl","runtime-frontends.jsonl"):
    measured.extend(json.loads(line)["case_id"] for line in (HERE/"evidence"/name).read_text().splitlines())
assert len(measured) == len(set(measured)) == 118
assert set(measured) <= {r["case_id"] for r in cases}
counts_result = json.loads((HERE/"summary-counts.json").read_text())
assert sum(counts.values())==541
assert counts_result['measured_cases']==len(measured)
print(f"Verified {len(ids)} capability rows, {sum(counts.values())} applicable stage entries, {len(cases)} case rows, {len(measured)} distinct focused records and {len(crosswalk)} interface/trait rows.")

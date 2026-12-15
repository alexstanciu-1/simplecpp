"""Run focused PHP-flavor probes against an isolated compiler checkout."""
import argparse
import csv
import json
import os
from pathlib import Path
import subprocess

HERE = Path(__file__).resolve().parent


def read_cases():
    with (HERE / "cases-expected.tsv").open() as source:
        return list(csv.DictReader(source, delimiter="\t"))


def pick(group, cases):
    if group == "focused":
        ids = set((HERE/"focused-cases.txt").read_text().splitlines())
        result = [c for c in cases if c["case_id"] in ids or (
            c["kind"] == "witness" and c["source"] and c["expected_stage"] != "runtime")]
        assert ids <= {c["case_id"] for c in result}
        return result
    if group == "witness-runtime":
        return [c for c in cases if c["kind"] == "witness" and c["expected_stage"] == "runtime"]
    return [c for c in cases if c["source"]]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("snapshot", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("--group", required=True, choices=["focused", "witness-runtime", "full"])
    args = parser.parse_args()
    cases = pick(args.group, read_cases())
    proc = subprocess.run(
        ["php", str(HERE / "observe.php"), str(args.snapshot.resolve())],
        cwd=args.snapshot, input=json.dumps(cases), text=True, capture_output=True, check=True,
        env={**os.environ, "XDEBUG_MODE": "off"}, timeout=30,
    )
    observations = [json.loads(line) for line in proc.stdout.splitlines()]
    assert [o["case_id"] for o in observations] == [c["case_id"] for c in cases]
    args.output.write_text("".join(json.dumps(o, ensure_ascii=False) + "\n" for o in observations))
    if proc.stderr:
        args.output.with_suffix(".stderr").write_text(proc.stderr)
    print(f"{len(observations)} {args.group} source observations")


if __name__ == "__main__":
    main()

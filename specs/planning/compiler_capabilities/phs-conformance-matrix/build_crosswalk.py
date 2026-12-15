"""Index implementation-sharing traits/interfaces against expected rules."""
import argparse
import csv
from pathlib import Path
import re

HERE = Path(__file__).resolve().parent
DECL = re.compile(r"^\s*(interface|trait)\s+(\w+)\b")
FAMILIES = [
    (r"async|task","B06 T05 F07"), (r"parallel|segment|position_index","B07 K16"),
    (r"generator|cursor|yield|resume","B05 K09"), (r"cleanup|destruct","S08 B04"),
    (r"bool|condition","O07 B01 T03"), (r"string|output|interpolation|text|dump","K11 K13 O09"),
    (r"box","C06 K12 O11"), (r"optional|carrier|presence","C05 K05 O08"),
    (r"hash|keyed|key_lookup|key_presence","K04 K05 K06 K08"),
    (r"sequence|vector|append|fixed_array","K01 K02 K03 K07"),
    (r"filter|map_source|subset|collection_algorithms|result_builder|entry_source","K10 K09"),
    (r"index|slot|storage","K03 K06 S09"), (r"iterat|foreach","K09 B03"),
    (r"trait","D05 D06 D07 D08"), (r"owner|weak|view|transfer","S05 S06 S07 C07"),
    (r"decoder|selector","K14 K15 F10"), (r"runtime|provider|native","T11 F08 F09 D11"),
    (r"closure|callable","F04 F05"), (r"pack|variadic","F06 T05"),
    (r"returns|return_target","F07 B08"), (r"call","F01 F05"),
    (r"field|record|method|struct","T07 S03 F02 D03"), (r"numeric","O01 C02 C04"),
    (r"selection|control|dispatch","B01 B02 B03 B04"), (r"error","B04 C05"),
    (r"declar|name|bind|stack","D01 D02 S01"), (r"depend|increment|cache|bundle|partition","D12 D13"),
    (r"grammar|expression|literal","T03 O01"), (r"reset","S05 S03"),
    (r"cardinal|container","O11 K08"), (r"concrete|application","K01 T09 T05"),
]
STEM_DEFAULTS = {
    "abstract":"D02 S01", "definition":"D13 T05", "expressions":"O01 O08", "structures":"D02 D12",
    "function":"F01 F07 S09", "structured":"T05 D13", "entry":"B08",
}
EXCLUDED = {"docs","examples","tests","tools","generated"}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("snapshot", type=Path)
    args = parser.parse_args()
    base = args.snapshot/"compiler"
    with (HERE/"capabilities.tsv").open() as source:
        caps = {record["capability"] for record in csv.DictReader(source, delimiter="\t")}
    rows = []
    for path in sorted(base.rglob("*.php")):
        relative = path.relative_to(base)
        if relative.parts[0] in EXCLUDED - {"generated"}:
            continue
        for number, line in enumerate(path.read_text().splitlines(), 1):
            match = DECL.match(line)
            if match is None:
                continue
            kind,name = match.groups()
            location = relative.as_posix()
            tags = next((codes for pattern,codes in FAMILIES if re.search(pattern,name,re.I)), STEM_DEFAULTS.get(relative.stem,"D13"))
            route = (
                "PHS not applicable to this specific interface" if name.startswith("python_") else
                "Generated capability or strategy" if location.startswith("generated/") else
                "Compiler implementation-sharing code" if kind == "trait" else
                "Compiler interface or capability protocol"
            )
            stage = (
                "E" if "/emit_" in location else
                "L" if location.startswith("05_backend/lowering/") else
                "G/A/L" if location.startswith("generated/") else
                "P/S/A" if location.startswith(("03_parse/","01_prepare_inputs/")) else "A/L"
            )
            assert set(tags.split()) <= caps
            rows.append((kind,name,"compiler/"+location,number,route,stage,tags,
                         "Use linked capability witness status. Trait or interface presence is source evidence."))
    with (HERE/"implementation-crosswalk.tsv").open("w",newline="") as output:
        writer=csv.writer(output,delimiter="\t",lineterminator="\n")
        writer.writerow(("kind","name","file","line","role","stage_area","related_capabilities","test_obligation"))
        writer.writerows(rows)
    print(f"{len(rows)} implementation declarations linked to capability rows")


if __name__ == "__main__":
    main()

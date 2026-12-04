"""Write a complete Stage 4 source project into an empty directory."""
import argparse
import json
from pathlib import Path
import shutil

APP = Path(__file__).with_name("app")
CORE_UNITS = ("booking.phs", "hotel.phs", "main.phs", "model.phs", "pricing.phs")
INVOICE_UNITS = ("invoice_model.phs", "invoice_items.phs", "invoice_write.phs",
                 "invoice_report.phs", "invoice_checkout.phs")
PRODUCTS = ("advance", "standard", "flexible", "sleeper")
MONTHS = "January February March April May June July August September October November December".split()
GROUP = 24


def supplier(operator):
    lines = []
    for product, name in enumerate(PRODUCTS):
        lines.append(f"// Published {name} fares for rail concession {operator}, by departure month (integer cents).")
        lines.append(f"function operator_{operator}_{name}(int $month): int {{")
        for month, label in enumerate(MONTHS, 1):
            cents = 2500 + (operator * 137 + month * 53 + product * 211) % 3200 + 300 * product
            lines.append(f"    if ($month === {month}) {{ return {cents}; }} // {label}")
        lines.extend(["    return -1;", "}", ""])
    lines.append(f"function operator_{operator}_fare(int $month, int $product): int {{")
    for p, name in enumerate(PRODUCTS):
        lines.append(f"    if ($product === {p}) {{ return operator_{operator}_{name}($month); }}")
    lines.extend(["    return -1;", "}"])
    return "\n".join(lines) + "\n"


def catalog(region, count):
    lines = [f"function region_{region}_fare(int $operator, int $month, int $product): int {{"]
    for n in range(region * GROUP, count):
        lines.append(f"    if ($operator === {n}) {{ return operator_{n}_fare($month, $product); }}")
    return "\n".join(lines + ["    return -1;", "}", ""])


def directory(count):
    lines = [f"function operator_count(): int {{ return {count}; }}",
             "function published_fare(int $operator, int $month, int $product): int {"]
    for region in range((count + GROUP - 1) // GROUP):
        lines.append(f"    if ($operator < {(region+1)*GROUP}) {{ return region_{region}_fare($operator, $month, $product); }}")
    return "\n".join(lines + ["    return -1;", "}", ""])


def materialize(app, target):
    app.mkdir(parents=True, exist_ok=True)
    if any(app.iterdir()):
        raise ValueError("destination must be empty")
    for name in CORE_UNITS:
        shutil.copyfile(APP/name, app/name)
    units = {p.name: p.stat().st_size for p in app.glob("*.phs")}
    def put(name, body):
        (app/name).write_text(body)
        units[name] = len(body.encode())
    count = 0
    while sum(units.values()) < target or count < 5:
        region = count // GROUP
        put(f"operator_{count}.phs", supplier(count))
        count += 1
        put(f"region_{region}.phs", catalog(region, count))
        put("directory.phs", directory(count))
    # Add the invoice workflow after choosing the checkpoint's supplier population.
    for name in INVOICE_UNITS:
        shutil.copyfile(APP/name, app/name)
        units[name] = (app/name).stat().st_size
    manifest = dict(name="package-desk", entry="main.phs", general_api=True,
                    sources=dict.fromkeys(sorted(units), "php"))
    (app/"module.json").write_text(json.dumps(manifest, indent=2)+"\n")
    return sum(units.values()), count


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("destination", type=Path)
    parser.add_argument("--bytes", type=int, default=3200000)
    args = parser.parse_args()
    print(materialize(args.destination, args.bytes))

"""Measure size-only assembly and shared-owner copy/release outside the vector loop."""
import argparse
import hashlib
import json
import random
import subprocess
from pathlib import Path

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("work", type=Path)
parser.add_argument("--cpu", type=int, required=True)
args = parser.parse_args()
work = args.work.resolve()
sequence = Path(__file__).resolve().parents[3] / "runtime/src/sequence"
flags = ["clang++", "-std=c++20", "-stdlib=libc++", "-O2", "-I"+str(work), "-I"+str(sequence)]
probe = work / "probes"
probe.mkdir(exist_ok=True)
main = probe / "copy.cpp"
main.write_text("""
#include "owner.hpp"
#include <chrono>
#include <cstdio>
extern unsigned observe(const Owner&);
int main() {
    unsigned long sum = 0;
    auto start = std::chrono::steady_clock::now();
    {
        Owner source = make_product();
        for (int i = 0; i < 3000000; ++i) {
            Owner copy = source;
            sum += observe(copy);
        }
    }
    auto elapsed = std::chrono::duration_cast<std::chrono::nanoseconds>(
        std::chrono::steady_clock::now() - start).count();
    if (sum != 6000000 || live) return 1;
    std::printf("%lld", static_cast<long long>(elapsed));
}
""")
observe = probe / "observe.cpp"
observe.write_text('#include "owner.hpp"\nunsigned observe(const Owner& o) { return o.control->count; }\n')
owners = ["exposed", "opaque", "common", "common-slot", "external"]
for owner in owners:
    folder = work / ("0-direct-" + owner)
    subprocess.run(flags + ["-I"+str(folder), main, observe, folder/"owner.o", "-o", probe/owner], check=True)

rng = random.Random(37)
samples = {owner: [] for owner in owners}
for n in range(16):
    rng.shuffle(owners)
    for owner in owners:
        ns = int(subprocess.check_output(["taskset", "-c", str(args.cpu), probe/owner]))
        if n:
            samples[owner].append(ns)

digests = {}
for shape in ("inline","composition","private-base","public-base","direct","direct-inline"):
    folder = work / ("0-" + shape + "-opaque")
    size = "v.storage.size()" if shape.startswith("direct") else "v.size()"
    source = '#include "vec.hpp"\nextern "C" long count(const Products& v) { return '+size+'; }'
    obj = probe / "size.o"
    subprocess.run(flags + ["-I"+str(folder), "-x", "c++", "-", "-c", "-o", obj], input=source, text=True, check=True)
    subprocess.run(["objcopy", "-O", "binary", "--only-section=.text", obj, probe/"size.bin"], check=True)
    digests[shape] = hashlib.sha256((probe/"size.bin").read_bytes()).hexdigest()
(work/"probes.json").write_text(json.dumps(dict(owner_ns=samples,size_text_sha256=digests), indent=2))

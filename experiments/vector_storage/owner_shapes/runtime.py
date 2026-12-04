"""Interleave correctness-checked executions on one fixed CPU after all builds."""
import argparse
import json
import random
import subprocess
from pathlib import Path

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("work", type=Path)
parser.add_argument("--cpu", type=int, required=True)
args = parser.parse_args()
programs = sorted(args.work.glob("0-*/app"))
rng = random.Random(37)
samples = {p.parent.name: [] for p in programs}
for trial in range(16):
    rng.shuffle(programs)
    for program in programs:
        output = subprocess.check_output(["taskset", "-c", str(args.cpu), program], text=True)
        checksum, size, ns = map(int, output.split())
        assert (checksum, size) == (10400000, 136)
        if trial:
            samples[program.parent.name].append(ns)
(args.work / "pinned.json").write_text(json.dumps(samples, indent=2))

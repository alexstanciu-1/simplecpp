"""Run the authored R04 batch-planning checks using a staged Runtime 2 compiler."""

import argparse
import json
import os
import runpy
from pathlib import Path
import shutil
import subprocess
import tempfile


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("stage", type=Path)
    parser.add_argument("--sanitize", action="store_true")
    args = parser.parse_args()
    stage = args.stage.resolve()
    here = Path(__file__).resolve().parent
    provider = here.parents[1] / "workers"
    rollback = runpy.run_path(str(here.parent / "rollback.py"))
    expected = b"0|0|2|3|1|5:0:4:8:12:13:14|9223372036854775807|2:1:1:101:1:101:102|r202r303s101:000|writes:21:34|"
    with tempfile.TemporaryDirectory(prefix="scpp-r04-authored-") as work:
        app = Path(work)
        for directory, names in ((here, ("module.json", "main.phs")),
                                 (provider, ("admission.phs", "schedule.phs", "pool_slots.phs", "delivery.phs"))):
            for name in names:
                shutil.copyfile(directory / name, app / name)
        run = subprocess.run([os.environ.get("PHP", "php8.5"), stage / "scpp", "run", app],
                             capture_output=True, timeout=15)
        assert (run.returncode, run.stdout, run.stderr) == (
            0, expected + b"destination:21:2", b""), run
        manifest = app / ".scpp" / "debug" / "compiler" / "generated" / "llvm-manifest.json"
        info = json.loads(manifest.read_text())
        forbidden = ("link_inputs", "support_sources", "native_sources", "helper_calls", "bindings")
        assert not any(info[key] for key in forbidden), info
        assert not list(app.rglob("*.cpp"))
        instrumented = app / "instrumented"
        instrumented.mkdir()
        (instrumented / "gen").symlink_to(manifest.parent)
        program = rollback["compile_probe"](instrumented, instrumented, args.sanitize)
        calls, before = rollback["run"](program, 0)
        assert before == run.stdout
        _, denied = rollback["run"](program, calls)
        assert denied == expected + b"destination:90:1", denied
        print(run.stdout.decode())
        print(denied.decode())


if __name__ == "__main__":
    main()

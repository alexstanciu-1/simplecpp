"""Run the authored R04 batch-planning checks using a staged Runtime 2 compiler."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("stage", type=Path)
    stage = parser.parse_args().stage.resolve()
    here = Path(__file__).resolve().parent
    provider = here.parents[1] / "workers"
    with tempfile.TemporaryDirectory(prefix="scpp-r04-authored-") as work:
        app = Path(work)
        for directory, names in ((here, ("module.json", "main.phs")),
                                 (provider, ("admission.phs", "schedule.phs", "pool_slots.phs"))):
            for name in names:
                shutil.copyfile(directory / name, app / name)
        run = subprocess.run([os.environ.get("PHP", "php8.5"), stage / "scpp", "run", app],
                             capture_output=True, timeout=15)
        assert (run.returncode, run.stdout, run.stderr) == (
            0, b"0|0|2|3|1|5:0:4:8:12:13:14|9223372036854775807|2:1:1:101:1:101:102", b""), run
        manifest = app / ".scpp" / "debug" / "compiler" / "generated" / "llvm-manifest.json"
        info = json.loads(manifest.read_text())
        forbidden = ("link_inputs", "support_sources", "native_sources", "helper_calls", "bindings")
        assert not any(info[key] for key in forbidden), info
        assert not list(app.rglob("*.cpp"))
        print(run.stdout.decode())


if __name__ == "__main__":
    main()

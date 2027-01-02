"""Run on dev002. Compare identical two-unit Release inputs with runtime data."""
import argparse
import json
import os
from pathlib import Path
import statistics
import subprocess
from tempfile import TemporaryDirectory
import time


def measure(sdk, mode, root):
    env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared' if mode == 'hidden' else 'visible')
    (root / 'module.json').write_text('{"name":"app","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}')
    generic = 'function twice<T>(T $x): T where T: Integer'
    header = {'concrete': 'function twice(uint32 $x): uint32',
              'explicit': '#[Specialize]\n' + generic}.get(mode, generic)
    (root / 'helper.phs').write_text(header + ' {return $x+$x;}\n')
    call = 'twice' if mode == 'concrete' else 'twice<uint32>'
    main = root / 'main.phs'
    main.write_text('$x=(uint32)cli_argc(); echo (int)' + call + '($x);\n')
    def build():
        start = time.perf_counter_ns()
        subprocess.run(['/usr/bin/time', '-f', '%M', '-o', root / 'rss', sdk / 'scpp', 'build', root, '--release'],
                       env=env, stdout=subprocess.PIPE, check=True, timeout=120)
        return round((time.perf_counter_ns() - start) / 1e6, 2), int((root / 'rss').read_text())
    cold, rss = build()
    binary = root / 'build' / 'release' / root.name
    times = []
    for _ in range(11):
        start = time.perf_counter_ns()
        run = subprocess.run([binary], capture_output=True, timeout=10)
        times.append((time.perf_counter_ns() - start) / 1e6)
        if (run.returncode, run.stdout, run.stderr) != (0, b'2', b''):
            raise AssertionError(run)
    main.write_text(main.read_text() + '// caller edit\n')
    edit, _ = build()
    return dict(mode=mode, build_ms=cold, edit_ms=edit, peak_kib=rss, executable_bytes=binary.stat().st_size,
                process_ms=round(statistics.median(times), 3))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--sdk', required=True, type=Path)
    args = parser.parse_args()
    for profile in ('visible', 'hidden', 'explicit', 'concrete'):
        with TemporaryDirectory() as folder:
            print(json.dumps(measure(args.sdk.resolve(), profile, Path(folder))), flush=True)

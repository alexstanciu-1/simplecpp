#!/usr/bin/env python3
"""Qualification generator for an ordinary manifest-published Customer library."""

import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys


def main(request, output):
    installation = json.loads(Path('sdk.json').read_bytes())
    compiler = Path(installation['compiler'])
    for path, digest in installation['files'].items():
        assert hashlib.sha256((compiler / path).read_bytes()).hexdigest() == digest, path
    assert set(json.loads(request.read_bytes())) == {
        'sdk.json', 'selection.phs', 'model/main.phs', 'model/module.json',
        'tools/generate.py', 'tools/generate_encode.py', 'tools/plan.php', 'tools/skip.phs',
    }
    # Prepare a schema-only project so the ordinary library generator does not invoke itself.
    schema = output.parent / 'model'
    shutil.copytree('model', schema)
    plan = subprocess.check_output([
        'php8.5', 'tools/plan.php', compiler, compiler / 'metadata/linux-x86_64.json',
        schema, 'selection.phs', 'projected',
    ])
    plan_file = output / 'plan.json'
    plan_file.write_bytes(plan)
    subprocess.run([sys.executable, 'tools/generate.py', plan_file, 'tools/skip.phs', output / 'decode.phs'], check=True)
    subprocess.run([sys.executable, 'tools/generate_encode.py', plan_file, output / 'encode.phs'], check=True)
    model = (schema / 'main.phs').read_bytes()
    # The example's executable entry is for its own project. Only declarations belong to a library.
    entry = b'return 0;\n'
    assert model.endswith(entry)
    (output / 'model.phs').write_bytes(model[:-len(entry)])
    shutil.rmtree(schema)


if __name__ == '__main__':
    main(Path(sys.argv[1]), Path(sys.argv[2]))

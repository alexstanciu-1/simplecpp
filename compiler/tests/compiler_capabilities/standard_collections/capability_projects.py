"""Run capability_projects.py WORK --jobs 3 on publications from compatibility.py.

Compare application behavior without the native drivers' constructor hooks.
Those drivers continue to own failure injection and exact destruction counts.
"""
import json
import shutil
import subprocess

from compatibility import main
from run import ENV, TESTS

SUITES = {name: TESTS.parent / name for name in (
    'borrowing', 'composed_generics', 'core_fields', 'final_release', 'generic_capabilities',
    'generic_collections', 'inactive_storage', 'operator_discovery', 'shared_generics',
    'shared_vectors', 'unified_callbacks', 'unified_collections', 'unified_composition',
    'unified_generics', 'unified_records',
)}
BUFFERS = TESTS.parent / 'unified_composition/runtime_composition'
SUITES.update({name: BUFFERS / name for name in (
    'buffer', 'buffer_range', 'byte_text', 'compact', 'delivery', 'inline', 'permutations',
    'private_header', 'storage_probe', 'widths',
)})


def stage(name, source):
    source.mkdir()
    parent = SUITES[name]
    manifest = parent / 'module.json'
    shutil.copyfile(manifest, source / 'module.json')
    for unit in json.loads(manifest.read_text())['sources']:
        shutil.copyfile(parent / unit, source / unit)


def observe(name, program, folder):
    folder.mkdir()
    result = subprocess.run([program], cwd=folder, env=ENV, capture_output=True, timeout=15)
    # Without the native wrapper the builder copy succeeds (21) and the
    # storage program returns the sum of its 24 successful subprograms.
    expected = {'core_fields': 21, 'inactive_storage': 24}.get(name, 0)
    assert result.returncode == expected and not result.stderr, (name, result)
    return [result.returncode, result.stdout.hex(), result.stderr.hex()]


if __name__ == '__main__':
    # Inline and wide buffers require descriptor-free storage on the reference.
    ENV['SCPP_COMPACT_BUFFER'] = '1'
    main(SUITES, stage, observe, __doc__)

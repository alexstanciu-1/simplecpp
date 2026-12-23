"""Run collection fixtures through both application compilers and both SDKs.

Use fixture_runtime.py WORK --jobs 4 after publishing as in compatibility.py.
The independent lowered_ir_collections driver checks each binary, including
the original argument variants, byte output, failures and destruction traces.
"""
import subprocess
import sys

import compatibility
from fixture_emission import projects, stage_project
from run import ENV, ROOT

CASES = (
    'hash_literals', 'hash_nested_fields',
    'hash_nullable_coalesce_store', 'hash_callback_capture', 'owner_hash', 'value_hash',
    'hash_record_shared', 'vector_prices', 'writable_vector', 'writable_records',
    'named_vector_callback', 'record_map', 'nullable_collection_quick', 'nullable_keys',
    'narrow_vector_fields', 'private_readers', 'foreach_object_guard', 'nested_vector_traversal',
    'float_vector_traversal', 'vector_shared_slots', 'vector_conditionals', 'boxed_record_casts',
    'await_vector', 'yield_vector', 'yield_key_vector', 'parallel_numeric', 'parallel_segments',
)
PROJECTS = {name: (sources, manifest) for name, sources, manifest in projects() if name in CASES}


def prepare(name, source):
    stage_project(source, *PROJECTS[name])


def oracle(name, program, folder):
    folder.mkdir()
    driver = ROOT/'compiler/tests/lowered_ir_collections.py'
    result = subprocess.run([sys.executable, driver, '--case', name, '--check-program', program],
                            cwd=folder, env=ENV, capture_output=True, timeout=90)
    (folder/'oracle.log').write_bytes(result.stdout + result.stderr)
    assert result.returncode == 0, result.stderr[-900:].decode(errors='replace')
    return 'verified'


if __name__ == '__main__':
    compatibility.main(CASES, prepare, oracle, __doc__)

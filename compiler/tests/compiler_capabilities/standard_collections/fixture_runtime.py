"""Run collection fixtures through both application compilers and both SDKs.

Use fixture_runtime.py WORK --jobs 4 after publishing as in compatibility.py.
The lowered_ir_collections and lowered_ir_errors drivers check each binary, including
the original argument variants, byte output, failures and destruction traces.
"""
import subprocess
import sys

import compatibility
from fixture_emission import projects, stage_project
from run import ENV, ROOT

CASES = (
    'hash_authored_cleanup', 'hash_named_record_values', 'hash_record_cleanup',
    'hash_record_embedded', 'hash_record_mixed', 'hash_record_shared_drop',
    'hash_record_siblings', 'hash_record_string', 'hash_record_two_shared',
    'hash_record_values', 'hash_record_vector', 'hash_staging',
    'boxed_record_vectors', 'record_filter', 'record_transforms',
    'record_vector_drop_order', 'record_vectors', 'sequence_snapshot',
    'sequence_stored_record', 'traverse_records', 'optional_record_collections',
    'hash_literals', 'hash_nested_fields',
    'hash_nullable_coalesce_store', 'hash_callback_capture', 'owner_hash', 'value_hash',
    'hash_record_shared', 'vector_prices', 'writable_vector', 'writable_records',
    'named_vector_callback', 'record_map', 'nullable_collection_quick', 'nullable_keys',
    'narrow_vector_fields', 'private_readers', 'foreach_object_guard', 'nested_vector_traversal',
    'float_vector_traversal', 'vector_shared_slots', 'vector_conditionals', 'boxed_record_casts',
    'await_vector', 'yield_vector', 'yield_key_vector', 'parallel_numeric', 'parallel_segments',
)
ERROR_CASES = (
    'error_take', 'error_result', 'error_regions', 'error_exits', 'scalar_carrier_calls',
    'nullable_float_updates', 'string_result_dispatch', 'string_match_throw', 'boxed_float_extraction',
    'boxed_result_extraction', 'record_result_fields', 'falseable_mixed', 'boxed_integer_operators',
    'enum_presence', 'tagged_output', 'exception_field', 'boxed_scalar_crossing', 'boxed_key_coalesce',
    'braced_interpolation', 'payload_enum', 'bundle_reuse_enum', 'runtime_guard_cleanup',
    'published_collection_returns', 'typed_predicate_scans', 'scope_inventory_order',
    'sorted_key_vectors', 'string_flags',
)
CASES += ERROR_CASES
PROJECTS = {name: (sources, manifest) for name, sources, manifest in projects() if name in CASES}


def prepare(name, source):
    stage_project(source, *PROJECTS[name])


def oracle(name, program, folder):
    folder.mkdir()
    driver = ROOT/'compiler/tests'/('lowered_ir_errors.py' if name in ERROR_CASES else 'lowered_ir_collections.py')
    result = subprocess.run([sys.executable, driver, '--case', name, '--check-program', program],
                            cwd=folder, env=ENV, capture_output=True, timeout=90)
    (folder/'oracle.log').write_bytes(result.stdout + result.stderr)
    assert result.returncode == 0, result.stderr[-900:].decode(errors='replace')
    return 'verified'


if __name__ == '__main__':
    compatibility.main(CASES, prepare, oracle, __doc__)

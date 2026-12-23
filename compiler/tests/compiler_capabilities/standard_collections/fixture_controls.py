"""Differential replay of service-free standalone lowered-IR projects.

Compare production with the installed compiler using the same arguments,
stdout bytes, stderr bytes and process status. Keep this explicit selection
separate from fixture_runtime.py, whose oracles are independent of production.
"""
import subprocess

import compatibility
from fixture_emission import projects, stage_project
from run import ENV

CASES = (
    'flow_guard.phs', 'flow_pack.phs', 'minimum_int64.phs', 'mutable.phs', 'readonly_ordinary.phs',
    'reference.phs', 'reference_return.phs', 'total.phs', 'authored_generic_records', 'authored_generics',
    'borrowed_collection_callbacks', 'boxed_defaults', 'callables', 'conditional_values', 'cross_reference',
    'destination_append', 'dispatch', 'dispatch_cycles', 'fixed_bytes', 'flow', 'function_calls',
    'hash_prices', 'inherited_cleanup', 'inline_record_conditions', 'local_optional_records',
    'local_variadic_closures', 'lowering_audit', 'method_reference_return', 'methods', 'nullable_boxing',
    'nullable_collection_places', 'nullable_power', 'nullable_string_conditions', 'nullable_vector',
    'openm3_callable_lifetimes', 'optional_record_fields', 'optional_record_parameters',
    'optional_record_returns', 'owner_ternaries', 'records', 'regex_tables', 'selector_model',
    'selector_record_lists', 'selector_strings', 'selector_widths', 'sequence_assignment/batch.phs',
    'string_calls', 'structured/cleanup.phs', 'structured/loops.phs', 'structured/owner_lifetime.phs',
    'structured/string_lifetime.phs', 'suspension/await.phs', 'suspension/finally.phs',
    'suspension/finally_transfer.phs', 'suspension/generator.phs', 'suspension/generator_calls.phs',
    'suspension/generator_nested_foreach.phs', 'suspension/handler.phs', 'suspension/keyed.phs',
    'suspension/keyed_text.phs', 'suspension/receiver.phs', 'suspension/composite_cleanup',
    'suspension/cursor_parameters', 'unique_calls', 'unique_fallbacks', 'unique_upcasts',
    'vector_reference_return', 'vector_returns', 'weak_hash', 'weak_upcasts',
)
PROJECTS = {name: (sources, manifest) for name, sources, manifest in projects() if name in CASES}


def prepare(name, source):
    stage_project(source, *PROJECTS[name])


def observe(name, program, folder):
    folder.mkdir()
    observations = []
    for count in range(4 if any(b'cli_arg' in path.read_bytes() for path in PROJECTS[name][0]) else 1):
        p = subprocess.run([program, *(['x'] * count)], cwd=folder, env=ENV, stdin=subprocess.DEVNULL,
                           capture_output=True, timeout=10)
        assert p.returncode >= 0, (name, count, p)
        observations.append([p.returncode, p.stdout.hex(), p.stderr.hex()])
    return observations


if __name__ == '__main__':
    compatibility.main(CASES, prepare, observe, __doc__)

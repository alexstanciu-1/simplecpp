"""Check guard propagation, RHS effects and finally in the six production/SDK combinations."""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients, observe
from run import TESTS, TARGETS

BOUNDS = b'sequence_index_out_of_range'
MISSING = b'hash_missing_key'
CAPACITY = b'negative_vector_capacity'
CASES = (
    (BOUNDS, b'F'), (BOUNDS, b'RF'), (BOUNDS, b'F'), (BOUNDS, b'F'), (BOUNDS, b'F'),
    (BOUNDS, b'F'), (BOUNDS, b'RF'), (MISSING, b'F'), (CAPACITY, b'F'),
    (None, b'caught:' + BOUNDS + b'F'), (None, b'RZF'),
    (b'negative_vector_size', b'F'), (CAPACITY, b'F'), (b'hash_reserve_size_limit', b'F'),
    (b'carrier_no_value', b'F'), (b'hash_append_key_overflow', b'RF'),
    (BOUNDS, b'F'), (MISSING, b'F'), (BOUNDS, b'F'), (b'duplicate_initializer_key', b'121345:1:3F'),
    (None, b'caught:buffer_index_out_of_rangeF'), (None, b'caught:buffer_fullF'),
    (None, b'caught:buffer_truncate_out_of_rangeF'), (None, b'caught:buffer_capacity_out_of_rangeF'),
    (BOUNDS, b'F'), (MISSING, b'F'),
)


def verify(program):
    for i, (diagnostic, trace) in enumerate(CASES):
        # The installed fixed-array guard throws a native std::out_of_range.
        actual = observe(program, *(['x'] * i), host_exception=i in (3, 4) and program.parent.name == 'instrument')
        expected = (1, trace, diagnostic + b'\n') if diagnostic else (0, trace, b'')
        assert actual == expected, (program, i + 1, actual, expected)
    print(program, len(CASES), 'guard outcomes passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    source = (TESTS/'guard_modes.phs').read_text()
    with tempfile.TemporaryDirectory(prefix='guard-modes-', dir=work) as directory:
        trial = Path(directory)
        for target in TARGETS:
            label, rows = census(trial, {'guards': source}, 'production', target, None)
            assert rows['guards'][0] == 'run', rows
            verify(trial/label/'guards/bin/program')
        for client, sanitized in clients(work, trial):
            out, _, paths = client.build('guards', source)
            verify(out/'bin/program')
            if sanitized:
                verify(client.instrument(out, paths, sanitized))

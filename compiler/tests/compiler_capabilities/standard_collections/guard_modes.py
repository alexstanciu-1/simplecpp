"""Check guard propagation, RHS effects and finally in the six production/SDK combinations."""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients, observe
from modules import generated
from run import FLAGS, TESTS, TARGETS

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
    (MISSING, b'F'), (MISSING, b'KF'), (None, b'KtrueF'), (None, b'KtrueF'),
)


# A separate unit is intentional. A second ordinary inner table would
# incidentally register its destructor and mask missing LLVM dependencies.
NESTED = """
$rows hash<hash<string,string>,string> = [];
try { echo count($rows["missing"]); } finally { echo "F"; }
"""


def verify(program, cases=CASES):
    for i, (diagnostic, trace) in enumerate(cases):
        # The installed fixed-array guard throws a native std::out_of_range.
        actual = observe(program, *(['x'] * i), host_exception=i in (3, 4) and program.parent.name == 'instrument')
        expected = (1, trace, diagnostic + b'\n') if diagnostic else (0, trace, b'')
        assert actual == expected, (program, i + 1, actual, expected)
    print(program, len(cases), 'guard outcomes passed', flush=True)


def member_edits(client, source, expected):
    unchanged, report, _ = client.build('members', source)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    original = generated(unchanged)
    edited = source.replace('public int $x;', 'public int $pad=13; public int $x;')
    assert edited != source
    updated, _, _ = client.check('members', edited, expected)
    clean, _, _ = client.check('edited_clean', edited, expected)
    assert original != generated(updated) == generated(clean)
    client.build('members', edited.replace('isset($rows[3])', 'isset($a->x)'),
                 error='requires a carrier or owned callable')
    restored, _, _ = client.check('members', source, expected)
    assert original == generated(restored)
    print(client.name, 'optional record layout edit and recovery passed', flush=True)


if __name__ == '__main__':
    # Prefix checks may intentionally discard a checked borrow before the next key.
    FLAGS.extend(['-Wall', '-Wextra', '-Werror'])
    work = Path(sys.argv[1]).resolve()
    source = (TESTS/'guard_modes.phs').read_text()
    with tempfile.TemporaryDirectory(prefix='guard-modes-', dir=work) as directory:
        trial = Path(directory)
        programs = {'guards': source, 'nested': NESTED, 'members': (TESTS/'optional_members.phs').read_text()}
        members = (b'FKKFKF:971191111:falsetruefalsefalsetruefalse33;oldnewfalsefalsetrue;falsefalsetruefalse'
                   b'OIfalse0;falsetruefalsefalse;falsetruefalse2;falsetruefalse;falsetruefalse')
        checks = {'guards': CASES, 'nested': ((MISSING, b'F'),), 'members': ((None, members),)}
        for target in TARGETS:
            label, rows = census(trial, programs, 'production', target, None)
            for name in programs:
                assert rows[name][0] == 'run', rows
                verify(trial/label/name/'bin/program', checks[name])
        for client, sanitized in clients(work, trial):
            for name, body in programs.items():
                out, _, paths = client.build(name, body)
                verify(out/'bin/program', checks[name])
                if sanitized:
                    verify(client.instrument(out, paths, sanitized), checks[name])
            member_edits(client, programs['members'], members.decode())

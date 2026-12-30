"""Qualify direct mixed-row reference captures and the unchanged regex module."""

from pathlib import Path
import shutil
import sys

import check as lexical


HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
sys.path.insert(0, str(HERE.parents[1]))
import rollback

FROZEN = REPO / 'compiler/tests/fixtures/lowered_ir/regex_module'
GOOD = b'original heap text\0good'
BAD = b'throwing heap text\0bad'
DIRECT = b'8:' + GOOD + b'|9:' + GOOD + b'|' + BAD + b'|' + BAD + b'|10:' + GOOD + b':' + GOOD
FIXTURE = '🇷🇴|'.encode() + br'a\.b\/|2:3|ba' + b'\0ab|bX:2'
MODES = (
    (('bad-pattern',), (1, FIXTURE + b'|retained:aa', b'carrier_no_value\n')),
    (('empty', 'match'), (1, FIXTURE + b'|empty-invoked', b'empty_owner\n')),
    (('wrong', 'capture', 'flags'), (1, FIXTURE + '|flags:71:αa!'.encode(), b'capture flags do not match callback row\n')),
)


BUILDS = (('debug', ()), ('release', ('--release',)))


def qualify_frozen(stage, frozen, pin, exports):
    invoke = lexical.boxed_match.check.invoke
    for mode, flags in BUILDS:
        executable = lexical.build(stage, frozen, mode, flags, pin, exports, FIXTURE, timeout=90)
        for arguments, expected in MODES:
            run = invoke(executable, *arguments)
            assert (run.returncode, run.stdout, run.stderr) == expected, run


def qualify_direct(stage, work, pin):
    direct = lexical.project(work, 'direct_reference', ['direct_reference.phs'])
    escape = lexical.project(work, 'reference_escape', ['direct_reference_escape.phs'])
    for mode, flags in BUILDS:
        lexical.build(stage, direct, mode, flags, pin, [], DIRECT)
        denied = lexical.boxed_match.check.invoke(stage / 'scpp', 'build', escape, *flags)
        assert denied.returncode == 1 and b'Owned callable cannot erase a borrowed environment' in denied.stderr, denied

    audit = work / 'allocations'
    audit.mkdir()
    (audit / 'gen').symlink_to(direct / '.scpp/debug/compiler/generated')
    probe = rollback.compile_probe(audit, audit, sanitize=False)
    count, output = rollback.run(probe, 0)
    assert count > 0 and output == DIRECT, (count, output)
    for ordinal in range(1, count + 1):
        rollback.run(probe, ordinal)
    return count


def qualify(stage, work):
    work.mkdir()
    _, pin, metadata = lexical.boxed_match.package(stage)
    exports = [metadata['functions']['regex\\callback_scalar']['symbol']]
    frozen = work / 'regex_module'
    shutil.copytree(FROZEN, frozen)
    qualify_frozen(stage, frozen, pin, exports)
    count = qualify_direct(stage, work, pin)
    print(f'Direct rollback, {count} allocation denials, and all four unchanged regex modes passed on {pin}.')


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))

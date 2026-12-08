"""Compare resident and fresh compilation across transitive constant edits and cycles."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions


def prove(work):
    base = 'namespace Units { const int KIB = 1024; const int OTHER = 2; }'
    sizes = r'namespace Sizes { use const Units\KIB as UNIT; const int PAGE = 4 * UNIT; }'
    total = r'namespace Totals { use const Sizes\PAGE; const int TOTAL = PAGE + PAGE; }'
    sources = {
        'main': r'use const Totals\TOTAL; echo TOTAL; return 8;',
        'sizes': sizes,
        'units': base,
        'totals': total,
    }
    cycle = r'namespace Units { use const Totals\TOTAL; const int KIB = TOTAL; const int OTHER = 2; }'
    diagnostic = r'Cyclic integer constant dependency: const:Sizes\PAGE -> const:Units\KIB -> const:Totals\TOTAL -> const:Sizes\PAGE'
    revisions(work, 'php', sources, [
        (None, None, b'8192'),
        (None, None, b'8192'),
        ('units', base.replace('1024', '1025'), b'8200'),
        ('units', cycle, diagnostic),
        (None, None, diagnostic),
        ('units', base, b'8192'),
        ('sizes', sizes.replace('KIB', 'OTHER'), b'16'),
        ('units', base.replace('1024', '1025'), b'16'),
        ('units', base.replace('OTHER = 2', 'OTHER = 3'), b'24'),
        ('units', base.replace('const int OTHER = 2;', ''), 'Unknown namespace integer constant'),
        ('units', base, b'16'),
    ])


def prove_members(work):
    base = 'class Bits { protected const byte FIRST = 1; }'
    sources = {
        'bits': base,
        'flags': ('class Flags extends Bits { public const byte BOTH = self::FIRST | 2; '
                  'public static function selected(byte $mask = self::BOTH): int { return (int)$mask; } }'),
        'main': 'echo Flags::selected(), Flags::selected(0); return 8;',
    }
    revisions(work, 'php', sources, [
        (None, None, b'30'),
        ('bits', base.replace('= 1', '= 4'), b'60'),
        ('bits', base.replace('= 1', '= Flags::BOTH'), 'Cyclic integer constant dependency'),
        ('bits', base.replace('protected', 'private'), 'inaccessible'),
        ('bits', 'class Bits {}', 'Unknown member constant'),
        ('bits', base, b'30'),
    ])


def prove_field_defaults(work):
    flags = 'class Flags { public const int NUMBER = 4 + 3; public const string WORD = "ok"; }'
    sources = {
        'flags': flags,
        'model': 'class Packet { public byte $code = Flags::NUMBER; public string $word = Flags::WORD; }',
        'main': '$p = new Packet(); echo (int)$p->code, $p->word; return 8;',
    }
    revisions(work, 'php', sources, [
        (None, None, b'7ok'),
        ('flags', flags.replace('4 + 3', '4 + 5').replace('"ok"', '"edited"'), b'9edited'),
        ('flags', flags.replace('public const int', 'private const int'), 'inaccessible'),
        ('flags', flags.replace('NUMBER', 'RENAMED'), 'Unknown member constant'),
        ('flags', flags.replace('4 + 3', '256'), 'range'),
        ('flags', flags, b'7ok'),
    ])


def prove_enum_values(work):
    base = 'class Flags { public const int A = 1; }'
    sources = {
        'flags': base,
        'kinds': 'enum Kind: byte { case Selected = Flags::A; case Other = 42; }',
        'main': 'echo enum_value(Kind::Selected), enum_name(enum_from_value(Kind::class, 42)); return 8;',
    }
    revisions(work, 'php', sources, [
        (None, None, b'1Other'),
        ('flags', base.replace('1', '240'), b'240Other'),
        ('flags', base.replace('1', '256'), 'outside'),
        ('flags', base.replace('1', '42'), 'Duplicate enum value'),
        ('flags', base, b'1Other'),
    ])


if __name__ == '__main__':
    with TemporaryDirectory(prefix='scpp-computed-constants-') as directory:
        prove(Path(directory))
    with TemporaryDirectory(prefix='scpp-member-constants-') as directory:
        prove_members(Path(directory))
    with TemporaryDirectory(prefix='scpp-enum-constants-') as directory:
        prove_enum_values(Path(directory))
    with TemporaryDirectory(prefix='scpp-field-constants-') as directory:
        prove_field_defaults(Path(directory))

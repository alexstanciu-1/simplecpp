"""Typed label keys and incremental repair through switch and match."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions


def integer_switch(label):
    return f'''function number(int $subject):string {{
    $local = 3;
    switch ($subject) {{
        case ZERO: return "zero";
        case {label}: return "hit";
        default: return "miss";
    }}
}}'''


def enum_match(label):
    return f'''function mode(Mode $subject):string {{
    return match ($subject) {{
        Mode::Read => "read",
        {label} => "hit",
        default => "miss",
    }};
}}'''


def prove(work):
    strings = '''function text(string $s):int {
    switch ($s) {
        case "0": return 1;
        case "00": return 2;
        default: return 3;
    }
}
function grouped(string $s):int {
    return match ($s) {
        "", "0" => 4,
        "00", "x" => 5,
        default => 6,
    };
}'''
    sources = dict(
        labels='const int ZERO = 0; enum Mode { case Read=1; case Write=2; case Close=3; }'
               ' enum OtherMode { case Read=1; }',
        numbers=integer_switch('1'),
        modes=enum_match('Mode::Close'),
        strings=strings,
        main='echo text("0"), text("00"), grouped("0"), grouped("00"), "|", number(0), "/", number(-1), "/", number(1), "|", '
             'mode(Mode::Read), "/", mode(Mode::Write), "/", mode(Mode::Close); return 8;',
    )
    revisions(work, 'php', sources, [
        (None, None, b'1245|zero/miss/hit|read/miss/hit'),
        ('numbers', integer_switch('$local'), 'numbers.phs:5:14: Switch label requires a literal, named constant or enum case'),
        ('numbers', integer_switch('0x00'), 'numbers.phs:5:14: Duplicate switch label'),
        ('numbers', integer_switch('-1'), b'1245|zero/hit/miss|read/miss/hit'),
        ('modes', enum_match('Mode::Read'), 'modes.phs:4:9: Duplicate match label'),
        ('modes', enum_match('OtherMode::Read'), 'modes.phs:4:9: Match label type must equal subject type'),
        ('modes', enum_match('Mode::Write'), b'1245|zero/hit/miss|read/hit/miss'),
        ('strings', strings.replace('case "00"', 'case "0"'), 'strings.phs:4:14: Duplicate switch label'),
        ('strings', strings.replace('"00", "x"', '"00", "00"'), 'strings.phs:11:15: Duplicate match label'),
        ('strings', strings.replace('"00", "x"', '"00", "0"'), 'strings.phs:11:15: Duplicate match label'),
        ('strings', strings, b'1245|zero/hit/miss|read/hit/miss'),
    ])


if __name__ == '__main__':
    with TemporaryDirectory() as tmp:
        prove(Path(tmp))

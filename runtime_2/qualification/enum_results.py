"""Focused installed Runtime 2 checks of checked results with a nominal integer enum."""
import argparse
import json
import os
from pathlib import Path
import subprocess
import tempfile


PROVIDER = '''
enum Color:int { case Red = 12; case Blue = 20; }
enum Word:int { case Minimum = -9223372036854775808; case Zero = 0; case Maximum = 9223372036854775807; }

function color(bool $fail):result<Color> {
    if ($fail) { return new Exception("color error"); }
    return Color::Blue;
}
function maybe_color(int $mode):result<nullable<Color>> {
    if ($mode === 0) { return Color::Red; }
    if ($mode === 1) { return null; }
    return new Exception("maybe error");
}
function word_result(Word $word):result<Word> { return $word; }
function optional_word(Word $word):result<nullable<Word>> { return $word; }
function pending_color(bool $fail, int $divisor):result<Color> {
    $result = color($fail);
    try { return $result; }
    finally { echo "F"; echo 8/$divisor; }
}
function pending_maybe(int $mode, int $divisor):result<nullable<Color>> {
    $result = maybe_color($mode);
    try { return $result; }
    finally { echo "N"; echo 8/$divisor; }
}
'''

CONSUMER = '''
function relay(bool $fail):result<Color> { return color($fail); }
function relay_maybe(int $mode):result<nullable<Color>> { return maybe_color($mode); }
if (cli_argc() === 2) {
    $held Color = Color::Red;
    try { take($held)=pending_color(true,0); }
    finally { echo enum_value($held); }
}
if (cli_argc() === 3) {
    $held ?Color = Color::Blue;
    try { take($held)=pending_maybe(0,0); }
    finally { $payload Color = $held; echo enum_value($payload); }
}
$frozen = relay(false);
if (!(take($fresh)=$frozen)) { return 1; }
if ($fresh !== Color::Blue) { return 2; }
$x Color = Color::Red;
take($x,$error,$ok)=pending_color(false,2);
if (!$ok || $x !== Color::Blue || $error) { return 3; }
$fail = relay(true);
take($x,$error,$ok)=$fail;
if ($ok || $x !== Color::Blue || $error->get_message() !== "color error"
    || $fail->error()->get_message() !== "color error") { return 4; }
$nullable ?Color = null;
take($nullable,$error,$ok)=pending_maybe(0,2);
if (!$ok || !isset($nullable) || $error) { return 5; }
$selected Color = $nullable;
if ($selected !== Color::Red) { return 6; }
$absent = relay_maybe(1);
take($nullable,$error,$ok)=$absent;
if (!$ok || isset($nullable) || $error || !is_success($absent)) { return 7; }
$nullable=Color::Blue;
$failed_nullable=relay_maybe(2);
take($nullable,$error,$ok)=$failed_nullable;
if ($ok || !isset($nullable) || $error->get_message() !== "maybe error"
    || $failed_nullable->error()->get_message() !== "maybe error") { return 8; }
$held Color = $nullable;
if (!(take($minimum)=word_result(Word::Minimum))) { return 9; }
if (!(take($zero)=optional_word(Word::Zero))) { return 10; }
if (!(take($maximum)=optional_word(Word::Maximum))) { return 11; }
if (!isset($zero) || !isset($maximum) || $minimum !== Word::Minimum) { return 9; }
$zero_word Word = $zero;
$max_word Word = $maximum;
echo enum_value($x),"|",enum_value($selected),"|",enum_value($held),"|",
    enum_value($minimum),"|",enum_value($zero_word),"|",enum_value($max_word);
'''


def fixture(work, name, sources):
    project = work / name
    project.mkdir()
    (project / 'module.json').write_text(json.dumps({
        'name': 'app', 'entry': 'main.phs', 'sources': list(sources), 'general_api': True,
    }))
    for path, source in sources.items():
        (project / path).write_text(source)
    return project


def observe(stage, project, operation='run', arguments=()):
    command = [os.getenv('PHP', 'php'), stage / 'scpp', operation, project]
    if arguments:
        command += ['--', *arguments]
    completed = subprocess.run(command, capture_output=True, timeout=5,
                               env=os.environ | {'XDEBUG_MODE': 'off'})
    return completed.returncode, completed.stdout, completed.stderr


def verify(stage, work, control, frozen_matrix):
    full = fixture(work, 'enum_results', {'main.phs': CONSUMER, 'color.phs': PROVIDER})
    if control:
        status, stdout, stderr = observe(control, full, 'check')
        assert (status, stdout) == (1, b'')
        assert b'Unavailable runtime specialization: result<Color>' in stderr
        assert b'Unavailable runtime specialization: result<nullable<Color>>' in stderr
    expected = b'F4N420|12|20|-9223372036854775808|0|9223372036854775807'
    result = observe(stage, full)
    assert result == (0, expected, b''), result
    assert observe(stage, full, arguments=('first',)) == (1, b'F12', b'division_by_zero\n')
    assert observe(stage, full, arguments=('first', 'second')) == (1, b'N20', b'division_by_zero\n')
    for kind, declared, producer, message in (
        ('plain', 'Color', 'color(true)', b'color error'),
        ('nullable', '?Color', 'maybe_color(2)', b'maybe error'),
    ):
        failed = fixture(work, f'failed_{kind}_enum_extraction', {'color.phs': PROVIDER, 'main.phs': f'''
$held = {producer};
try {{ $value {declared} = $held; echo "unexpected value"; }}
catch (Exception $error) {{echo "unexpected catch";}}
finally {{echo $held->error()->get_message();}}
'''})
        assert observe(stage, failed) == (1, message, b'carrier_no_value\n')
    units = [path.read_text() for path in (full / '.scpp/debug/compiler/generated').glob('llvm-*.ll')]
    owner = next(unit for unit in units if 'define i64 @fn_color(' in unit)
    caller = next(unit for unit in units if 'define i32 @main(' in unit)
    qualified = '%ir_result_record_Q_inline_'  # Names derive from the exact authored result identity.
    for type_name, payload, function in [('result<Color>', 'i64', 'color'),
                                         ('result<nullable<Color>>', '%ir_nullable_int64', 'maybe_color')]:
        layout = f'{qualified}{type_name.encode().hex()} = type {{ i64, {payload}, ptr }}'
        assert layout in owner and layout in caller
        abi = f'i64 @fn_{function}(ptr %result, i64 %p0)'
        assert 'define ' + abi in owner and 'declare ' + abi in caller
    assert '%ir_nullable_int64 = type { i64, i64 }' in caller

    source = 'enum Color:int {case Red=12;} enum Other:int {case Red=12;} '
    for name, program, message in [
        ('other_enum', source + 'function bad():result<Color> {return Other::Red;}', b'Unsupported'),
        ('integer', source + 'function bad():result<Color> {return 12;}', b'Unsupported'),
        ('take_other_enum', source + 'function produce():result<Color>{return Color::Red;} '
                                    '$out Other=Other::Red;take($out)=produce();', b'take output requires exact Color'),
        ('string_enum', 'enum Word:string {case A="a";} function bad():result<Word>{return Word::A;}',
                        b'Unavailable runtime specialization: result<Word>'),
        ('nullable_string_enum', 'enum Word:string {case A="a";} function bad():result<nullable<Word>>{return null;}',
                                 b'Unavailable runtime specialization: result<nullable<Word>>'),
        ('sentinel', source + 'function bad():result_or_bool<Color>{return Color::Red;}',
                     b'Unavailable runtime specialization: result_or_bool<Color>'),
    ]:
        project = fixture(work, name, {'main.phs': program})
        status, stdout, stderr = observe(stage, project, 'check')
        assert (status, stdout) == (1, b'') and message in stderr, (name, status, stdout, stderr)

    verify_frozen_excerpt(stage, work, frozen_matrix)
    verify_recovery(stage, work)
    print('Enum results passed checked delivery, exact frozen producers, and recovery in all four syntax flavors.')


def verify_frozen_excerpt(stage, work, frozen_matrix):
    if frozen_matrix is None:
        frozen = (Path(__file__).resolve().parents[2] / 'compiler/tests/compiler_capabilities/generalized_results.phs').read_text()
    else:
        rows = (json.loads(line) for line in frozen_matrix.read_text().splitlines())
        fixture_row, = (row for row in rows if row['id'] == 'release.generalized_results')
        frozen = fixture_row['files']['main.phs']
    prefixes = ('enum Color:', 'function color():', 'function maybe_color():')
    producer = ''.join(line for line in frozen.splitlines(keepends=True) if line.startswith(prefixes))
    assert len(producer.splitlines()) == len(prefixes)
    project = fixture(work, 'frozen_enum_producers', {'color.phs': producer, 'main.phs': '''
        if (!(take($color)=color())) { return 1; }
        if ($color !== Color::Blue) { return 2; }
        if (!(take($maybe)=maybe_color())) { return 3; }
        if (!isset($maybe)) { return 3; }
        $red Color = $maybe;
        echo enum_value($color),"|",enum_value($red);
    '''})
    assert observe(stage, project) == (0, b'20|12', b'')


def verify_recovery(stage, work):
    consumer = '''
        if (!(take($value)=keep(Color::Blue))) { return 1; }
        $plain Color=$value;
        echo enum_value($plain);
    '''
    for extension, producer in [
        ('phs', 'function keep(Color $color):result<nullable<Color>> { return $color; }'),
        ('cpp', 'result<nullable<Color>> keep(Color color) { return color; }'),
        ('js', 'function keep(color:Color):result<nullable<Color>> { return color; }'),
        ('py', 'def keep(color: Color) -> result<nullable<Color>>:\n    return color\n'),
    ]:
        sources = {'main.phs': consumer, 'type.phs': 'enum Color:int {case Red=12; case Blue=20;}',
                   'peer.' + extension: producer}
        project = fixture(work, 'recovery_' + extension, sources)
        helper = Path(__file__).with_name('enum_result_recovery.php')
        checked = subprocess.run([os.getenv('PHP', 'php'), helper, stage, project], capture_output=True, timeout=5,
                                 env=os.environ | {'XDEBUG_MODE': 'off'})
        assert (checked.returncode, checked.stdout, checked.stderr) == (0, b'', b''), (extension, checked)
        assert observe(stage, project) == (0, b'22', b''), extension


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('stage', type=Path)
    cli.add_argument('--control', type=Path)
    cli.add_argument('--frozen', type=Path)
    args = cli.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-enum-result-check-') as workspace:
        verify(args.stage, Path(workspace), args.control, args.frozen)

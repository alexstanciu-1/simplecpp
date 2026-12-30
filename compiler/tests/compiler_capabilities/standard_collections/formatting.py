"""RT3.5 numeric formatting. Use fields.py's SDK layout and sanitizer options.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/formatting.py WORK

Use --reference-only for the native baseline, or --legacy with an older SDK.
"""
from decimal import Decimal, ROUND_HALF_UP, localcontext
import json
from pathlib import Path
import sys
import tempfile

from fields import clients, field_imports, observe
from run import FLAGS, ROOT, TARGETS, run

# CLI selection isolates unhandled native failures without recompiling the fixture.
SETUP = r'''
function amount():float { echo "A"; return 1234.125; }
function places():int { echo "B"; return 2; }
function point():string { echo "C"; return "::"; }
function group():string { echo "D"; return "_"; }
function change(string &$s):string { $s = "!"; return "_"; }
function fail():int { echo "X"; throw new Exception("stop"); }
$args = cli_arguments();
if ($args[1] == "large-int") { echo number_format(1,9223372036854775807); return 1; }
if ($args[1] == "large-float") { echo number_format(0.5,9223372036854775807); return 1; }
$huge = 1.0e308;
$inf = $huge * $huge;
$opt ?float = 1.125;
$num ?int = 9007199254740993;
$r result<int> = 1450;
$dot = "a decimal separator longer than inline storage";
try { echo number_format(amount(), fail(), point(), group()); }
catch (Exception $failure) { echo "caught|"; }
'''


BOXED = r'''
$number mixed=1234.125;
$whole dynamic=5678;
if (number_format($number,2,".",",") !== "1,234.13" || number_format($whole) !== "5,678") { return 62; }
if (number_format($number) !== "1,234" || number_format($number,2) !== "1,234.13") { return 67; }
if (number_format($whole,-2) !== "5,700" || number_format($whole,1,",","_") !== "5_678,0") { return 68; }
$precise mixed=9007199254740993;
$decimal dynamic=0.1;
if (number_format($precise) !== "9,007,199,254,740,993" || number_format($decimal,20) !== "0.10000000000000000555") { return 69; }
echo "ok";
'''


def examples():
    yield '1234', '1,234'
    yield '1234,2', '1,234.00'
    yield '1234,2,",","_"', '1_234,00'
    yield '1234.5', '1,235'
    yield '999.995,2', '1,000.00'
    yield '0.1,20', '0.10000000000000000555'
    yield '-1.005,2', '-1.01'
    yield '-0.004,2', '0.00'
    yield '-0.0', '0'
    yield '50,-2', '100'
    yield '-1450,-2', '-1,500'
    yield '49,-2', '0'
    yield '-9223372036854775808', '-9,223,372,036,854,775,808'
    yield '9223372036854775807,-19', '10,000,000,000,000,000,000'
    yield '-9223372036854775808,-19', '-10,000,000,000,000,000,000'
    yield '9223372036854775807,-9223372036854775808', '0'
    yield '1.0e308,-9223372036854775808', '0'
    yield r'1234567.5,2,"\0!","_\0"', '1_\0' + '234_\0' + '567\0!50'
    yield '1234.5,2,"",""', '123450'
    yield '1234.0,0,"point","::"', '1::234'
    yield '$inf', 'inf'
    yield '-$inf', 'inf'
    yield '$inf - $inf', 'nan'
    yield '$opt,2', '1.13'
    yield '$num', '9,007,199,254,740,993'
    yield '(int)$r,-2', '1,500'
    yield 'amount(),places(),point(),group()', 'ABCD1_234::13'
    yield '1234,1,$dot,change($dot)', '1_234a decimal separator longer than inline storage0'

    # Independent high-precision reference. Literal decimal spelling matters
    # at visible ties, exact binary digits beyond the shortest fixed spelling.
    with localcontext() as ctx:
        ctx.prec = 1600
        for literal in ('1.0049999999999997', '1.005', '1.0050000000000001', '0.3',
                        '5.0e-324', '2.2250738585072014e-308', '1.7976931348623157e308'):
            value = float(literal)
            shortest = Decimal(str(value))
            for places in (2, 20, 53, 1074, 1100):
                exact = value.is_integer() or places > -shortest.as_tuple().exponent
                number = Decimal.from_float(value) if exact else shortest
                rounded = number.quantize(Decimal(1).scaleb(-places), rounding=ROUND_HALF_UP)
                yield f'{literal},{places},".",""', format(rounded, 'f')


def program():
    source = [SETUP]
    output = ['AXcaught']
    for args, result in examples():
        source.append(f'echo number_format({args}), "|";')
        output.append(result)
    source.append('echo $dot;')
    output.append('!')
    return '\n'.join(source), (0, '|'.join(output).encode(), b'')


def check(program, expected, instrumented=False):
    for case in ('large-int', 'large-float'):
        actual = observe(program, case, host_exception=instrumented)
        assert actual == (1, b'', b'number_format_too_large\n'), (program, case, actual)
    actual = observe(program, 'ok')
    if actual != expected:
        for index, (got, want) in enumerate(zip(actual[1].split(b'|'), expected[1].split(b'|'))):
            assert got == want, (program, index, got, want)
        raise AssertionError((program, actual[0], actual[2], len(actual[1]), len(expected[1])))


def baseline(trial, source, expected):
    app = trial/'app'
    app.mkdir()
    (app/'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'])))
    (app/'main.phs').write_text(source)
    config = trial/'native.json'
    config.write_text(json.dumps(dict(cxx='clang++', runtime_provider='native-reference',
                                      flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')],
                                      cache=str(trial/'cache'))))
    for target in TARGETS:
        out = trial/('reference-' + target)
        run('php', 'compiler/main.php', 'build', app, ROOT/'build/clang/native-layout/facts.json',
            out/'gen', out/'bin', config, '--ir-' + target)
        check(out/'bin/program', expected)
        print(target, 'native reference passed', flush=True)


def main():
    trial = Path(tempfile.mkdtemp(prefix='format-', dir=Path(sys.argv[1]).resolve()))
    print('Formatting trial', trial, flush=True)
    source, expected = program()
    baseline(trial, source, expected)
    if '--reference-only' in sys.argv:
        return
    for client, sanitized in clients(trial.parent, trial):
        boxed, _, inputs = client.check('boxed-format', BOXED, 'ok')
        if sanitized:
            client.sanitize(boxed, inputs, sanitized, 'ok')
        for family in ('mixed', 'dynamic'):
            client.check('bad-' + family, '$v ' + family + ' = "123"; echo number_format($v);',
                         'boxed_scalar_kind', failure=True)
        out, _, paths = client.build('format', source)
        check(out/'bin/program', expected)
        if sanitized:
            check(client.instrument(out, paths, sanitized), expected, instrumented=True)
        profile = json.loads((client.pkg/'interface.json').read_text())['collections']
        if '--legacy' not in sys.argv:
            assert profile['role_profile'] == 'builders-v5'
            roles = [f'overload:{arity}:{kind}:php:func:number_format'
                     for kind in ('int64', 'float64') for arity in (1, 2, 4)]
            _, _, symbols = field_imports(client.pkg, profile, out, roles)
            assert len(symbols) == 6, symbols
        if client.target == 'llvm':
            assert not list((out/'gen').rglob('*.cpp'))
        _, report, _ = client.build('format', source)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        edit = source.replace('number_format(1234)', 'number_format(1234.5)')
        edited = (0, expected[1].replace(b'AXcaught|1,234|', b'AXcaught|1,235|'), b'')
        assert edited != expected
        for label in ('format', 'fresh'):
            check(client.build(label, edit)[0]/'bin/program', edited)
        for args, reason in [('false', 'Unsupported first argument type'), ('1,2,"."', 'Argument count'),
                             ('1,2,".",true', 'number_format argument')]:
            client.build('format', f'echo number_format({args});', error=reason)
        check(client.build('format', source)[0]/'bin/program', expected)
        print(client.name, len(list(examples())), 'numeric cases, limits, edits and recovery passed', flush=True)


if __name__ == '__main__':
    main()

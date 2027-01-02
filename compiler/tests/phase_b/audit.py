"""Generate Integer programs from installed promises and verify independent Phase B witnesses."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

from boundaries import ADAPTER, IMPLICIT, MOVE
from carrier_lifetime import MANAGED, PENDING
from controls import FORWARD, INVALID_KEY
from support import verified_units


# PHS spellings and results for 5 and 2 are independent of the installed registry.
BINARY = {
    'add': ('+', 7), 'subtract': ('-', 3), 'multiply': ('*', 10), 'divide': ('/', 2),
    'remainder': ('%', 1), 'bit_and': ('&', 0), 'bit_or': ('|', 7), 'bit_xor': ('^', 7),
    'shift_left': ('<<', 20), 'shift_right': ('>>', 1), 'power': ('**', 25),
    'equal': ('==', 0), 'not_equal': ('!=', 1), 'less': ('<', 0), 'less_equal': ('<=', 0),
    'greater': ('>', 1), 'greater_equal': ('>=', 1), 'identical': ('===', 0),
    'not_identical': ('!==', 1), 'compare': ('<=>', 1),
}
COMPOUND = {'add', 'subtract', 'multiply', 'divide', 'remainder', 'bit_and', 'bit_or',
            'bit_xor', 'shift_left', 'shift_right', 'power'}
FUNDAMENTAL = ((set(BINARY) - {'identical', 'not_identical', 'compare', 'power'})
               | {op + '_assign' for op in COMPOUND - {'power'}}
               | {'positive', 'negate', 'bit_not', 'prefix_increment', 'postfix_increment',
                  'prefix_decrement', 'postfix_decrement'})
COMMON = {'create', 'byte_len', 'append_string', 'append_int', 'append_bool', 'to_string', 'clear'}
BUILDERS = {'text_builder': COMMON | {'reserve_bytes', 'capacity_bytes', 'take_string'},
            'string_parts_builder': COMMON | {'reserve', 'capacity', 'count'}}
REQUIRED = {'int8', 'int16', 'int32', 'int64', 'uint8', 'uint16', 'uint32'}
SHAPES = {'same': ('$x', '$y'), 'left': ('$x', '$b'), 'right': ('$a', '$y')}
HERE = Path(__file__).resolve().parent


def inventory(sdk):
    data = json.loads(subprocess.check_output(['php', HERE / 'capabilities.php', sdk], timeout=20))
    data['modules'] = {}
    runtime = sdk / 'runtime_2'
    for name, location in json.loads((runtime / 'module.json').read_text())['modules'].items():
        folder = runtime / location
        module = json.loads((folder if folder.is_file() else folder / 'module.json').read_text())
        record = data['modules'][name] = dict(name=module['name'])
        if 'publication' in module:
            archive = folder / module['publication'] / 'interface.json'
            interface = json.loads(archive.read_text())
            record.update(publication=module['publication'], functions=interface.get('functions', {}),
                          records=interface.get('records', {}))
    return data


def numeric(data, name, mode, shape):
    generic = mode != 'ordinary'
    binder = '<T>' if generic else ''
    where = ' where T:Integer' if generic else ''
    target = f'<{name}>' if generic else ''
    kind = 'T' if generic else name
    body = ['#[Specialize]' if mode == 'specialized' else '',
            f'function exercise{binder}({kind} $x,{kind} $y,int $a,int $b):void{where} {{']
    expected, operations = [], []

    def observe(label, expr, value):
        body.append(f'echo (int)({expr}),"|";')
        operations.append(label)
        expected.append(f'{value}|')

    left, right = SHAPES[shape]
    for op in data['binary'][shape]:
        # The registry covers concrete calculations. Symbolic identity requires one binder.
        if generic and shape != 'same' and op in ('identical', 'not_identical'):
            continue
        symbol, result = BINARY[op]
        observe(op, left + symbol + right, result)
    for op in data['compound'][shape]:
        symbol, result = BINARY[op]
        body.append(f'$v_{op}={left}; $v_{op}{symbol}={right};')
        observe(op + '_assign', '$v_' + op, result)
    if shape == 'same':
        facts = data['integers'][name]
        modulus = 0 if facts['signed'] else 1 << facts['bits']
        for op in data['unary']:
            symbol, value = {'positive': ('+', 5), 'negative': ('-', modulus - 5), 'bit_not': ('~', modulus - 6)}[op]
            observe(op, symbol + '$x', value)
        for op in data['updates']:
            token, changed = {'increment': ('++', 6), 'decrement': ('--', 4)}[op]
            body.append(f'$p_{op}=$x; $q_{op}=$x;')
            observe('prefix_' + op, token + '$p_' + op, changed)
            observe('postfix_' + op, '$q_' + op + token, 5)
            observe('stored_' + op, '$q_' + op, changed)
        body += [f'$n {kind}=$a; echo $n,"|",(int)$n,"|";', 'if ($x) echo "yes|";']
        operations.extend(['typed_destination', 'condition', 'output', 'explicit_cast'])
        expected.append('5|5|yes|')
    body += ['}', f'exercise{target}(5,2,5,2);']
    return '\n'.join(body), ''.join(expected), operations


def gaps(data):
    """Treat new untested operation declarations and missing required cases as explicit failures."""
    differences = []
    for group, actual, required in [
        ('bindings', set(data['integers']), REQUIRED),
        ('unary', set(data['unary']), {'bit_not', 'positive', 'negative'}),
        ('updates', set(data['updates']), {'increment', 'decrement'}),
        ('conversions', set(data['casts']), {'explicit_cast', 'typed_destination', 'compound_write_back'}),
        ('operations', set(data['operations']), FUNDAMENTAL),
        ('builders', set(data['builders']), set(BUILDERS)),
        *((name, set(data['builders'].get(name, [])), required) for name, required in BUILDERS.items()),
        *((name, set(roles), {'from', 'to'}) for name, roles in data['casts'].items()),
    ]:
        if actual != required:
            differences.append([group, sorted(required - actual), sorted(actual - required)])
    for shape in SHAPES:
        for group, required in [('binary', set(BINARY)), ('compound', COMPOUND)]:
            actual = set(data[group][shape])
            if actual != required:
                differences.append([group + '.' + shape, sorted(required - actual), sorted(actual - required)])
    for kind in data['integers']:
        for family in ('nullable', 'result'):
            if not data['integers'][kind][family]:
                differences.append(['missing carrier', family, kind])
    if not data['output'] or not data['condition']:
        differences.append(['missing Integer output or truth conversion'])
    return differences


def builder(name):
    parts = name == 'string_parts_builder'
    suffix = '' if parts else '_bytes'
    inspect = 'echo B_count($b);' if parts else 'echo B_take_string($b);'
    source = f"""
$b=B_create();
B_reserve{suffix}($b,16);
echo B_capacity{suffix}($b)>=16,"|";
B_append_string($b,"ab");
B_append_int($b,7);
B_append_bool($b,true);
echo B_byte_len($b),"|",B_to_string($b),"|";
{inspect}
B_append_int($b,9);
B_clear($b);
echo "|",B_byte_len($b);
"""
    return source.replace('B_', name + '_'), 'true|7|ab7true|' + ('3' if parts else 'ab7true') + '|0'


TERMINAL = """
function stop():never {echo "X"; throw new Exception("stop");}
function mark():int {echo "M";return 2;}
function label():string {echo "S";return "heap-backed label for terminal calls";}
function probe<T>(string $s,T $z):int where T:Integer {echo "B";return (int)$z;}
try {probe<int>(stop(),mark());} catch(Exception $e) {echo $e->get_message();}
try {probe<int>(label(),stop());} catch(Exception $e) {echo $e->get_message();}
"""
PROMOTION = 'function f<T>(T $x):void where T:Integer {$w int=$x;echo $w;}f<uint8>(5);'
IDENTITY = """
function same(uint8 $x,int $a):void {
    echo (int)($a===$x),(int)($a!==$x),(int)($x===$a),(int)($x!==$a);
}
same(5,2);
"""


def cases(data, full, default_source):
    import ownership
    from integer_carriers import probe

    def case(name, source, expected='', *, error='', mode='shared', modules=('numeric',), profile='debug', **details):
        return dict(name=name, source=source, expected=expected, diagnostic=error, mode=mode,
                    modules=modules, profile=profile, **details)

    for name, operations in data['builders'].items():
        source, expected = builder(name)
        yield case('api-' + name, source, expected, mode='ordinary', operations=operations)
    yield case('builder-move', MOVE, '0', mode='ordinary', profile='release')
    yield case('builder-implicit', IMPLICIT, 'kept', mode='ordinary', profile='release')
    yield case('builder-text', IMPLICIT.replace('string_parts_builder', 'text_builder'), 'kept', mode='ordinary')
    yield case('json-defaults', default_source, 'defaults|empty|supplied|kept|cursor|number|',
               mode='ordinary', modules=('json',))
    yield case('terminal', TERMINAL, 'XstopSXstop')
    yield case('forward', FORWARD, '4|260')
    yield case('adapter', ADAPTER, '4|260')
    yield case('typed-widen', PROMOTION, '5')
    yield case('mixed-identity', IDENTITY, '0101', mode='ordinary')
    for op in ('identical', 'not_identical'):
        for role, expression in [('left', '$x' + BINARY[op][0] + '$a'), ('right', '$a' + BINARY[op][0] + '$x')]:
            source = ('function same<T>(T $x,int $a):bool where T:Integer {return '
                      + expression + ';}echo (int)same<uint8>(5,2);')
            yield case(f'invalid-{op}-{role}', source, error='Unsupported binary operands or operator')
    yield case('pending-carriers', PENDING, 'N0NC4294967295CbadFstop7')
    yield case('managed-carriers', MANAGED, 'FFD7cancel77D7')
    yield case('hash-key', INVALID_KEY.replace('K:Element', 'K:HashKey'), '42')
    yield case('invalid-key', INVALID_KEY, error='must satisfy HashKey: K (missing hash key policy)')
    yield case('invalid-add', 'function bad<T>(T $x):T where T:Element {return $x+$x;}',
               error='Unsupported binary operands or operator')
    yield case('optional-provider', '$x result<uint64> = 0;', error='Unavailable runtime specialization: result<uint64>',
               mode='ordinary', denial='SDK availability')
    yield case('missing-grant', '$x int16=7; echo $x;', error='Type int16 requires module runtime-numeric',
               modules=(), mode='ordinary', denial='SDK availability')
    for mode, program in [('ordinary', ownership.ordinary()),
                          ('shared', ownership.TYPES + ownership.HELPERS + ownership.PROGRAM),
                          ('specialized', ownership.TYPES + ownership.HELPERS.replace('function ', '#[Specialize]\nfunction ')
                           + ownership.PROGRAM)]:
        yield case('ownership-' + mode, program, ownership.EXPECTED, mode=mode)
    for name in sorted(data['integers']):
        if not full and name not in ('uint8', 'int16'):
            continue
        yield case('carrier-' + name, probe(name, 5), '007bad|5|', mode='ordinary', binding=name)
        for mode in ('ordinary', 'shared', 'specialized'):
            for shape in SHAPES:
                if not full and not (name == 'uint8' and shape == 'same'):
                    continue
                source, expected, operations = numeric(data, name, mode, shape)
                yield case(f'integer-{name}-{mode}-{shape}', source, expected, mode=mode,
                           binding=name, shape=shape, operations=operations)


def failure(message):
    for text, stage in [('Fatal error', 'internal'), ('Uncaught ', 'internal'), ('undefined reference', 'link'),
                        ('linker command failed', 'link'), ('Unsupported scalar lowering', 'lowering'),
                        ('runtime_2 unsupported', 'emission'), ('Unavailable shared', 'physical resolution'),
                        ('requires module', 'SDK availability'), ('Unavailable runtime', 'SDK availability')]:
        if text in message:
            return stage
    return 'source admission'


def observe(sdk, root, entry):
    name = entry['name']
    folder = root / name
    folder.mkdir()
    module = dict(name='app', general_api=True)
    if entry['modules']:
        module['dependencies'] = dict(runtime=dict(modules=entry['modules']))
    (folder / 'module.json').write_text(json.dumps(module))
    (folder / 'main.phs').write_text(entry.pop('source'))
    entry.update(evidence=str(folder), status='failed')
    env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    stages = {}
    profile = entry['profile']
    for stage in ('check', 'build'):
        entry['stage'] = stage
        cmd = [sdk / 'scpp', stage, folder] + (['--release'] if profile == 'release' else [])
        run = subprocess.run(cmd, capture_output=True, timeout=90, env=env, text=True)
        stages[stage] = dict(code=run.returncode, stderr=run.stderr.replace(str(folder), '<app>'))
        (folder / (stage + '.log')).write_text(run.stdout + run.stderr)
    entry['stages'] = stages
    check, build = stages.values()
    error = entry['diagnostic']
    if check != build:
        entry.update(stage='check/build mismatch', owner=failure(build['stderr'] or check['stderr']))
        return
    if check['code'] or check['stderr'] or error:
        entry.update(stage='admission', owner=failure(check['stderr']))
        if error and check['code'] == 1 and error in check['stderr'] and entry['owner'] != 'internal':
            entry.update(status='expected denial', owner=entry.get('denial', 'source rule'))
        return
    entry['stage'] = 'verification'
    units = verified_units(folder / '.scpp' / profile / 'compiler/generated')
    ir = '\n'.join(units.values())
    entry['units'] = len(units)
    entry['stage'] = 'execution'
    result = subprocess.run([folder / 'build' / profile / name], cwd=folder, capture_output=True, timeout=8, text=True)
    entry.update(stdout=result.stdout, stderr=result.stderr, exit=result.returncode)
    if (result.returncode, result.stdout, result.stderr) != (0, entry['expected'], ''):
        return
    if 'shape' in entry:
        definitions = [line for line in ir.splitlines() if line.startswith('define ') and 'exercise' in line]
        entry['definitions'] = definitions
        # Release optimization can erase bodies. These probes are always debug.
        wanted = {'ordinary': '@fn_exercise(', 'shared': '@fn_g.exercise(', 'specialized': '_generic_internal_8_exercise_'}
        if len(definitions) != 1 or wanted[entry['mode']] not in definitions[0]:
            entry['stage'] = 'implementation selection'
            return
    entry['status'] = 'passed'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('output', type=Path, help='Fresh evidence directory')
    parser.add_argument('--full', action='store_true', help='All bindings and operand roles on dev002')
    parser.add_argument('--only', nargs='+', help='Named witnesses for focused reproduction')
    parser.add_argument('--json-source', type=Path, default=HERE.parents[2] / 'runtime_2/qualification/json_reader/vector_defaults.phs')
    args = parser.parse_args()
    sdk, root = args.sdk.resolve(), args.output.resolve()
    root.mkdir(parents=True)
    data = inventory(sdk)
    (root / 'inventory.json').write_text(json.dumps(data, indent=2))
    revision = subprocess.run(['git', 'rev-parse', 'HEAD'], cwd=HERE, capture_output=True, text=True)
    report = dict(sdk=str(sdk), revision=revision.stdout.strip() or 'unversioned', policy='shared', seed='fixed-5-2',
                  target=json.loads((sdk / 'compiler/metadata/installed-target.json').read_text())['triple'],
                  registry=hashlib.sha256((sdk / 'compiler/generated/types/registry.php').read_bytes()).hexdigest(),
                  flags={'debug': '-O0 -g', 'release': '-O2'}, gaps=gaps(data), results=[], untested=[])
    if report['gaps']:
        (root / 'report.json').write_text(json.dumps(report, indent=2))
        raise SystemExit(f"Uncovered registry changes: {report['gaps']}")
    focused = {case['name'] for case in cases(data, False, args.json_source.read_text())}
    for case in cases(data, True, args.json_source.read_text()):
        if args.only and case['name'] not in args.only:
            report['untested'].append(case['name'])
            continue
        if not args.only and not args.full and case['name'] not in focused:
            report['untested'].append(case['name'])
            continue
        try:
            observe(sdk, root, case)
        except (OSError, subprocess.SubprocessError, AssertionError) as error:
            case.update(status='failed', problem=str(error))
        report['results'].append(case)
        (root / 'report.json').write_text(json.dumps(report, indent=2))
        print(case['name'], case['status'], case.get('stage'), flush=True)
    if args.only and set(args.only) - {case['name'] for case in report['results']}:
        parser.error('Unknown case selection')
    if not report['results'] or any(case['status'] == 'failed' for case in report['results']):
        raise SystemExit(1)


if __name__ == '__main__':
    main()

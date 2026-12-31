"""Contract-driven PHS witnesses. No compiler results are used to choose a verdict."""
from dataclasses import dataclass

PRODUCERS = (
    'literal', 'local', 'parameter', 'field', 'index', 'function', 'reference', 'callable',
    'operator', 'conversion', 'conditional', 'match', 'coalesce', 'assignment', 'compound',
    'conditional_assignment', 'prefix', 'postfix', 'construction', 'generic', 'throw', 'await',
)
CONSUMERS = (
    'discard', 'initializer', 'rhs', 'return', 'argument', 'readonly', 'mutable',
    'operator', 'cast', 'condition', 'field_receiver', 'index_receiver', 'key',
    'callable_target', 'assignment', 'compound', 'update', 'loop',
)
DEPTHS = (1, 2, 4, 8, 16, 32, 64)
REFERENCES = {'readonly', 'mutable'}
WRITES = {'assignment', 'compound', 'update'}
RECEIVERS = {'field_receiver', 'index_receiver', 'callable_target'}

# specs/expression_evaluation.md, Assignment and update results and Selection.
# The whole fields below are on a named shared owner. The indexed operands
# support replacement, but cannot lend a stable address to a call.
BORROWABLE = {'local', 'parameter', 'field', 'reference', 'conditional', 'match'}
WRITABLE = BORROWABLE | {'index', 'coalesce', 'assignment', 'compound', 'conditional_assignment', 'prefix'}
ERROR = {
    'readonly': 'Reference argument requires stable variable storage',
    'mutable': 'Reference argument requires stable variable storage',
    'assignment': 'Assignment requires a writable destination',
    'compound': 'Assignment requires a writable destination',
    'update': 'Update requires a writable destination',
    'field_receiver': 'Member reads are not supported',
    'index_receiver': 'Indexed read requires',
    'callable_target': 'Invocation requires an owned callable',
}

MODEL = """
class Box { public int $n=3; }
function choose():bool {echo "C"; return true;}
function key_once():int {echo "K"; return 0;}
function three():int {echo "F"; return 3;}
function seven():int {echo "S"; return 7;}
function &borrow(int &$n):int {echo "R"; return $n;}
function forward<T>(T $n):T {return $n;}
function print_value(int $n):void {echo "V",$n;}
function read_slot(const int &$n):void {echo "R",$n;}
function bump(int &$n):void {echo "M",$n; $n+=4;}
"""

# Expression, trace before delivery, setup, observable slot and post-evaluation value.
SCALARS = {
    'literal': ('3', '', '', '$x', 3),
    'local': ('$x', '', '', '$x', 3),
    'parameter': ('$p', '', '', '$p', 3),
    'field': ('$box->n', '', '$box=new Box();', '$box->n', 3),
    'index': ('$items[key_once()]', 'K', '$items vector<int>=[3];', '$items[0]', 3),
    'function': ('three()', 'F', '', '$x', 3),
    'reference': ('borrow($x)', 'R', '', '$x', 3),
    'callable': ('($op)()', 'F', '', '$x', 3),
    'operator': ('three()+0', 'F', '', '$x', 3),
    'conversion': ('(int)three()', 'F', '', '$x', 3),
    'conditional': ('choose() ? $x : $p', 'C', '', '$x', 3),
    'match': ('match(key_once()) { 0 => $x, default => $p }', 'K', '', '$x', 3),
    'coalesce': ('$table[key_once()] ?? $x', 'K', '$table hash<int,int>=[];', '$x', 3),
    'assignment': ('$x=three()', 'F', '$x=1;', '$x', 3),
    'compound': ('$x+=three()', 'F', '$x=0;', '$x', 3),
    'conditional_assignment': ('$table[key_once()] ??= three()', 'KF', '$table hash<int,int>=[];', '$table[0]', 3),
    'prefix': ('++$x', '', '$x=2;', '$x', 3),
    'postfix': ('$x++', '', '', '$x', 4),
    'generic': ('forward<int>(three())', 'F', '', '$x', 3),
    'await': ('await delayed()', 'AB', '', '$x', 3),
}
# Statement, visible trace, replacement value if the consumer commits a write.
USES = {
    'discard': ('@;', '', None),
    'initializer': ('$answer int=@; echo $answer;', '3', None),
    'rhs': ('$out int=0; $out=@; echo $out;', '3', None),
    'return': ('return @;', '', None),
    'argument': ('print_value(@);', 'V3', None),
    'readonly': ('read_slot(@);', 'R3', None),
    'mutable': ('bump(@);', 'M3', 7),
    'operator': ('echo 10-@;', '7', None),
    'cast': ('echo (string)@;', '3', None),
    'condition': ('if (@) {echo "Y";}', 'Y', None),
    'field_receiver': ('echo @->n;', '3', None),
    'index_receiver': ('echo @[key_once()];', 'K3', None),
    'key': ('$lookup hash<int,int>=[3=>7]; echo $lookup[@];', '7', None),
    'callable_target': ('echo @();', 'F3', None),
    'assignment': ('@=seven();', 'S', 7),
    'compound': ('@+=seven();', 'S', 10),
    'update': ('echo @++;', '3', 4),
    'loop': ('for ($i int=0; $i<1; @) {echo "L"; $i++;}', 'L', None),
}


@dataclass(frozen=True)
class Case:
    name: str
    declarations: str
    main: str
    expected: str = ''
    error: str = ''
    reason: str = ''

    @property
    def verdict(self):
        return 'reject' if self.error else 'execute'

    @property
    def asynchronous(self):
        return self.name.startswith(('await.', 'async_control.'))


def scalar(p, c):
    expr, effects, setup, slot, final = SCALARS[p]
    statement, output, commit = USES[c]
    error = reason = ''
    if c in REFERENCES and p not in BORROWABLE:
        # Even a continued write through a collection slot cannot lend its address.
        if p in ('assignment', 'compound', 'prefix'):
            setup += '$items vector<int>=[2];'
            expr = {'assignment': '$items[key_once()]=three()', 'compound': '$items[key_once()]+=three()',
                    'prefix': '++$items[key_once()]'}[p]
        error, reason = ERROR[c], 'No stable whole slot for this borrow'
    elif c in WRITES and p not in WRITABLE:
        error, reason = ERROR[c], 'No replacement permission on this result'
    elif c in RECEIVERS:
        error, reason = ERROR[c], 'The numeric result lacks the requested receiver capability'
    name = f'probe_{p}_{c}'
    params, args = ('int $p', '8') if p != 'parameter' else ('int $p', '3')
    if p == 'callable':
        params, args = 'callback<int> $op', 'three(...)'
    if p == 'await':
        params = args = ''
    head = f'function {name}({params}):int'
    call = f'{name}({args})'
    if p == 'await':
        head, call = 'async ' + head, 'await ' + call
    statement = statement.replace('@', f'({expr})')
    trace = (output + effects if c == 'loop' else effects + output)
    if c == 'return':
        trace += '3'
    else:
        statement += f' return {slot};'
        trace += str(commit if commit is not None else final)
    source = f'{head} {{ $x int=3; {setup} {statement} }}'
    return Case(f'{p}.{c}', source, f'echo ({call});', '' if error else trace, error, reason)


CREATED = """
class Created { public int $n=3; public function __construct() {echo "N";} }
function accept_created(Created $x):void {echo "V",$x->n;}
function read_created(const Created &$x):void {echo $x->n;}
function write_created(Created &$x):void {$x=new Created();}
function make_created():Created {return new Created();}
"""


def construction(c):
    cases = {
        'discard': ('@;', 'N'), 'initializer': ('$a Created=@;echo $a->n;', 'N3'),
        'rhs': ('$a ?Created=null;$a=@;echo $a->n;', 'N3'),
        'return': ('echo make_created()->n;', 'N3'), 'argument': ('accept_created(@);', 'NV3'),
        'readonly': ('read_created(@);', ''), 'mutable': ('write_created(@);', ''),
        'operator': ('if (@ !== null) {echo "Y";}', 'NY'),
        'cast': ('echo (int)@;', ''), 'condition': ('if (@) {echo "Y";}', 'NY'),
        'field_receiver': ('echo @->n;', 'N3'), 'key': ('$a vector<int>=[3];echo $a[@];', ''),
        'loop': (USES['loop'][0], 'LN'),
    }
    source, expected = cases.get(c, (USES[c][0], ''))
    error = '' if expected else {'key': 'Vector index requires', 'cast': 'Unsupported explicit conversion'}.get(c, ERROR.get(c))
    return Case('construction.' + c, CREATED, source.replace('@', '(new Created())'), expected, error,
                'Fresh shared owner with no enclosing writable slot' if error else '')


# Tailor the payload to the receiver operation. Arithmetic results have
# deliberately incompatible scalar witnesses in scalar().
RECEIVER_TYPES = {
    'field_receiver': ('Box', 'new Box()', '->n', '3'),
    'index_receiver': ('vector<int>', '[3]', '[key_once()]', 'K3'),
    'callable_target': ('function<int()>', 'three(...)', '()', 'F3'),
}


def receiver(p, c):
    typ, initial, use, trace = RECEIVER_TYPES[c]
    suffix = p + '_' + c.replace('_', '')
    name = f'probe_{p}_{c}'
    source = f'$a {typ}={initial};'
    params, args, helper = '', '', ''
    expr, prefix = {
        'local': ('$a', ''), 'parameter': ('$value', ''), 'field': ('$box->value', ''),
        'index': ('$items[key_once()]', 'K'), 'function': (f'make_{suffix}()', 'P'),
        'reference': (f'borrow_{suffix}($a)', 'R'), 'callable': ('($factory)()', 'P'),
        'conditional': ('choose() ? $a : $a', 'C'),
        'match': ('match(key_once()) {0=>$a,default=>$a}', 'K'),
        'coalesce': ('$map[key_once()] ?? $a', 'K'),
        'assignment': ('$b=$a', ''), 'conditional_assignment': ('$map[key_once()] ??= $a', 'K'),
        'generic': (f'forward<{typ}>($a)', ''), 'await': (f'await wait_{suffix}()', 'AB'),
    }[p]
    if p == 'parameter':
        params, args = f'{typ} $value', '$value'
    elif p == 'field':
        helper = f'class Holder_{suffix} {{ public {typ} $value; public function __construct({typ} $v) {{$this->value=$v;}} }}'
        source += f'$box=new Holder_{suffix}($a);'
    elif p == 'index':
        source += f'$items vector<{typ}>=[$a];'
    elif p in ('function', 'callable'):
        helper = f'function make_{suffix}():{typ} {{echo "P"; $v {typ}={initial};return $v;}}'
        if p == 'callable':
            params, args = f'callback<{typ}> $factory', f'make_{suffix}(...)'
    elif p == 'reference':
        helper = f'function &borrow_{suffix}({typ} &$v):{typ} {{echo "R";return $v;}}'
    elif p in ('coalesce', 'conditional_assignment'):
        source += f'$map hash<{typ},int>=[];'
        if p == 'conditional_assignment':
            # First miss publishes the result. A second lookup must skip the observable fallback.
            helper = f'function fallback_{suffix}():{typ} {{echo "X"; $v {typ}={initial};return $v;}}'
            source += f'echo ({expr}){use};'
            prefix += trace + 'K'
            expr = f'$map[key_once()] ??= fallback_{suffix}()'
    elif p == 'assignment':
        source += f'$b {typ}={initial};'
    elif p == 'await':
        helper = f'async function wait_{suffix}():{typ} {{echo "A";await async_sleep_ms(1);echo "B";$v {typ}={initial};return $v;}}'
    head = 'async ' if p == 'await' else ''
    decl = f'{helper}\n{head}function {name}({params}):int {{ {source} return ({expr}){use}; }}'
    init = f'$value {typ}={initial};' if p == 'parameter' else ''
    if p == 'await' and c == 'callable_target':
        return Case(f'{p}.{c}', decl, f'echo (await {name}());',
                    error='Unpublished async result: function<int64()>',
                    reason='Neither profile publishes owned callables as task results')
    if p == 'reference' and c == 'callable_target':
        # The owned callable parameter contract excludes writable reference inputs.
        return Case(f'{p}.{c}', decl, f'echo {name}();',
                    error='Owned callable parameters require a value or readonly input without a default',
                    reason='A writable reference to the owned callable itself is unavailable')
    return Case(f'{p}.{c}', decl, f'{init}echo ({head.replace("async", "await")}{name}({args}));', prefix + trace)


def throwing(c):
    # A terminating arm contributes neither value nor storage. The typed arm
    # supplies the consumer's ordinary contract and must never be reached.
    typ, initial, _, _ = RECEIVER_TYPES.get(c, ('int', '3', '', ''))
    stmt = USES[c][0].replace('@', '(choose() ? throw Exception::make("stop") : $safe)')
    body = f'$safe {typ}={initial}; try {{ {stmt} echo "late"; }} catch(Exception $error) {{echo "X";}}'
    if c == 'return':
        body = body.replace(' echo "late";', '')
    return Case('throw.' + c, f'function throwing_{c}():int {{ {body} return 0; }}',
                f'throwing_{c}();', ('L' if c == 'loop' else '') + 'CX')


def intersection(p, c):
    if p == 'construction':
        return construction(c)
    if p == 'throw':
        return throwing(c)
    if c in RECEIVERS:
        if p == 'literal' and c == 'index_receiver':
            return Case('literal.index_receiver', '', 'echo ("abc")[key_once()];', 'K97')
        if p not in {'literal', 'operator', 'conversion', 'compound', 'prefix', 'postfix'}:
            return receiver(p, c)
    return scalar(p, c)


def async_controls(cases, cooperative):
    """Keep the original payload restriction distinct from adjacent supported uses."""
    names = {case.name for case in cases}
    if 'await.callable_target' in names:
        yield Case('async_control.callable_selection', '',
                   '$a function<int()>=three(...);$b function<int()>=seven(...);'
                   'echo ((await delayed()) ? $a : $b)();', 'ABF3')
    if cooperative and 'await.key' in names:
        yield Case('async_control.unsupported_key_storage',
                   'async function unsupported_key():int { $items vector<Box>=[new Box()];'
                   '$item Box=$items[await delayed()];return $item->n; }',
                   'echo await unsupported_key();',
                   error='Cooperative await cannot retain indexed storage of type vector<Box>',
                   reason='The cooperative frame cannot retain a vector of application owners')

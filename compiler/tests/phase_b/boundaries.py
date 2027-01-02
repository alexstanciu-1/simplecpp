"""Phase B carrier, specialization and output boundaries on the numeric SDK."""
from pathlib import Path
import sys

from support import reject_case, run_case


def carrier(payload, *, checked):
    """Distinguish a present zero from an absent or failed payload."""
    generic = payload != 'int16'
    binder = '<T>' if generic else ''
    constraint = ' where T: Integer' if generic else ''
    argument = 'T' if generic else payload
    binding = '<int>' if generic else ''
    vector = payload == 'vector<T>'
    wrapper = f'result<{payload}>' if checked else f'?{payload}'
    missing = 'new Exception("bad")' if checked else 'null'
    observe = 'is_success' if checked else 'isset'
    return f"""
function collect{binder}({argument} $x, bool $ok): {wrapper}{constraint} {{
    if (!$ok) return {missing};
    return {'[$x]' if vector else '$x'};
}}
$yes = collect{binding}(0, true);
$no = collect{binding}(0, false);
if (!{observe}($yes) || {observe}($no)) return 1;
$value {payload.replace('T', 'int')} = $yes;
echo {'$value[0]' if vector else '$value'};
"""


ADAPTER = """
#[Specialize]
function twice<T>(T $x): T where T: Integer { return $x + $x; }
function calculate<T>(T $x): T where T: Integer { return twice<T>($x); }
echo calculate<uint8>(130), "|", calculate<uint16>(130);
"""

MOVE = """
$b = string_parts_builder_create();
$c = move($b);
echo string_parts_builder_capacity($c);
"""

IMPLICIT = """
function parts(): string_parts_builder {
    $b = string_parts_builder_create();
    string_parts_builder_append_string($b, "kept");
    return $b;
}
$c = parts();
echo string_parts_builder_to_string($c);
"""


def output(mode, expression):
    marker = '#[Specialize]' if mode == 'specialized' else ''
    generic = mode != 'ordinary'
    binder = '<T>' if generic else ''
    constraint = ' where T: Integer' if generic else ''
    word = 'T' if generic else 'uint8'
    binding = '<uint8>' if generic else ''
    return f"""
{marker}
function display{binder}({word} $x, {word} $y): void{constraint} {{
    echo {expression};
}}
display{binding}(130, 130);
"""


def main(sdk: Path):
    # Matching diagnostics pin open gaps until each becomes an execution test.
    for checked in (False, True):
        run_case(sdk, carrier('vector<T>', checked=checked), '0')
        wrapper = 'result<T>' if checked else 'nullable<T>'
        reject_case(sdk, carrier('T', checked=checked), f'Unavailable runtime specialization: {wrapper}')
    run_case(sdk, carrier('int16', checked=False), '0')
    reject_case(sdk, carrier('int16', checked=True), 'Unavailable runtime specialization: result<int16>')
    reject_case(sdk, ADAPTER, 'Shared generic call requires a physical adapter for specialized target: twice')

    run_case(sdk, IMPLICIT, 'kept')
    run_case(sdk, MOVE, '0')
    for builder in ('string_parts_builder', 'text_builder'):
        source = IMPLICIT.replace('string_parts_builder', builder)
        run_case(sdk, source.replace('return $b;', 'return move($b);'), 'kept')
        local = source.replace('return $b;', '$other=move($b); return $other;')
        run_case(sdk, local, 'kept')

    for expression, expected in (('$x', '130'), ('$x + $y', '4')):
        run_case(sdk, output('ordinary', expression), expected)
        for mode in ('shared', 'specialized'):
            reject_case(sdk, output(mode, expression),
                        'Echo requires a printable scalar or Stringable value; received T')
    for mode in ('ordinary', 'shared', 'specialized'):
        run_case(sdk, output(mode, '(int)($x + $y)'), '4')


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())

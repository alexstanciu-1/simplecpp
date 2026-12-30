"""Generate a typed Customer walk for a source-local consumer from the verified plan."""

import argparse
import json
from pathlib import Path


CALLBACKS = {'int64': 'word', 'bool_t': 'flag', 'string': 'text'}


def generate(plan, names):
    output = []
    for index, node in reversed(list(enumerate(plan))):
        if not node['known']:
            continue
        assert not node['nullable_owner'], node
        name = names[node['path']]
        output.extend([
            f'function traverse_customer_{index}(const {name} &$value, SelectorSink $sink, string $field, int $index): void {{',
            f'    $sink->begin_object($field, $index, "{node["type"]}");',
        ])
        for field, child in node['children'].items():
            selected = plan[child]
            reference = f'$value->{field}'
            if selected['sequence']:
                output.extend([
                    f'    $length_{child} = count({reference});',
                    f'    $sink->begin_sequence("{field}", $length_{child});',
                    f'    for ($position_{child} = 0; $position_{child} < $length_{child}; ++$position_{child}) {{',
                    f'        $item_{child} = {reference}[$position_{child}];',
                ])
                reference = f'$item_{child}'
                prefix = '        '
                position = f'$position_{child}'
            else:
                prefix = '    '
                position = '-1'
            if selected['known']:
                if not selected['sequence']:
                    output.append(f'{prefix}$item_{child} = {reference};')
                    reference = f'$item_{child}'
                output.append(f'{prefix}traverse_customer_{child}({reference}, $sink, "{field}", {position});')
            else:
                output.append(f'{prefix}$sink->{CALLBACKS[selected["type"]]}("{field}", {position}, {reference});')
            if selected['sequence']:
                output.extend(['    }', '    $sink->end_sequence();'])
        output.extend(['    $sink->end_object();', '}', ''])
    return '\n'.join(output)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for argument in ('plan', 'names', 'output'):
        parser.add_argument(argument, type=Path)
    args = parser.parse_args()
    args.output.write_text(generate(json.loads(args.plan.read_bytes()), json.loads(args.names.read_bytes())))

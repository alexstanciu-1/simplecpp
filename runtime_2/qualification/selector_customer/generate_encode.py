"""Render typed Simple C++ projections for the selected Customer encode witness."""

import json
from pathlib import Path
import sys


SCALARS = {'bool_t': 'bool', 'int64': 'int', 'string': 'string'}


def encode_source(plan):
    declarations = []
    functions = []
    for index, node in reversed(list(enumerate(plan))):
        if not node['known']:
            continue
        assert not node['nullable_owner'], node
        projection = f'CustomerSelection{index}'
        declarations.append(f'data struct {projection} {{')
        body = [f'function select_customer_{index}(const {node["type"]} &$source): {projection} {{']
        fields = []
        for field, child in node['children'].items():
            fact = plan[child]
            result = f'$source->{field}'
            if fact['known']:
                result_type = f'CustomerSelection{child}'
                result = f'$selected_{child}'
                if fact['sequence']:
                    result_type = f'vector<{result_type}>'
                    body.extend([
                        f'    {result} {result_type} = [];',
                        f'    foreach ($source->{field} as $element_{child}) {{',
                        f'        {result}[] = select_customer_{child}($element_{child});',
                        '    }',
                    ])
                    result = f'move({result})'
                else:
                    body.extend([
                        f'    $input_{child} {fact["type"]} = $source->{field};',
                        f'    {result} {result_type} = select_customer_{child}($input_{child});',
                    ])
            else:
                result_type = SCALARS[fact['type']]
                if fact['sequence']:
                    result_type = f'vector<{result_type}>'
            declarations.append(f'    public readonly {result_type} ${field};')
            fields.append(f'{field}: {result}')
        declarations.append('}')
        body.extend([f'    $selected {projection} = {{{", ".join(fields)}}};', '    return $selected;', '}'])
        functions.extend(body)

    wrapper = [
        'function encode_selected_customer_fixture(const Customer &$customer): result<string> {',
        '    $projection CustomerSelection0 = select_customer_0($customer);',
        '    return json_encode($projection);',
        '}',
        'export function fixture_encode_customer(const string &$input): result<string> {',
        '    $decoded = json_decode_as<Customer>($input);',
        '    if (!is_success($decoded)) return $decoded->error();',
        '    $customer Customer = $decoded;',
        '    return encode_selected_customer_fixture($customer);',
        '}',
    ]
    return '\n'.join([*declarations, *functions, *wrapper, ''])


if __name__ == '__main__':
    Path(sys.argv[2]).write_text(encode_source(json.loads(Path(sys.argv[1]).read_bytes())))

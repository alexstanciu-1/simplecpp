from pathlib import Path
import json
import re
import sys

plan = json.loads(Path(sys.argv[1]).read_bytes())
scalar_readers = {'string': ('string', 'read_string'), 'int64': ('int', 'read_integer'), 'bool_t': ('bool', 'read_boolean')}
pieces = [Path(sys.argv[2]).read_text()]
export_name = sys.argv[4] if len(sys.argv) > 4 else 'project_customer'
assert re.fullmatch(r'[A-Za-z_][A-Za-z0-9_]*', export_name)


def nullable(node):
    return node['nullable_owner'] or node['type'].startswith('nullable<')


def present_value(index):
    node = plan[index]
    read = f'read_projection_{index}($reader)'
    if node['sequence']:
        return 'mixed', f'read_sequence_{index}($reader)'
    if node['known']:
        return 'mixed', read
    type_name, method = scalar_readers[node['type'].removeprefix('nullable<').removesuffix('>')]
    return type_name, f'$reader->{method}()'


def value(index):
    if nullable(plan[index]):
        return 'mixed', f'read_nullable_{index}($reader)'
    return present_value(index)


for index, node in enumerate(plan):
    if nullable(node):
        assert not node['sequence'], node
        assert node['nullable_owner'] or node['type'] in ('nullable<int64>', 'nullable<string>'), node
        type_name, read = present_value(index)
        pieces.extend([
            f'function read_nullable_{index}(const json_pull_reader &$reader): result<mixed> {{',
            '    $kind_result = $reader->kind();',
            '    if (!is_success($kind_result)) return $kind_result->error();',
            '    $kind string = $kind_result;',
            '    if ($kind === "null") {',
            '        $read_null = $reader->read_null();',
            '        if (!is_success($read_null)) return $read_null->error();',
            '        $boxed mixed = null;',
            '        return $boxed;',
            '    }',
            f'    $read = {read};',
            '    if (!is_success($read)) return $read->error();',
            f'    $value {type_name} = $read;',
            '    $boxed mixed = $value;',
            '    return $boxed;',
            '}',
        ])
    if node['sequence']:
        if node['known']:
            type_name, read = 'mixed', f'read_projection_{index}($reader)'
        else:
            type_name, method = scalar_readers[node['type']]
            read = f'$reader->{method}()'
        pieces.extend([
            f'function read_sequence_{index}(const json_pull_reader &$reader): result<mixed> {{',
            '    $opened = $reader->begin_array();',
            '    if (!is_success($opened)) return $opened->error();',
            '    $items mixed = [];',
            '    while (true) {',
            '        $next = $reader->next_element();',
            '        if (!is_success($next)) return $next->error();',
            '        $more bool = $next;',
            '        if (!$more) break;',
            f'        $read = {read};',
            '        if (!is_success($read)) return $read->error();',
            f'        $item {type_name} = $read;',
            '        $items[] = $item;',
            '    }',
            '    return $items;',
            '}',
        ])
    if not node['known']:
        continue

    pieces.extend([
        f'function read_projection_{index}(const json_pull_reader &$reader): result<mixed> {{',
        '    $opened = $reader->begin_object();',
        '    if (!is_success($opened)) return $opened->error();',
    ])
    ordered = list(node['children'].items())
    for name, child in ordered:
        pieces.append(f'    $seen_{child} = false;')
        pieces.append(f'    $field_{child} mixed = null;')
    pieces.extend([
        '    while (true) {',
        '        $next = $reader->next_property();',
        '        if (!is_success($next)) return $next->error();',
        '        $more bool = $next;',
        '        if (!$more) break;',
        '        $name_result = $reader->property_name();',
        '        if (!is_success($name_result)) return $name_result->error();',
        '        $name string = $name_result;',
    ])
    for name, child in ordered:
        type_name, read = value(child)
        pieces.extend([
            f'        if ($name === {json.dumps(name)}) {{',
            f'            $read_{child} = {read};',
            f'            if (!is_success($read_{child})) return $read_{child}->error();',
            f'            $value_{child} {type_name} = $read_{child};',
            f'            $field_{child} = $value_{child};',
            f'            $seen_{child} = true;',
            '            continue;',
            '        }',
        ])
    skipped = [name for name in node['known'] if name not in node['children']]
    if skipped:
        condition = ' || '.join(f'$name === {json.dumps(name)}' for name in skipped)
        pieces.extend([
            f'        if ({condition}) {{',
            '            $ignored = skip_projection_value($reader);',
            '            if (!is_success($ignored)) return $ignored->error();',
            '            continue;',
            '        }',
        ])
    pieces.extend([
        '        $message string = "unknown field";',
        '        $rejected = $reader->reject($message);',
        '        return $rejected->error();',
        '    }',
    ])
    if index == 0:
        pieces.extend([
            '    $finished = $reader->finish_document();',
            '    if (!is_success($finished)) return $finished->error();',
        ])
    for name, child in ordered:
        if node['known'][name]:
            pieces.extend([
                f'    if (!$seen_{child}) {{',
                f'        $missing_{child} string = {json.dumps("missing required field: " + name)};',
                f'        $required_{child} = $reader->reject($missing_{child}); return $required_{child}->error();',
                '    }',
            ])
    pieces.extend([
        '    $view mixed = json_decode_mixed("{}");',
    ])
    for name, child in ordered:
        pieces.append(f'    if ($seen_{child}) $view[{json.dumps(name)}] = $field_{child};')
    pieces.extend(['    return $view;', '}'])

pieces.extend([
    f'export function {export_name}(const string &$input): result<mixed> {{',
    '    $reader = json_pull_reader_create();',
    '    $file string = "";',
    '    $started = $reader->start($input, $file, 128);',
    '    if (!is_success($started)) return $started->error();',
    '    return read_projection_0($reader);',
    '}',
])
Path(sys.argv[3]).write_text('\n'.join(pieces) + '\n')

"""Generate typed decode and detached consumer operations for the shallow Invoice selection."""

import json


ROOT = 'InvoiceProjection'
EXPORT = 'typed_invoice_projection'
EMPTY_CHILD = 'InvoiceDeliveryNoteProjection'
CELLS = {
    'nullable<int64>': ('InvoiceWordCell', '?int', 'int', 'read_integer'),
    'nullable<string>': ('InvoiceNullableTextCell', '?string', 'string', 'read_string'),
    'string': ('InvoiceTextCell', 'string', 'string', 'read_string'),
    'DeliveryNoteData': ('InvoiceDeliveryNoteCell', '?' + EMPTY_CHILD, EMPTY_CHILD, None),
}


def selected(plan):
    root = plan[0]
    assert root['type'] == 'InvoiceData' and not root['sequence']
    for name, child in root['children'].items():
        node = plan[child]
        assert node['path'] == name and not node['sequence'] and not node['children']
        assert not root['known'][name], 'The shallow Invoice fixture has no required selected field'
        assert node['nullable_owner'] == (node['type'] == 'DeliveryNoteData')
        yield name, node, CELLS[node['type']]


def property_loop():
    return [
        '    $opened = $reader->begin_object();',
        '    if (!is_success($opened)) return $opened->error();',
        '    while (true) {',
        '        $next = $reader->next_property();',
        '        if (!is_success($next)) return $next->error();',
        '        $more bool = $next;',
        '        if (!$more) break;',
        '        $name_result = $reader->property_name();',
        '        if (!is_success($name_result)) return $name_result->error();',
        '        $name string = $name_result;',
    ]


def skip_unselected(node):
    known = [json.dumps(name) for name in node['known'] if name not in node['children']]
    lines = []
    if known:
        lines.extend([
            '        if (' + ' || '.join(f'$name === {name}' for name in known) + ') {',
            '            $ignored = skip_projection_value($reader);',
            '            if (!is_success($ignored)) return $ignored->error();',
            '            continue;',
            '        }',
        ])
    return lines + [
        '        $message string = "unknown field";',
        '        $error = $reader->reject($message);',
        '        return $error->error();',
        '    }',
    ]


def read_value(name, value_type, payload_type, method):
    lines = [f'        if ($name === {json.dumps(name)}) {{']
    if value_type.startswith('?'):
        lines.extend([
            '            $token = $reader->kind();',
            '            if (!is_success($token)) return $token->error();',
            '            $kind string = $token;',
            '            if ($kind === "null") {',
            '                $null_read = $reader->read_null();',
            '                if (!is_success($null_read)) return $null_read->error();',
            f'                $seen_{name} = true;',
            '                continue;',
            '            }',
        ])
    operation = f'$reader->{method}()' if method else 'read_empty_delivery_note($reader)'
    lines.extend([
        f'            $read = {operation};',
        '            if (!is_success($read)) return $read->error();',
        f'            $payload {payload_type} = $read;',
        f'            $value_{name} = $payload;',
        f'            $seen_{name} = true;',
        '            continue;',
        '        }',
    ])
    return lines


def generate(plan, skip):
    fields = list(selected(plan))
    owner, = [node for _, node, _ in fields if node['nullable_owner']]
    declarations = [f'export data struct {EMPTY_CHILD} {{}}']
    for cell, value_type, _, _ in CELLS.values():
        declarations.extend([
            f'export data struct {cell} {{',
            '    public readonly bool $Seen;',
            f'    public readonly {value_type} $Value;',
            '}',
        ])
    declarations.extend([
        f'export data struct {ROOT} {{',
        *(f'    public readonly {cell} ${name};' for name, _, (cell, _, _, _) in fields),
        '}',
    ])
    shallow = [
        f'function read_empty_delivery_note(const json_pull_reader &$reader):result<{EMPTY_CHILD}> {{',
        *property_loop(), *skip_unselected(owner),
        f'    $value {EMPTY_CHILD} = {{}};',
        '    return $value;',
        '}',
    ]
    body = [
        f'export function {EXPORT}(const string &$input):result<{ROOT}> {{',
        '    $reader = json_pull_reader_create();',
        '    $file string = "";',
        '    $started = $reader->start($input, $file, 128);',
        '    if (!is_success($started)) return $started->error();',
    ]
    for name, _, (_, value_type, _, _) in fields:
        initial = 'null' if value_type.startswith('?') else '""'
        body.extend([f'    $seen_{name} = false;', f'    $value_{name} {value_type} = {initial};'])
    body.extend(property_loop())
    for name, _, (_, typ, payload, method) in fields:
        body.extend(read_value(name, typ, payload, method))
    body.extend(skip_unselected(plan[0]))
    body.extend([
        '    $finished = $reader->finish_document();',
        '    if (!is_success($finished)) return $finished->error();',
    ])
    for name, _, (cell, _, _, _) in fields:
        body.append(f'    $field_{name} {cell} = {{Seen:$seen_{name}, Value:$value_{name}}};')
    members = ', '.join(f'{name}:$field_{name}' for name, *_ in fields)
    body.extend([f'    $projection {ROOT} = {{{members}}};', '    return $projection;', '}'])
    return '\n'.join([*declarations, skip, *shallow, *body, ''])


def generate_consumer(plan):
    fields = list(selected(plan))
    encode = [
        f'function encode_invoice(const {ROOT} &$view):string {{',
        '    $out string = "{";',
        '    $separator string = "";',
    ]
    walk = [
        f'function traverse_invoice(const {ROOT} &$view, const SelectorSink &$sink):void {{',
        f'    $sink->begin_object("", -1, {json.dumps(plan[0]["type"])});',
    ]
    inactive = [f'function verify_invoice_presence(const {ROOT} &$view):void {{']
    for name, node, (_, value_type, payload_type, _) in fields:
        field = json.dumps(name)
        value = f'$value_{name}'
        begin = f'        {value} = $view->{name}->Value;'
        encode.extend([
            f'    if ($view->{name}->Seen) {{',
            f'        $out .= $separator . {json.dumps(chr(34) + name + chr(34) + ":")};',
            '        $separator = ",";',
            begin,
        ])
        walk.extend([f'    if ($view->{name}->Seen) {{', begin])
        if value_type.startswith('?'):
            inactive.extend([
                f'    {value} = $view->{name}->Value;',
                f'    if (!$view->{name}->Seen && {value} !== null) throw new Exception("invalid Invoice projection state");',
            ])
            encode.append(f'        if ({value} === null) $out .= "null";')
            walk.append(f'        if ({value} === null) $sink->null_value({field}, -1);')
        indentation = '        '
        if value_type.startswith('?'):
            encode.append('        else {')
            walk.append('        else {')
            indentation += '    '
        if node['nullable_owner']:
            # Extract the real typed child before entering its empty traversal.
            for lines in (encode, walk):
                lines.append(f'{indentation}$present {EMPTY_CHILD} = {value};')
            encode.append(f'{indentation}$out .= "{{}}";')
            walk.extend([
                f'{indentation}$sink->begin_object({field}, -1, {json.dumps(node["type"])});',
                f'{indentation}$sink->end_object();',
            ])
        elif payload_type == 'int':
            encode.append(f'{indentation}$out .= (string)(int){value};')
            walk.append(f'{indentation}$sink->word({field}, -1, (int){value});')
        else:
            text = f'{value} ?? ""' if value_type.startswith('?') else value
            encode.extend([
                f'{indentation}$text string = {text};',
                f'{indentation}$quoted string = \\json\\encode_string($text);',
                f'{indentation}$out .= $quoted;',
            ])
            walk.append(f'{indentation}$sink->text({field}, -1, {text});')
        for lines in (encode, walk):
            if value_type.startswith('?'):
                lines.append('        }')
            lines.append('    }')
    return '\n'.join([*inactive, '}', *encode, '    return $out . "}";', '}',
                      *walk, '    $sink->end_object();', '}', ''])

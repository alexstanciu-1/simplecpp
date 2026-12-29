"""Generate typed readers for the unchanged explicit Invoice selector."""

import json

from generate_invoice_typed import property_loop, skip_unselected


ROOT = 'InvoiceDeepProjection'
EXPORT = 'typed_invoice_deep_projection'
TEXT = 'InvoiceDeepTextCell'
NOTE = 'InvoiceDeepDeliveryNoteProjection'
ITEM = 'InvoiceDeepItemProjection'

NAMES = {'': ROOT, 'DeliveryNote': NOTE, 'Items': ITEM}
CELLS = {
    'Number': (TEXT, 'string', '""', '$reader->read_string()'),
    'CustomerName': (TEXT, 'string', '""', '$reader->read_string()'),
    'DeliveryNote': ('InvoiceDeepDeliveryNoteCell', '?' + NOTE, 'null', 'read_deep_3($reader)'),
    'Items': ('InvoiceDeepItemsCell', f'vector<{ITEM}>', '[]', 'read_items($reader)'),
    'DeliveryNote.Text': (TEXT, 'string', '""', '$reader->read_string()'),
    'Items.Description': (TEXT, 'string', '""', '$reader->read_string()'),
}


def shape(plan, index):
    node = plan[index]
    for name, child in node['children'].items():
        fact = plan[child]
        assert fact['path'] == '.'.join(filter(None, (node['path'], name)))
        assert (fact['type'], fact['sequence'], fact['nullable_owner']) == {
            'DeliveryNote': ('DeliveryNoteData', False, True),
            'Items': ('InvoiceItemData', True, False),
        }.get(fact['path'], ('string', False, False))
        assert not node['known'][name]
        yield name, fact, CELLS[fact['path']]


def declaration(name, properties):
    return [f'export data struct {name} {{', *(f'    public readonly {typ} ${field};' for field, typ in properties), '}']


def read_branch(name, value_type, operation):
    code = [f'        if ($name === {json.dumps(name)}) {{']
    if name == 'Items':
        return code + [
            f'            $read = {operation};',
            '            if (!is_success($read)) return $read->error();',
            '            $items InvoiceDeepItemsCell = $read;',
            '            $field_Items = $items;',
            '            continue;',
            '        }',
        ]
    if value_type.startswith('?'):
        code.extend([
            '            $kind_read = $reader->kind();',
            '            if (!is_success($kind_read)) return $kind_read->error();',
            '            $kind string = $kind_read;',
            '            if ($kind === "null") {',
            '                $null_read = $reader->read_null();',
            '                if (!is_success($null_read)) return $null_read->error();',
            f'                $seen_{name} = true;',
            '                continue;',
            '            }',
        ])
    payload = value_type.removeprefix('?')
    return code + [
        f'            $read = {operation};',
        '            if (!is_success($read)) return $read->error();',
        f'            $payload {payload} = $read;',
        f'            $value_{name} = $payload;',
        f'            $seen_{name} = true;',
        '            continue;',
        '        }',
    ]


def record_reader(plan, index):
    node = plan[index]
    name = NAMES[node['path']]
    fields = list(shape(plan, index))
    if index == 0:
        body = [
            f'export function {EXPORT}(const string &$input):result<{ROOT}> {{',
            '    $reader = json_pull_reader_create();',
            '    $file string = "";',
            '    $started = $reader->start($input, $file, 128);',
            '    if (!is_success($started)) return $started->error();',
        ]
    else:
        body = [f'function read_deep_{index}(const json_pull_reader &$reader):result<{name}> {{']
    for field, _, (_, typ, initial, _) in fields:
        if field == 'Items':
            body.extend([f'    $no_items vector<{ITEM}> = [];',
                         '    $field_Items InvoiceDeepItemsCell = {Seen:false, Value:move($no_items)};'])
            continue
        body.extend([f'    $seen_{field} = false;', f'    $value_{field} {typ} = {initial};'])
    body.extend(property_loop())
    for field, _, (_, typ, _, operation) in fields:
        body.extend(read_branch(field, typ, operation))
    body.extend(skip_unselected(node))
    if index == 0:
        body.extend([
            '    $finished = $reader->finish_document();',
            '    if (!is_success($finished)) return $finished->error();',
        ])
    for field, _, (cell, _, _, _) in fields:
        if field != 'Items':
            body.append(f'    $field_{field} {cell} = {{Seen:$seen_{field}, Value:$value_{field}}};')
    members = ', '.join(f'{field}:$field_{field}' for field, _, _ in fields)
    return body + [f'    $projection {name} = {{{members}}};', '    return $projection;', '}']


def generate(plan, skip):
    assert [node['path'] for node in plan] == [
        '', 'Number', 'CustomerName', 'DeliveryNote', 'DeliveryNote.Text', 'Items', 'Items.Description',
    ]
    text, note, items = (CELLS[key][:2] for key in ('Number', 'DeliveryNote', 'Items'))
    declarations = []
    for cell, payload in (text, note, items):
        declarations.extend(declaration(cell, [('Seen', 'bool'), ('Value', payload)]))
    for index in (0, 3, 5):
        declarations.extend(declaration(NAMES[plan[index]['path']], [(name, cell) for name, _, (cell, *_) in shape(plan, index)]))
    sequence_reader = f'''function read_items(const json_pull_reader &$reader):result<InvoiceDeepItemsCell> {{
    $opened = $reader->begin_array();
    if (!is_success($opened)) return $opened->error();
    $items vector<{ITEM}> = [];
    while (true) {{
        $next = $reader->next_element();
        if (!is_success($next)) return $next->error();
        $more bool = $next;
        if (!$more) break;
        $read = read_deep_5($reader);
        if (!is_success($read)) return $read->error();
        $item {ITEM} = $read;
        $items[] = $item;
    }}
    $cell InvoiceDeepItemsCell = {{Seen:true, Value:move($items)}};
    return $cell;
}}'''
    return '\n'.join([*declarations, skip, *record_reader(plan, 3), *record_reader(plan, 5),
                      sequence_reader, *record_reader(plan, 0), ''])

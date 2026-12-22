"""Common provider cases for fixed-batch position indexes."""


def cases(php):
    var = '$' if php else ''
    def decl(name, kind):
        return f'{var}{name} {kind}' if php else f'{kind} {name}'
    auto = '' if php else 'auto '
    lines = []
    for i, (kind, first, second) in enumerate((
        ('int64', 42, 7), ('int32', -2147483648, -2147483646),
        ('uint32', 4294967295, 4294967293),
    )):
        ids = f'{var}ids{i}'
        lines += [f'{decl(f"ids{i}", f"vector<{kind}>")} = [{first},{second}];']
        for j, mode in enumerate(('hash', 'direct')):
            table = f'{var}lookup{i}_{j}'
            size = '' if j == 0 else f', {4 * (abs(first-second)+1)}'
            lines.append(f'{auto}{table} = index_positions({ids}, index_strategy::{mode}{size});')
            for value, expected in ((first, 0), (second, 1), (second+1, 23)):
                lines.append(f'if (({table}->find(({kind}){value}) ?? 23) != {expected}) {{return 9;}}')
    # Observably order both calls, and keep an independently stored nullable usable.
    trace = f'{var}trace'
    lines.insert(0, ('function tick(int &$trace, int $digit, int $key): int'
                     if php else 'int tick(int &trace, int digit, int key)') +
                 f' {{ {trace} = {trace} * 10 + {var}digit; return {var}key; }}')
    lines.append(f'{decl("trace", "int")} = 0;')
    for j in (0, 1):
        table = f'{var}lookup0_{j}'
        for key, result, order in ((42, 0, 1), (99, 34, 12)):
            lines.append(f'{trace} = 0;')
            lines.append(f'if (({table}->find(tick({trace}, 1, {key})) ?? tick({trace}, 2, 34)) != {result}) {{return 12;}}')
            lines.append(f'if ({trace} != {order}) {{return 13;}}')
        lines.extend([f'{auto}{var}saved{j} = {table}->find(7);',
                      f'if (({table}->find(99) ?? {var}saved{j}) != 1) {{return 14;}}',
                      f'if (({var}saved{j} ?? 34) != 1) {{return 15;}}'])
    # The direct index owns its table. A later source mutation cannot alter its lookup.
    lines.extend([f'{decl("batch", "vector<int>")} = [];', f'{var}batch[] = 7;',
        f'{auto}{var}independent = index_positions({var}batch, index_strategy::direct, 4);',
        f'{var}batch->clear();', f'if (({var}independent->find(7) ?? 23) != 0) {{return 10;}}'])
    if php:
        lines.insert(0, 'class Row { public int $value; }')
        lines.extend([
            '$keys vector<int> = [42,7,19];',
            '$first = new Row(); $second = new Row(); $third = new Row();',
            '$rows vector<Row> = [$first,$second,$third];',
            '$byId = index_positions($keys, index_strategy::hash);',
            '$rows[$byId->find(7) ?? 99]->value = 81;',
            'if ($rows[1] !== $second || $second->value != 81 || $first->value != 0) {return 11;}',
        ])
    return '\n'.join(lines) + '\nreturn 0;'

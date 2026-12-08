"""Generate executable source cases for the active PHP regex rewrite publication."""
import json


TYPES = {
    'string': 'string', 'vector_string': 'vector<string>', 'hash_string_int64': 'hash<string,int>',
    'hash_string_string': 'hash<string,string>', 'mixed': 'mixed',
}


def rule_operand(shape, first, second):
    a, b = json.dumps(first), json.dumps(second)
    return {
        'string': a, 'vector_string': f'[{a}, {b}]',
        'hash_string_int64': f'[7 => {a}, 1 => {b}]',
        'hash_string_string': f'["last" => {a}, "first" => {b}]',
    }[shape]


def write_rewrite_module(root, work, subject):
    catalog = json.loads((root / 'runtime/generated/prepared.json').read_text())['regex']
    rows = [e for group in ('functions', 'php_exposures') for e in catalog[group].values()
            if e.get('rule_inputs') and (subject == 'all' or e['parameters'][2]['type'] == subject)]
    if not rows:
        raise ValueError(f'No published rewrite signatures for {subject}')
    sources, main, total = [], [], 0
    for row in rows:
        operation = row['overload']
        shape = row['parameters'][2]['type']
        filtered = row['keep_rows'] == 'matched'
        fn = f'{operation}_{shape}_cases'
        name = fn + '.phs'
        sources.append(name)
        main.append(f'if ({fn}() !== 0) {{ return 1; }}')
        lines = [f'function {fn}(): int {{']
        matched = r'"aa\0x"'
        if shape == 'mixed':
            lines += ['    $subject mixed = [];', f'    $subject[7] = {matched};', '    $subject["quiet"] = "qq";']
        else:
            literal = {'string': matched, 'vector_string': f'[{matched}, "qq"]',
                       'hash_string_string': f'["row" => {matched}, "quiet" => "qq"]',
                       'hash_string_int64': f'[7 => {matched}, 1 => "qq"]'}[shape]
            lines.append(f'    $subject {TYPES[shape]} = {literal};')
        output = row['result'].removeprefix('nullable_').removeprefix('result_or_false_')
        for pattern in ['string', *row['rule_inputs']]:
            for replacement in (['string'] if pattern == 'string' else ['string', *row['rule_inputs']]):
                p = rule_operand(pattern, '/a/', '/b/')
                r = rule_operand(replacement, 'b', 'Z')
                for arity in range(row['required_parameters'], len(row['parameters']) + 1):
                    extra = {3: '', 4: ', 1', 5: ', -1, $changes'}[arity]
                    n = 1 if arity == 4 else 2
                    char = 'b' if replacement == 'string' else 'Z'
                    expected = '"' + char * n + 'a' * (2 - n) + r'\0x"'
                    lines += ['    {', '        $changes int = -7;',
                              f'        $out {TYPES[output]} = {operation}({p}, {r}, $subject{extra});']
                    checks = []
                    value = '$out'
                    if shape != 'string':
                        first, second = {'vector_string': ('0', '1'), 'hash_string_int64': ('7', '1'),
                                         'hash_string_string': ('"row"', '"quiet"'), 'mixed': ('7', '"quiet"')}[shape]
                        value = ('$out' if shape != 'mixed' else '(string)$out') + f'[{first}]'
                        checks.append(f'count($out) !== {1 if filtered else 2}')
                        if not filtered:
                            checks.append(f'$out[{second}] !== "qq"')
                    checks.append(f'{value} !== {expected}')
                    if arity == 5:
                        checks.append(f'$changes !== {n * (1 if pattern == "string" else 2)}')
                    label = f'{operation}/{shape}/{pattern}/{replacement}/{arity}'
                    lines += ['        if (' + ' || '.join(checks) + f') {{ echo "{label}"; return 1; }}', '    }']
                    total += 1
        (work / name).write_text('\n'.join([*lines, '    return 0;', '}']) + '\n')
    (work / 'main.phs').write_text('\n'.join([*main, 'return 0;']) + '\n')
    manifest = work / 'module.json'
    manifest.write_text(json.dumps({'name': 'rewrite_shapes', 'general_api': True, 'sources': ['main.phs', *sources],
                                    'dependencies': {'runtime': {'modules': ['regex']}}}))
    return manifest, total

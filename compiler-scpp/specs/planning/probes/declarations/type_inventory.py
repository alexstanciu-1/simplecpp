"""Inventory named PHP and native type slots. Run from the repository root."""
import argparse
from collections import Counter
import csv
import json
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

HERE = Path(__file__).resolve().parent
VERIFIED = 'verified'
KNOWN = 'known mapping to apply'
DECIDE = 'needs a decision'
WIDTH = re.compile(r'u?int(?:8|16|32|64)')
OPEN = {'array', 'mixed', 'object', 'callable', 'iterable', 'never', 'false', 'true', 'T', 'resource'}
SCALAR = {'int', 'float', 'string', 'bool', 'void', 'null', 'self', 'static', 'byte'}


def metadata(path):
    tags = {}
    pattern = r'###:migration_(map:|issue:(\w+):)(?:class:(\w+):)?(?:(?:method|function):(\w+):)?(property|parameter|return|case|constant)(?::([^:\s]+))?:'
    for m in re.finditer(pattern, path.read_text()):
        _, issue, owner, fn, role, name = m.groups()
        if role == 'return':
            key = ('return', owner, fn, '')
        else:
            key = (role, owner, fn, name)
        detail = m.string[m.start():].split('\n', 1)[0].split(' ', 1)[0]
        tags.setdefault(key, []).append((issue or 'mapping', detail))
    return tags


def site_key(key):
    kind, symbol = key.split(' ', 1)
    if kind == 'enum':
        kind, symbol = 'enum case', symbol.removeprefix('case ')
    bare = symbol.rsplit('\\', 1)[-1]
    owner, sep, member = bare.partition('::')
    if not sep:
        owner, member = None, owner
    if kind == 'parameter':
        fn, param = member[:-1].split('($')
        return kind, symbol, ('parameter', owner, fn, param)
    if kind == 'return':
        return kind, symbol, ('return', owner, member, '')
    role = {'field': 'property', 'constant': 'constant', 'enum case': 'case'}[kind]
    return kind, symbol, (role, owner, None, member.lstrip('$'))


def generic(type_name):
    """Split only outer arguments. An inline shape or union can contain nested commas."""
    if '<' not in type_name or not type_name.endswith('>'):
        return type_name, []
    head, tail = type_name[:-1].split('<', 1)
    args = []
    level = start = 0
    for i, char in enumerate(tail):
        if char in '<{(': level += 1
        elif char in '>})': level -= 1
        elif char == ',' and level == 0:
            args.append(tail[start:i])
            start = i + 1
    return head, args + [tail[start:]]


def native_hint(hint, names):
    hint = hint.replace(' ', '')
    if hint.startswith('?'):
        value = native_hint(hint[1:], names)
        return '?' + value if value else ''
    if hint.endswith('|null'):
        value = native_hint(hint[:-5], names)
        return '?' + value if value else ''
    head, args = generic(hint)
    if head in {'list', 'non-empty-list'} and len(args) == 1:
        value = native_hint(args[0], names)
        return f'vector<{value}>' if value else ''
    if head == 'array' and len(args) == 2:
        key, value = (native_hint(arg, names) for arg in args)
        if key in {'string', 'int'} or WIDTH.fullmatch(key):
            return f'hash<{value},{key}>' if value else ''
    if head not in OPEN and (head in names or head in SCALAR or WIDTH.fullmatch(head)) and not args:
        return head
    return ''


def equivalent(a, b):
    # The published native int / float aliases are signed 64-bit / binary64.
    def canon(s):
        return re.sub(r'\bfloat64\b', 'float', re.sub(r'\bint64\b', 'int', s))
    return canon(a) == canon(b)


def provider_capture_positions(symbol, native):
    return native == 'vector<uint32>' and any(symbol.endswith(suffix) for suffix in (
        'provider_syntax::$captures', 'provider_syntax::__construct($captures)', 'pipe_syntax::__construct($captures)'))


# Current nominal alternatives and their source-specific native contracts. Check the
# spelling as well as the site so a future signature edit cannot inherit old evidence.
def reviewed_contract(symbol, php_type, native):
    bare = symbol.rsplit('\\', 1)[-1]
    if native == f'weak<{php_type.lstrip("?")}>' and bare in {
        'method_adaptation::$contract', 'method_adaptation::$implementation',
        'declaration_attribute_entry::$node', 'resolved_attribute_binding::$declaration',
        'ast_interpolation_conversion::$text_formatter', 'ast_cast_expression::$text_formatter',
        'ast_nullsafe_member::$guarded_member',
    }:
        return 'Observer link to the declaring owner'
    if php_type == 'ast_index_path' and native == 'ast_index_store_receiver':
        return 'Shared indexed-store receiver contract'
    if bare == 'ast_keyed_collection_expression::settle_collection($type)' and native == 'type_definition':
        return 'Keyed-initializer capability guard'
    if php_type in {'\\Closure', 'callable'}:
        if (bare in {'Mt_Provisioning::grant($prepare)', 'Mt_Provisioning::batch($prepare)'} and native == 'mt_operand_preparer'
            or bare == 'Mt_Provisioning::batch($with_index)' and native == 'mt_index_preparer'
            or bare == 'Program_Frontend::run($load)' and native == 'callback<source_file,source_unit,hash<source_file,string>>'
            or bare == 'ast_file_node::visit_implementations($visit)' and native == 'function<void(ast_function_declaration)>'):
            return 'Typed synchronous consumer defined by its call sites'
    if php_type == '\\SplObjectStorage' and (bare, native) in {
        ('Dependency_Watches::$observers', 'hash<hash<hash<watch_subscription,uint64>,string>,uint64>'),
        ('Dependency_Watches::$pending', 'hash<dependency_watcher,uint64>'),
        ('Dependency_Watches::$targets', 'watch_target_index'),
        ('Reference_Call_Cycles::$targets', 'watch_target_index'),
        ('Reference_Call_Cycles::__construct($targets)', 'watch_target_index'),
    }:
        return 'Typed subscription, shared reverse index or owning delivery queue'
    for family in ('intersection', 'class_union'):
        if (bare == f'record_type_definition::${family}s' and php_type == '?\\WeakMap'
                and native == f'hash<vector<{family}_cache_slot>,string>'):
            return 'Weak component and result; compare generation identity within the name bucket'
    if ('runtime_overloads::' in bare or 'rewrite_rule_overloads::' in bare) and php_type == 'array' and (
        bare.endswith('($by_arity)') and native == 'hash<hash<runtime_function,string>,uint32>' or
        ('rule_types' in bare and native == 'hash<type_definition,string>')):
        return 'Split homogeneous runtime overload maps'
    return ''


def classify(kind, php, native, fact, notes, names, php_names, symbol):
    pt, _, hint, pm, doc = php
    target = native_hint(hint, names | php_names)
    if pt.startswith('?') and target and not target.startswith('?'):
        target = '?' + target
    if native is None:
        if symbol.startswith('scpp\\compiler\\php_source_path::') and kind == 'enum case':
            return KNOWN, 'Two shared source-path descriptors', 'Established native enum adaptation'
        if kind == 'return' and symbol.endswith('::__construct') and not pt:
            return KNOWN, 'Implicit constructor result', 'Mirror declaration absent at this path'
        return (KNOWN if target or pt.strip('?') in SCALAR or pt.strip('?') in names else DECIDE,
                target or pt, 'Mirror declaration absent at this path; reconcile symbol first')
    nt, _, _, nm, _ = native
    if pt in {'seen_case_labels', 'cpp_declaration_requirements'} and pm == '' and nt == 'array' and nm == '&':
        return KNOWN, pt, 'Replay the named mutable PHP record and its consumers'
    prior = reviewed_contract(symbol, pt, nt)
    if prior and pm == nm:
        return (VERIFIED if fact else KNOWN), nt, prior
    if (symbol.endswith(r'\Preparation::check_encode_schema($leaves)') and
            (pt, hint, pm, nt, nm) == ('array', 'array<class-string<type_definition>,runtime_function>', '',
                                      'const hash<runtime_function,string>', '&')):
        return (VERIFIED if fact else KNOWN), nt, 'Schema recursion borrows the immutable published encoder table'
    if (symbol.endswith(r'\Preparation::rewrite_input($rule_types)') and
            (pt, hint, pm, nt, nm) == ('array', 'array<class-string,type_definition>', '',
                                      'const hash<type_definition,string>', '&')):
        return (VERIFIED if fact else KNOWN), nt, 'Rewrite input borrows the immutable published operand table'
    if pm != nm:
        return DECIDE, '', 'Reference or variadic mode differs'
    if pt.lstrip('?') == r'\WeakMap' and hint == nt and nt.startswith('weak_key_map<'):
        return (VERIFIED if fact else KNOWN), nt, 'Weak owner identity with lazily allocated native storage'
    if symbol.startswith(r'scpp\compiler\cpp_bundle_reservation::') and pt == 'mixed' and hint == nt == 'file_lock_handle':
        return (VERIFIED if fact else KNOWN), nt, 'Scoped descriptor lifetime verified on return and throw'
    if pt == '' and kind == 'return' and symbol.endswith(('::__construct', '::__destruct')):
        if nt in {'', 'void'}:
            return VERIFIED, 'implicit void', 'Lifecycle signature on both source ASTs'
    mappings = [n.partition(':to:')[2] for issue, n in notes if ':to:' in n]
    issues = {i for i, _ in notes} - {'mapping'}
    width = WIDTH.fullmatch(hint.removeprefix('?').removesuffix('|null'))
    if width and pt in {'int', '?int'} and target and not equivalent(nt, target):
        return KNOWN, target, 'PHP inline width hint'
    if fact and provider_capture_positions(symbol, nt):
        return VERIFIED, nt, fact + '; validated byte-position narrowing'
    if nt == 'constant_fact' and pt.startswith('int|float|bool|null'):
        return (VERIFIED if fact else KNOWN), nt, 'Five-state numeric constant contract'
    if pt == 'callable' and nt == 'function<int(ast_node,ast_node)>' and 'Scope_Collection::' in symbol:
        return (VERIFIED if fact else KNOWN), nt, 'Synchronous declaration-order comparator'
    if ('ownership' in issues or re.search(r'\bnon-owning\b', doc, re.I)) and not any(
            t in nt for t in ('weak<', 'detached<', 'uint32', 'uint64', 'weak_hash<')):
        return DECIDE, target, 'Validate ownership and lifetime at this site'
    if target and nt == target and not fact:
        return KNOWN, target, 'Matches PHP hint; native qualification outstanding'
    if nt in {'array', '?array'} and pt.strip('?') in php_names:
        return KNOWN, pt, 'Replay current named PHP declaration and convert its callers'
    if nt in ('array', '?array') or pt == 'array' and not fact:
        if nt == 'array' and target and hint.startswith('list<') and not issues & {'generic', 'ownership'}:
            return KNOWN, target, 'Ordered homogeneous PHP list; native element contract required'
        if issues & {'external_shape', 'generic', 'identity_key', 'nullable', 'union', 'record_shape'} and not mappings:
            return DECIDE, target, 'Boundary, identity or shape needs site-specific qualification'
        if mappings or target:
            return KNOWN, (mappings or [target])[0], 'Explicit mirror mapping or homogeneous PHP hint'
        return DECIDE, '', 'Select a collection, record or boundary contract'
    if fact and target and nt != target and 'weak<' in nt:
        stripped = nt
        while re.search(r'weak<([\w\\]+)>', stripped):
            stripped = re.sub(r'weak<([\w\\]+)>', r'\1', stripped)
        if equivalent(stripped, target):
            return VERIFIED, nt, fact + '; non-owning elements in typed inventory'
    if fact and (equivalent(pt, nt) or equivalent(target, nt) or nt in mappings):
        return VERIFIED, nt, fact
    if fact and nt.startswith(('weak<', 'vector<weak<', 'hash<weak<')) and (
            'ownership' in issues or 'non-owning' in doc.lower() or nt in mappings):
        return VERIFIED, nt, fact + '; documented observer'
    if fact and pt == 'inferred' and kind == 'constant':
        return VERIFIED, nt, fact + '; typed native constant'
    if fact and pt in ('self', '?self') and nt == ('?' if pt.startswith('?') else '') + symbol.split('::')[0].split('\\')[-1]:
        return VERIFIED, nt, fact + '; lexical self'
    if mappings and not (issues - {'runtime_specialization', 'default'}):
        return KNOWN, mappings[0], 'Recorded declaration mapping; qualification outstanding'
    if equivalent(pt, nt) and pt.strip('?') not in OPEN and (pt.strip('?') in names | SCALAR or WIDTH.fullmatch(pt.strip('?'))):
        return KNOWN, nt, 'Spelling matches; native type qualification outstanding'
    if pt in {'ast_file_declaration', 'cpp_name_parts'} and nt not in {pt, 'set:'}:
        return KNOWN, pt, 'Use the current named PHP contract'
    if pt in php_names and '|' in nt and '<' not in nt:
        return KNOWN, pt, 'Current PHP nominal contract replaces mirror union'
    if target and nt != target:
        if '<' in nt and '<' in target:
            return DECIDE, '', 'Check conflicting container contracts against producers before changing storage'
        return KNOWN, target, 'PHP native hint; reconcile with mirror'
    return DECIDE, '', 'Review type difference, external contract or unavailable preparation evidence'


def audit(work, output):
    data = json.loads(subprocess.check_output(['php', HERE/'type_sites.php']))
    php, mirror = data['php'], data['phs']
    if php.keys() != mirror.keys():
        raise ValueError('Unpaired handwritten files')
    group = work/'group'
    run = subprocess.run(['php', HERE/'whole.php', group])
    parsed = json.loads((group/'parse.json').read_text())
    if not all(value == 'OK' for value in parsed.values()):
        raise ValueError('Parse failure in grouped project')
    diagnostics = json.loads((group/'preparation.json').read_text())
    if run.returncode != int(bool(diagnostics)):
        raise ValueError('Unexpected grouped preparation exit')
    facts = json.loads(subprocess.check_output(['php', HERE/'type_facts.php', group]))
    names = {name for declared in data['nominals']['phs'].values() for name in declared}
    php_names = {name for declared in data['nominals']['php'].values() for name in declared}
    rows = []
    for path in sorted(php):
        tags = metadata(Path(f'compiler-scpp/{path}.phs'))
        a, b = dict(php[path]), dict(mirror[path])
        for key in sorted(a.keys() | b.keys()):
            kind, symbol, tag = site_key(key)
            native = b.get(key)
            fact = dict(facts[path]).get(key, '')
            effective = native.copy() if native else None
            if native and native[0] == 'set:':
                fn, name = symbol[:-1].split('($')
                field = b.get('field ' + fn.split('::')[0] + '::$' + name)
                if field: effective[0] = field[0]
            notes = tags.get(tag, [])
            if key in a:
                status, target, reason = classify(kind, a[key], effective, fact, notes, names, php_names, symbol)
            else:
                status, target, reason = (VERIFIED if fact else DECIDE), '', 'Mirror-only site; ' + (fact or 'qualification outstanding')
            if key in a and not native and symbol.split('(')[0] in (
                    r'scpp\compiler\Cpp_Bundle::with_reader', r'scpp\compiler\Cpp_Bundle::with_lock'):
                witness = r'return scpp\compiler\cpp_bundle_reservation::acquire'
                if witness in facts['05_backend/cpp_support/reservation']:
                    status, target, reason = VERIFIED, witness, 'PHP callback wrapper maps to a native scoped reservation and caller-typed return'
            if key in a and not native and 'statement_return_target::$' in symbol:
                owner, getter = symbol.split('::$')
                methods = ['parameter_count', 'parameter_at'] if getter == 'parameters' else [getter]
                witnesses = ['return ' + owner + '::' + method for method in methods]
                if all(witness in b and witness in facts[path] for witness in witnesses):
                    status, target, reason = VERIFIED, ', '.join(methods), 'Getter-only interface property mapped to checked accessor methods'
            if key in a and not native and kind == 'enum case' and 'php_source_path::' in symbol:
                witness = 'field ' + symbol.replace('php_source_path::', 'php_source_paths::$')
                if witness in facts[path]:
                    status, target, reason = VERIFIED, witness, 'Prepared shared source-path descriptor'
            ptype, pline, hint, pmode, _ = a.get(key, ['', '', '', '', ''])
            ntype, nline, _, nmode, _ = native or ['', '', '', '', '']
            rows.append([path, kind, symbol, 'both' if key in a and native else 'PHP only' if key in a else 'mirror only',
                         pline, ptype, pmode, hint, nline, ntype, nmode, fact, status, target, reason])
    counts = Counter((row[0], row[12]) for row in rows if row[3] != 'mirror only')
    mirror_counts = Counter(row[0] for row in rows if row[3] == 'mirror only')
    with output.with_name('type_slot_files.tsv').open('w') as stream:
        writer = csv.writer(stream, delimiter='\t', lineterminator='\n')
        writer.writerow(['file', 'PHP slots', VERIFIED, KNOWN, DECIDE, 'mirror-only slots'])
        for path in sorted(php):
            writer.writerow([path, len(php[path]), *(counts[path, status] for status in (VERIFIED, KNOWN, DECIDE)), mirror_counts[path]])
    with output.open('w') as stream:
        writer = csv.writer(stream, delimiter='\t', lineterminator='\n')
        writer.writerow(['file', 'kind', 'symbol', 'surface', 'php_line', 'php_type', 'php_mode', 'php_hint',
                         'mirror_line', 'mirror_type', 'mirror_mode', 'preparation', 'status', 'native_target', 'basis'])
        writer.writerows(rows)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory() as work:
        audit(Path(work), args.output)

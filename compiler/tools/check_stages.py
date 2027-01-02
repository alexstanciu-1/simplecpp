"""Generate the stage inventory from declarations without loading the compiler."""
import argparse
import collections
import json
from pathlib import Path
import re
import subprocess
import sys

from check_style import LEXER, PHP, ROOT

STAGES = {
    'PREPARATION': ('04_analyze/prepare', 'DECLARATIONS TYPES OPERATIONS CAPABILITIES CONVERSIONS OWNERSHIP '
                     'BORROWING EVALUATION EFFECTS DIAGNOSTICS INVALIDATION'),
    'LOWERING': ('05_backend/lowering', 'PHYSICAL_RESOLUTION REPRESENTATIONS PROVIDERS DESCRIPTORS SIGNATURES '
                 'ARGUMENTS STORAGE CONSTRUCTION CONTROL_FLOW LIFETIME CLEANUP RESOURCES INVALIDATION'),
    'LLVM_2': ('05_backend/emit_llvm_2', 'LLVM_TYPES LLVM_INSTRUCTIONS LLVM_CONTROL LLVM_INTRINSICS ABI TARGET VERIFICATION'),
}
LINKS = dict(integer_widen='CONVERSION', replace='DESTINATION', call='CALL',
             return_value='RETURN', collection_access='COLLECTION')
OWNER = {'Stage', 'Subject', 'Responsibilities', 'MigrationPending'}
ACTION = {'Action', 'Consumes', 'Produces'}
KINDS = {'T_CLASS', 'T_INTERFACE', 'T_ENUM', 'T_TRAIT'}
VOCABULARY = dict(Stage='Stage', Subject='Subject', Responsibilities='Responsibility',
                  Consumes='Contract', Produces='Contract')


def vocabulary():
    """Read the real attribute constants. No compiler declarations or generated SDK are needed."""
    script = r'''
    require $argv[1];
    foreach (array_slice($argv, 2) as $name) {
        $class = new ReflectionClass('scpp\\compiler\\' . $name);
        $constants[$name] = $class->getConstants();
    }
    echo json_encode($constants, JSON_THROW_ON_ERROR);
    '''
    return json.loads(subprocess.check_output([PHP, '-r', script, '--', ROOT / 'tools/stage_attributes.php',
                                               *sorted(set(VOCABULARY.values()))]))


def label(text, vocab, where):
    match = re.fullmatch(r"#\[(\w+)(?:\((.*)\))?\]", text)
    if not match:
        raise ValueError(f'{where} invalid stage annotation {text}')
    name, args = match.groups()
    if name == 'Legacy' and args is None:
        return name, True
    if name in ('Action', 'MigrationPending', 'Migrated'):
        pattern = r"'([a-z][a-z0-9_]*)'" if name == 'Action' else r"'(M0[1-9]|M1[0-5])'"
        value = re.fullmatch(pattern, args or '')
        if value:
            return name, value[1]
    if name in VOCABULARY:
        owner = VOCABULARY[name]
        values = (args or '').split(',')
        allowed = {f'{owner}::{key}' for key in vocab[owner]}
        if set(values) <= allowed and len(values) == len(set(values)) and len(values) <= (4 if name == 'Responsibilities' else 1):
            return name, ','.join(v.split('::')[1] for v in values)
    raise ValueError(f'{where} invalid stage annotation {text}')


def declarations(tokens, vocab, path):
    """Read original declarations once. A trait method inherits its lexical owner's defaults."""
    depth = 0
    owner = None
    attrs = {}
    i = 0
    while i < len(tokens):
        kind, text, _, line = tokens[i]
        i += 1
        where = f'{path}:{line}'
        if kind == 'T_ATTRIBUTE':
            start = i - 1
            while tokens[i][1] != ']':
                i += 1
            i += 1
            key, value = label(''.join(t[1] for t in tokens[start:i]), vocab, where)
            if key in attrs:
                raise ValueError(f'{where} duplicate {key}')
            attrs[key] = value
        elif text == '{':
            depth += 1
        elif text == '}':
            depth -= 1
            if depth == 0:
                owner = None
        elif kind in KINDS and tokens[i-2][1] != '::':
            owner = tokens[i][1]
            yield where, owner, None, attrs
            attrs = {}
        elif kind == 'T_FUNCTION':
            j = i + int(tokens[i][1] == '&')
            if tokens[j][0] == 'T_STRING':
                yield where, owner, tokens[j][1], attrs
                attrs = {}
        elif attrs and (kind == 'T_VARIABLE' or text == ';'):
            raise ValueError(f'{where} stage metadata on a non-action member')
    if attrs:
        raise ValueError(f'{path} detached metadata')


# These are review signals. A call to a physical fact query can legitimately
# cross a stage boundary. Track the method and line even without an Action.
SIGNALS = {
    'PREPARATION': {'physical_storage', 'shared_scratch', 'record_projection', 'physical_representation',
                    'native_index_layout', 'vector_storage_kind', 'generic_collection_layout', 'generic_copy',
                    'generic_requirements'},
    'LOWERING': {'collection_roles', 'mt_rules', 'diagnostic'},
    'LLVM_2': {'lowered_descriptor', 'physical_buffer_transfer', 'physical_operation', 'descriptor_role'},
}


def decision_sites(stage, path, tokens):
    owner = method = ''
    depth = 0
    code = [token for token in tokens if token[0] not in ('T_COMMENT', 'T_DOC_COMMENT')]
    for i, (kind, text, _, line) in enumerate(code):
        if text == '{':
            depth += 1
        elif text == '}':
            depth -= 1
            if depth <= 1:
                method = ''
            if depth == 0:
                owner = ''
        elif kind in KINDS and code[i-1][1] != '::':
            owner = code[i+1][1]
        elif kind == 'T_FUNCTION':
            name = code[i+1 + int(code[i+1][1] == '&')]
            if name[0] == 'T_STRING':
                method = name[1]
        elif kind in ('T_STRING', 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED'):
            symbol = text.split('\\')[-1].lower()
            if symbol not in SIGNALS[stage]:
                continue
            if code[i-1][0] == 'T_NEW':
                ref = 'new ' + symbol
            elif code[i+1][1] == '::':
                ref = symbol + '::' + code[i+2][1].lower()
            else:
                continue
            yield (stage, str(path), owner, method, ref, line)


# Retired decisions are forbidden even in helpers without an Action attribute.
# Facts such as the final frame geometry still have legitimate consumers.
RETIRED = {
    'PREPARATION': {'physical_storage::binding_position', 'physical_storage::fits_record',
                    'record_projection::owner_bindings'},
    'LOWERING': {'collection_roles::source_observation', 'collection_roles::sparse_traversal_observation',
                 'mt_rules::worker_local'},
    'LLVM_2': {'new lowered_descriptor', 'new physical_buffer_transfer', 'lowered_descriptor::range',
               'lowered_descriptor::operand'},
}


def check_decisions(sites):
    for stage, path, owner, method, ref, line in sites:
        if ref in RETIRED[stage] or (stage == 'PREPARATION' and ref.startswith((
                'shared_scratch::', 'generic_collection_layout::', 'vector_storage_kind::', 'generic_copy::'))):
            raise ValueError(f'{path}:{line} {owner}::{method} reintroduced {ref} in {stage}')


def inventory(sites=None):
    vocab = vocabulary()
    paths = {path: stage for stage, (folder, _) in STAGES.items() for path in (ROOT / folder).rglob('*.php')}
    with subprocess.Popen([PHP, '-r', LEXER, '--', *sorted(paths)], stdout=subprocess.PIPE, text=True) as php:
        for record in php.stdout:
            file, tokens = json.loads(record)
            stage = paths.pop(Path(file))
            path = Path(file).relative_to(ROOT)
            if sites is not None:
                sites.extend(decision_sites(stage, path, tokens))
            defaults = None
            for where, owner, method, attrs in declarations(tokens, vocab, path):
                keys = set(attrs)
                top = not method or not owner
                allowed = {'Legacy', 'MigrationPending', 'Migrated'} | (OWNER if top else set()) | (ACTION if method else set())
                required = OWNER - {'MigrationPending'} if not owner and 'Migrated' in keys else OWNER
                if keys - allowed or (top and not required <= keys):
                    raise ValueError(f'{where} invalid owner attributes {keys}')
                if top:
                    defaults = {k: attrs[k] for k in required}
                    duties = set(defaults['Responsibilities'].split(','))
                    if defaults['Stage'] != stage or duties - set(STAGES[stage][1].split()):
                        raise ValueError(f'{where} wrong stage or responsibility {defaults}')
                if (keys & ACTION or not owner) and not ACTION <= keys:
                    raise ValueError(f'{where} action requires name, input and output')
                facts = defaults | attrs
                if 'Migrated' in keys:
                    if not ACTION <= keys or 'Legacy' in keys or 'MigrationPending' in keys:
                        raise ValueError(f'{where} conflicting action migration status')
                    facts.pop('MigrationPending', None)
                yield dict(location=where, owner=owner, method=method, **facts)
            if defaults is None:
                raise ValueError(f'{path} missing stage declaration')
        if php.wait() or paths:
            raise ValueError('incomplete PHP inventory')


def check(rows):
    by_action = collections.defaultdict(dict)
    for row in rows:
        if 'Action' not in row:
            continue
        name, stage = row['Action'], row['Stage']
        source, result = row['Consumes'], row['Produces']
        valid = {
            'PREPARATION': source in ('SOURCE', 'SEMANTIC_FACTS') and result.startswith('SEMANTIC_'),
            'LOWERING': (source.startswith('SEMANTIC_') or source == 'PHYSICAL_PLAN') and result.startswith('PHYSICAL_'),
            'LLVM_2': (source.startswith('PHYSICAL_') or source == 'LOWERED_IR') and result in ('LLVM_IR', 'LOWERED_IR'),
        }
        if not valid[stage] or stage in by_action[name]:
            raise ValueError(f"{row['location']} invalid or duplicate {stage} action {name} ({source}, {result})")
        by_action[name][stage] = row
    for name, subject in LINKS.items():
        chain = ['SOURCE', 'SEMANTIC_' + subject, 'PHYSICAL_' + subject, 'LLVM_IR']
        for stage, source, result in zip(STAGES, chain, chain[1:]):
            row = by_action[name].get(stage, {})
            if row.get('Consumes') != source or row.get('Produces') != result:
                raise ValueError(f'{stage} {name} must connect {source} to {result}')
    return by_action


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--inventory', action='store_true', help='emit all declarations and inherited facts as JSON')
    parser.add_argument('--actions', action='store_true', help='group declared actions by name and stage as JSON')
    parser.add_argument('--sdk', type=Path, help='verify compiled trait composition in the staged SDK')
    parser.add_argument('--progress', action='store_true', help='count verified and pending actions by migration slice')
    parser.add_argument('--decisions', action='store_true', help='list selected cross-stage references in all methods')
    args = parser.parse_args()
    sites = []
    rows = list(inventory(sites))
    actions = check(rows)
    check_decisions(sites)
    if args.sdk:
        subprocess.run([PHP, ROOT / 'tests/stage_wiring.php', args.sdk / 'compiler'],
                       input=json.dumps(rows), stdout=sys.stderr, text=True, check=True)
    if args.decisions:
        for site in sites:
            print(*site, sep='\t')
    elif args.progress:
        for i in range(1, 16):
            step = f'M{i:02}'
            counts = [sum('Action' in row and row.get(key) == step for row in rows)
                      for key in ('Migrated', 'MigrationPending')]
            print(step, counts[0], 'verified,', counts[1], 'pending')
    elif args.inventory or args.actions:
        print(json.dumps(rows if args.inventory else actions, indent=2, sort_keys=True))
    else:
        for stage in STAGES:
            entries = [r for r in rows if r['Stage'] == stage]
            print(stage, len({r['location'].split(':')[0] for r in entries}), 'files,',
                  sum(bool(r['method']) for r in entries), 'functions,',
                  sum('Action' in r for r in entries), 'actions')


if __name__ == '__main__':
    main()

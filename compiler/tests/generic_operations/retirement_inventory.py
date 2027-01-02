"""Check EC08 retirement history and active physical requirement producers. Paths and verification commands are relative to compiler/.

Run inventory.py first to reconcile generic route events. Keep baseline rows after
deletion, marking them retired. Line numbers are navigation aids, not identities.
"""
import csv
import re
from collections import Counter, defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
PLANNING = ROOT.parent / 'specs/planning'
TABLE = PLANNING / 'v02_element_contract_inventory.tsv'
FIELDS = 'kind file scope item lines status disposition replacement_owner phase verification evidence'.split()
MODES = set('whole record collection callbacks vector_output fixed_result ordinary_result storage_only table_only projected_relay optional equality key_snapshot staged_scratch'.split())
PLAN = MODES | set('inputs result worker_values shapes snapshots edges cost writes destinations relay_slots ranges scratch_limit replacement_snapshots needs uses callees'.split())
INPUT = re.compile(r'\b(input_views|add_place|bind_product|acquire_owner|ordinary_parameter|ordinary_input|ordinary_input_place|ordinary_input_storage|fixed_references|staged_record_boundary|observable_staging_copy|move_staged_arguments)\b')
FRAME = re.compile(
    r'\b(reserve_row|row_mark|begin_row|end_rows|take_word_storage|release_word_storage|backing_charge)(?=\()'
    r'|(?<=->)(frames|joint|joint_bytes)\b')
CAPTURE = re.compile(
    r'\b(bind_provider|bind_owner_element|owner_element|bind_owner_slots|owner_slots|bind_row_slots|row_slots|'
    r'split_row(?=\()|bind_entry|entry_providers|local_owner_slots|require_owner_slots|'
    r'reference_slots|argument_destination|lexical_result|element_captures|capture_descriptors|capture_storage|'
    r'retire_capture|owned_value_capture|lexical_owner_slots|inferred_local|capture_provider|capture_owner|capture_input|captured_integer_word|'
    r'capture_destinations|destination_provider(?=\()|scratch_bytes|lexical_storage|lexical_projections|'
    r'lowered_capture_descriptor)\b')
RELAY = re.compile(r'\b(owner_inputs|borrows_owner|owner_descriptor|forward_owner)\b')
ACCESS = re.compile(r'\??->(\w+)')
RECEIVER = re.compile(r'(\$?\w+)(?:\[[^]]+\])?$')
DECL = re.compile(r'^(?:(?:abstract|final) )?(?:class|enum|trait|interface) (\w+)')
METHOD = re.compile(r'^\s*(?:(?:public|private|protected|static|final|abstract) )*function (\w+)\(')
PROPERTY = re.compile(r'\b(?:private|public private\(set\)) \??\w+ \$(\w+)')
PRODUCERS = {'Demand_Replay', 'operation_requirements', 'Signature_Requirements', 'Storage_Requirements', 'Input_Requirements', 'Call_Requirements', 'shared_scratch', 'shared_frame'}
PRODUCER_USE = re.compile(r'\b(?:' + '|'.join(sorted(PRODUCERS)) + r')(?:::\w+)?\b')
DISPATCH = re.compile(r'(?:\$requirements|->requirements|\$scratch|->scratch)\??->(\w+)\(')
STATEMENT = re.compile(r"->require_operation\(\$statement, '([^']+)', (?:null|fn\(\) => \$this->requirements->(\w+)\()")
HOOK = re.compile(r'(?:element_contract|(?:input|signature|call|storage|operation|scratch)_requirements)\.php|Generic_Routes::(?:attempt|failure)|\b(?:Element_Contract|Element_Provider|Generic_Requirements|record_projection|generic_collection_projection)::\w+|\b(?:prepared_input_collector|Element_Contract|generic_call_edge|shared_generic_plan|projection_requirement)\b')
BRIDGES = set('shared_plan generic_summary element_contract projection_uses collect_inputs shared_calls shared_imports publish_shared_plan summarize_generic'.split())
SIGNATURE = set('signature $signature $s $physical $call callee $callee $helper $fn $target'.split())
PLAN_METHODS = set('convention projections value_projections descriptor_limit local_scratch_limit fits_inline_argument owner_chain forwarded_slot visibility_cost'.split())


def action_owners(root, file, name):
    """Include the traits composed directly into the worker when classifying its operations."""
    owners = {name}
    active = False
    for line in (root / file).read_text().splitlines():
        if match := DECL.match(line):
            active = match[1] == name
        elif active and (use := re.fullmatch(r'\s+use ([\w, ]+);', line)):
            owners.update(part.strip() for part in use[1].split(','))
    return owners


def discover(root=ROOT):
    preparation = action_owners(root, '04_analyze/prepare/prepare.php', 'Preparation')
    signatures = action_owners(root, '05_backend/lowering/scalar_ir.php', 'scalar_signature')
    sites = defaultdict(set)
    with (root.parent / 'specs/planning/generic_operations_inventory.tsv').open() as source:
        for row in csv.DictReader(source, delimiter='\t'):
            if row['scope'].split('::')[0] in PRODUCERS or row['reason'].startswith('element.'):
                sites['decision', row['file'], row['scope'], row['reason']].update(map(int, row['lines'].split(',')))
    for path in sorted(root.rglob('*.php')):
        file = path.relative_to(root).as_posix()
        owner = ''
        scope = '<file>'
        aliases = set()
        plan_names = set()

        def add(kind, item):
            sites[kind, file, scope, item].add(number)

        for number, line in enumerate(path.read_text().splitlines(), 1):
            if line.lstrip().startswith(('/', '*', '#')):
                continue
            if match := DECL.match(line):
                owner = scope = match[1]
                aliases.clear()
                plan_names.clear()
            if match := METHOD.match(line):
                scope = (owner + '::' if owner else '') + match[1]
                aliases.clear()
                plan_names.clear()
                if owner == 'Generic_Routes':
                    add('diagnostic', match[1])
                if owner in PRODUCERS or owner == 'generic_call_edge':
                    add('method', match[1])
            if 'shared_generic_plan ' in line:
                plan_names.update(re.findall(r'\bshared_generic_plan (\$\w+)', line))
            if '->' in line and (binding := re.search(r'(\$\w+) = [^;]*?->(?:shared_plan|generic_summary|shared);', line)):
                plan_names.add(binding[1])
            if owner in PRODUCERS or owner in ('generic_call_edge', 'shared_generic_plan'):
                for name in PROPERTY.findall(line):
                    add('plan-field' if owner == 'shared_generic_plan' else 'property', name)
            for item in re.findall(r'->frame->(local_limit|limit|staged|stage|inherit|project|descriptor_limit|replacement_snapshots|fits_inline_argument)\b', line):
                add('frame', item)
            if '->uses_element_result(' in line:
                add('result', 'uses_element_result')
            if file.startswith(('03_parse/', '04_analyze/', '05_backend/lowering/')):
                if owner == 'record_projection':
                    for item in re.findall(r'(?:\$|->)(places|positions)\b', line):
                        if '->' + item in line or PROPERTY.search(line):
                            add('input', item)
                elif re.search(r'(?:\$projection|\$record|->record)\??->places\b', line):
                    add('input', 'places')
                # Each occurrence carries the prepared result convention until the next edit.
                if owner == 'projected_delivery' and (case := re.match(r'\s*case (\w+);', line)):
                    add('delivery', case[1])
                for item in re.findall(r'\bprojected_delivery::(\w+)', line):
                    add('delivery', item)
                if owner == 'ast_expression' and line.lstrip().startswith('$this->projection = '):
                    add('delivery', 'projection')
                if owner in PRODUCERS and 'self::projected_payload(' in line:
                    add('carrier', 'projected_payload')
                if '->projected_payloads[' in line or 'private array $projected_payloads ' in line:
                    add('carrier', 'projected_payloads')
                for item in INPUT.findall(line):
                    add('input', item)
            if file.startswith(('03_parse/', '04_analyze/', '05_backend/lowering/', '05_backend/emit_llvm_2/')):
                if '->record->backing(' in line or (owner == 'record_projection' and 'function backing(' in line):
                    add('frame', 'backing')
                for operation, bound in FRAME.findall(line):
                    add('frame', operation or bound)
                for item in CAPTURE.findall(line):
                    # Generator owner_slots indexes suspended locals, independent of closure captures.
                    if item == 'owner_slots' and owner == 'lowered_generator':
                        continue
                    if not (owner in PRODUCERS and METHOD.match(line)):
                        place = owner if re.match(r'^\s*private [^;]*?\$' + item + r'\b', line) else scope
                        sites['capture', file, place, item].add(number)
                if (owner == 'ast_closure_capture' and ('$provider' in line or '$this->provider' in line)
                        or re.search(r'(?:\$capture|\$binding|\$origin|->captures\[0\])->provider\b', line)):
                    add('capture', 'provider')
            if owner in ('generic_call_edge', 'shared_generic_plan', 'record_projection'):
                for item in RELAY.findall(line):
                    add('relay', item)
            if owner == 'projection_requirement':
                for name in PROPERTY.findall(line):
                    add('requirement', name)
            if owner == 'projection_binding':
                for name in re.findall(r'\$demand->(\w+)', line):
                    add('requirement', name)
            if 'ordinary_result' in line and re.search(r'\bordinary_result\b', line):
                add('result', 'ordinary_result')
            if 'require_once' not in line:
                for producer in PRODUCER_USE.findall(line):
                    add('producer', producer)
            if 'collect_initializer' in line:
                add('bridge', 'collect_initializer')
            if '$projection_uses' in line:
                add('bridge', 'projection_uses')
            if 'publish_inputs(' in line:
                add('publication', 'publish_inputs')
            if owner == 'ast_collection_literal' and '$this->published = false' in line:
                add('publication', 'reset_inputs')
            if 'inputs_published(' in line or 'use published_inputs;' in line:
                add('publication', 'inputs_published')
            if '->publish_use(' in line:
                add('dispatch', 'publish_use')
            if scope.endswith('::publish_use'):
                for operation in re.findall(r'\$inputs->(\w+)\(', line):
                    add('dispatch', operation)
            if owner == 'Demand_Replay':
                for operation in re.findall(r'\$contract->(\w+)\(', line):
                    add('dispatch', operation)
            if owner in preparation:
                for demand in re.findall(r'demand_kind::(\w+)', line):
                    add('publication', demand)
            if owner in preparation and '$contract->summary(' in line:
                add('publication', 'summary')
            if owner in preparation or owner in PRODUCERS:
                for operation in DISPATCH.findall(line):
                    add('publication', operation)
            if owner in preparation:
                # Context and typed handler form a single decision even if the
                # same handler also accepts another statement kind.
                if dispatch := STATEMENT.search(line):
                    add('dispatch', dispatch[1] + ' -> ' + (dispatch[2] or 'unavailable'))
                elif '->require_operation(' in line:
                    raise SystemExit(f'Unclassified operation dispatch in {file} at {number}')
                for operation in re.findall(r'->(publish_input|require_operation)\(', line):
                    add('publication', operation)
            for hook in HOOK.findall(line):
                add('link', hook)
            if file in ('types/library_generic.php', 'types/library_record.php'):
                for name in re.findall(r"\$(?:abi|api)\['(\w+)'\]", line):
                    if name in PLAN or name in ('fixed', 'binder', 'projection', 'projections'):
                        add('import', name)
            for match in ACCESS.finditer(line):
                name = match[1]
                if name in BRIDGES or name in ('algorithms', 'operations') and file.startswith('05_backend/'):
                    add('bridge', name)
                if name not in PLAN and name not in PLAN_METHODS and name not in ('shared', 'projected', 'forwarded'):
                    continue
                receiver = RECEIVER.search(line[:match.start()])
                base = receiver[1] if receiver else ''
                if name in ('shared', 'projected', 'forwarded', 'callbacks', 'projections') and file.startswith('05_backend/') and (
                        base in SIGNATURE or base == '$this' and owner in signatures):
                    add('signature', name)
                if name not in PLAN and name not in PLAN_METHODS:
                    continue
                direct = base in plan_names or base in ('shared', 'shared_plan', 'generic_summary', '$plan', '$plans', 'plans', 'installed', '$pending')
                direct |= base == '$this' and owner == 'shared_generic_plan'
                direct |= base in ('$child', '$root', '$summary', '$callee', '$edge', '$caller') and path.name in ('record_projection.php', 'shared_generics.php', 'generic_planning.php')
                direct |= base in ('$relay', '$staged') and file == 'tests/generic_operations/requirements.php'
                if not direct:
                    continue
                if name in PLAN and line[match.end():].lstrip().startswith('('):
                    continue
                add('mode' if name in MODES else 'plan-use', name)
                if name in MODES and (assignment := re.match(r'^\s*(\$\w+) = ', line)):
                    aliases.add(assignment[1])
            if not aliases:
                continue
            for alias in sorted(aliases.intersection(re.findall(r'\$\w+', line))):
                add('alias', alias)
    return sites


def check():
    current = discover()
    seen = set()
    errors = []
    counts = Counter()
    retired = 0
    history = Counter()
    methods = {item for kind, file, scope, item in current
               if kind == 'method' and scope.split('::')[0] in PRODUCERS}
    for visitor in sorted(methods.intersection({'observe', 'expression', 'collect_inputs', 'collect_initializer'})):
        errors.append(f'Retired generic visitor restored: {visitor}')
    for kind, file, scope, item in current:
        if kind != 'dispatch':
            continue
        target = item.split(' -> ')[-1]
        if target not in ('unavailable', 'publish_use') and target not in methods:
            errors.append(f'{scope}: missing typed requirement producer {target}')
    with TABLE.open() as source:
        rows = csv.DictReader(source, delimiter='\t')
        if rows.fieldnames != FIELDS:
            raise SystemExit('Incorrect retirement inventory header')
        for n, row in enumerate(rows, 2):
            key = tuple(row[k] for k in FIELDS[:4])
            if key in seen or None in row or not all(row.values()):
                errors.append(f'{n}: duplicate or incomplete row {key}')
                continue
            seen.add(key)
            counts[row['kind']] += 1
            if (row['disposition'] not in 'remove publish resolve preserve optimize investigate'.split()
                    or not re.fullmatch('(?:EC0[2-8]|SG2[1-9]|SG3[0-9]|SG4[0-9]|SG5[0-9]|SG6[0-9]|SG7[0-9]|SG8[0-9]|SG9[01]|M0[1-9]|M1[0-5]|C0[1-8][.][1-8]|B00|BP0[1-4][.][1-4]|BQ0[1-6])', row['phase'])
                    or row['status'] not in ('live', 'retired')
                    or not re.fullmatch(r'[1-9]\d*(,[1-9]\d*)*', row['lines'])):
                errors.append(f'{n}: invalid classification {key}')
            if row['scope'].split('::')[0] == 'Element_Contract':
                history[row['kind']] += 1
            if row['status'] == 'retired':
                retired += 1
                continue
            if any('element_contract' in row[field].lower() for field in ('scope', 'file', 'item', 'replacement_owner')):
                errors.append(f'{n}: live reference to retired owner {key}')
            for field in ('replacement_owner', 'verification'):
                if not (ROOT / row[field]).is_file():
                    errors.append(f'{n}: missing {row[field]}')
            found = current.pop(key, set())
            if len(found) != len(row['lines'].split(',')):
                errors.append(f'{n}: reconcile {key} with lines {sorted(found)}')
    for key, lines in current.items():
        errors.append(f'unclassified {key} at {sorted(lines)}')
    if (ROOT / '04_analyze/prepare/element_contract.php').exists():
        errors.append('Retired element contract file still present')
    for kind, expected in [('decision', 145), ('method', 35), ('property', 22)]:
        if history[kind] != expected:
            errors.append(f'Expected {expected} retired Element_Contract entries for {kind}')
    if errors:
        raise SystemExit('\n'.join(errors))
    print(f'EC retirement inventory ({len(seen) - retired} live, {retired} retired):', ', '.join(f'{k}={v}' for k, v in sorted(counts.items())))


if __name__ == '__main__':
    check()

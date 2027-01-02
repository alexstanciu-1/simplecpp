"""Reconcile route sites and static decisions. Refresh review locations with --update-lines."""
import argparse
from collections import defaultdict
import csv
from functools import cache
from pathlib import Path
import re

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--update-lines', action='store_true', help='Refresh source locations after reconciling decisions')
args = parser.parse_args()
compiler = Path(__file__).resolve().parents[2]
inventory = compiler.parent / 'specs/planning/generic_operations_inventory.tsv'
with inventory.open() as stream:
    rows = list(csv.DictReader(stream, delimiter='\t'))

# Use the declaration for a method-wide decision. Distinguish narrower decisions
# in the same scope by source text so an unrelated line insertion is harmless.
anchors = {
    'scratch.replacement': '$this->reserve_row($type)',
    'scratch.replace_whole': '$this->function->begin_row($temp, $descriptor)',
    'scratch.replace_fields': '$this->function->begin_row($fresh, $descriptor)',
    'scratch.row_scope': '$this->function->row_mark()',
    'scratch.cleanup': '$function->publish_scratch(',
    'scratch.forward': 'foreach ($child->record?->frames',
    'scratch.binding': 'foreach ($this->frames as',
    'llvm.joint': '$record->joint_bytes',
    'scratch.scope': '$contract->scratch->block_mark()',
    'scratch.arguments': '$this->scratch->temporary_mark()',
    'scratch.word': 'record_projection::word_address($cast->operand)',
    'llvm.scratch_check': 'Internal shared scratch plan mismatch',
    'lowering.owner_replacement': 'isset($this->field_places[$id]) && ($this->locals[$id]->type ?? null)',
    'provider.whole_parameter': 'if ($type->application) $types["row_$i"] = $type;',
    'lowering.owner_argument': '$argument->projection === projected_delivery::owner_argument',
    'lowering.fixed_argument': '$argument->projection === projected_delivery::fixed_argument',
    'summary.carrier_local': 'self::projected_payload($s->type_def())',
    'summary.carrier_replacement': 'self::projected_payload($type)',
    'lowering.carrier_replacement': 'isset($this->projected_payloads[$slot->storage->type])',
    'lowering.carrier_read': 'operation_requirements::projected_payload($value->checked_result',
    'lowering.take_payload': '$this->projected_payloads[$slot->storage->type]',
    'call.adapter': 'Shared generic call requires a physical adapter',
    'semantic.worker': 'shared_plan?->worker_values',
    'summary.relay': 'readonly_tail_relay($s)',
    'summary.initializer': 'demand_kind::initializer, $declaration)',
    'summary.literal': '$literal->publish_inputs()',
    'summary.handlers': 'if ($s->suspending_handlers)',
    'summary.ordinary_argument': "record_projection::fixed_reference($formal) === 'ordinary'",
    'summary.ordinary_write': '$this->record && $p->ordinary_storage()',
    'record.fixed_input': "$fixed === 'closed' || $fixed === 'ordinary'",
    'lowering.ordinary_argument': '->capture_ordinary_input(',
    'lowering.ordinary_forward': '->capture_ordinary_input(',
    'lowering.input_conversion': '->word_operand($type, $value, $conversion)',
    'lowering.staged_binding': '->staged_record_boundary($site, $signature, $callee, $binding)',
    'lowering.staged_conversion': 'inert_literal_argument($operand, $type, $site->conversion($i))',
    'summary.single': '$single = !$shapes',
    'summary.discard': 'Generic_Routes::attempt(static fn() => self::operation(',
    'summary.input': 'demand_kind::input)',
    'summary.cast': '$this->cast_providers[',
    'summary.borrow': 'Iteration_Observation::projections',
    'summary.owner': '->owner_use($site->type_def())',
    'provider.frame': 'fits_inline_argument($argument)',
    'provider.collection': 'if ($plan->collection === generic_collection_projection::table)',
    'provider.element': 'Generic_Requirements::copies($actuals, $plan->frame->replacement_snapshots)',
    'provider.whole': 'foreach ($plan->value_projections() as $reference)',
    'function.reachable': '$waiting = $this->shared_callers',
    'function.nested': '$ancestors[$item->family_key] = $key',
    'function.retirement': 'foreach ($this->published as $key => $previous)',
    'method.shared': '$binding->publish($plan, null)',
    'method.installed': 'if ($family->installed)',
    'method.nested': '$ancestors[$origin->name()] = $key',
    'graph.import': 'if ($fn instanceof library_generic',
    'graph.observation': 'Collection_Roles::verify_observation',
    'export.root': 'foreach ($roots as $export)',
    'lowering.locals': '$projected_local =',
    'lowering.method': '$owner->generic_method_source()',
    'lowering.bodies': 'if ($abstract = $fn->shared_body)',
    'lowering.reuse': '$unit->requirements->merge(',
    'lowering.environment': '$this->worker($requirements)',
    'lowering.staging': 'if ($plan?->frame->staged || $staged_iteration)',
    'llvm.scratch': '$reserved += max($charges)',
    'llvm.iteration': 'if ($record?->staged_iteration)',
    'llvm.indirect': 'runtime_2 shared indirect call',
}


@cache
def methods(file):
    scopes = defaultdict(list)
    owner = scope = None
    for number, line in enumerate((compiler / file).read_text().splitlines(), 1):
        if match := re.match(r'^(?:final |abstract )?(?:class|trait|enum|interface) (\w+)', line):
            owner, scope = match[1], None
        elif match := re.match(r'^\s+(?:public|private|protected) (?:static )?function (\w+)\(', line):
            scope = f'{owner}::{match[1]}'
        if scope:
            scopes[scope].append((number, line))
    return scopes


def static_location(file, scope, reason):
    lines = methods(file).get(scope)
    assert lines, (file, scope)
    if reason not in anchors:
        return lines[0][0]
    matches = [number for number, line in lines if anchors[reason] in line]
    assert len(matches) == 1, (file, scope, reason, matches)
    return matches[0]


# One conditional event may report multiple reasons. The route and reason
# literals are the only quoted fields before the compiler source location.
events = re.compile(r'Generic_Routes::(record|decline|unavailable)\(([^;]*?),\s*__METHOD__,\s*__LINE__(?:, \$context)?\)')
observed = defaultdict(list)
for file in sorted([*(compiler / '04_analyze').rglob('*.php'), *(compiler / '05_backend/lowering').rglob('*.php')]):
    source = file.read_text()
    if 'Generic_Routes::' not in source:
        continue
    sites = list(events.finditer(source))
    wrappers = re.findall(r'Generic_Routes::(?:attempt|failure)\(', source)
    assert len(sites) + len(wrappers) == source.count('Generic_Routes::'), file
    path = file.relative_to(compiler).as_posix()
    scopes = {number: scope for scope, lines in methods(path).items() for number, _ in lines}
    for site in sites:
        fields = re.findall(r"'([a-z_.0-9]+)'", site[2])
        route = fields.pop(0) if site[1] == 'record' else 'declined'
        assert fields, site[0]
        number = source.count('\n', 0, site.end()) + 1
        for reason in fields:
            observed[path, scopes[number], route, reason].append(number)

decisions = set()
static = set()
for row in rows:
    assert all(value and value.strip() for value in row.values()), row
    assert row['action'] in {'remove', 'generalize', 'preserve', 'investigate'}, row
    assert re.fullmatch(r'SG(?:0[2-9]|1[0-2])', row['owner']), row
    file, scope, route, reason = row['file'], row['scope'], row['route'], row['reason']
    key = file, scope, route, reason
    assert key not in decisions, ('duplicate decision', key)
    decisions.add(key)
    if route == 'static':
        static.add(reason)
        locations = [static_location(file, scope, reason)]
    else:
        assert key in observed, ('retired', key)
        locations = observed[key]
    registered = row['lines'].split(',')
    assert all(line.isdecimal() for line in registered) and len(set(registered)) == len(registered), row
    assert len(registered) == len(locations), ('changed site count', key, locations)
    row['lines'] = ','.join(map(str, locations))

assert not observed.keys() - decisions, ('unclassified', observed.keys() - decisions)
assert not anchors.keys() - static, ('retired anchors', anchors.keys() - static)
if args.update_lines:
    with inventory.open('w') as stream:
        writer = csv.DictWriter(stream, fieldnames=rows[0].keys(), delimiter='\t', lineterminator='\n')
        writer.writeheader()
        writer.writerows(rows)
print(len(decisions) - len(observed), 'static decisions and', len(observed), 'generic route reasons accounted for')

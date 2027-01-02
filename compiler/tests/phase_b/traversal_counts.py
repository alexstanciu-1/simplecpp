"""Instrument a disposable SDK copy. No event hooks or branches enter production."""
from collections import Counter, defaultdict
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
from tempfile import TemporaryDirectory

from traversal import verify_edits


def after(path, marker, probe):
    source = path.read_text()
    if source.count(marker) != 1:
        raise AssertionError(f'Update traversal probe for {path.name} at {marker!r}')
    path.write_text(source.replace(marker, marker + '\n' + probe))


def measure(work, sdk):
    shadow = work / 'instrumented'
    shutil.copytree(sdk, shadow)
    compiler = shadow / 'compiler'
    lowering = compiler / '05_backend/lowering'
    after(compiler / '04_analyze/prepare/body.php', '$this->owner = $syntax;',
          "trace_body($syntax->parent, 'enter');")
    after(compiler / '03_parse/structures/functions.php', '$this->demands = $demands;',
          "if ($demands) trace_body($function, 'seal', $demands);")
    after(lowering / 'demand_replay.php', "throw new \\LogicException('Mismatched body demands');",
          "trace_body($fn, 'bind', $demands);")
    after(lowering / 'demand_replay.php', '$fn->summarize_generic($summary, $failure);',
          "trace_body($fn, $summary ? 'bound' : $failure, $demands);")
    after(lowering / 'generic_planning.php', 'foreach ($summary->edges as $edge) {',
          "trace_body($fn, 'discover:' . $edge->target, $fn->body()->demands());")
    after(lowering / 'generic_planning.php', 'foreach ($plan->edges as $edge) {',
          "trace_body($owners[$plan->name], 'propagate:' . $edge->target, $owners[$plan->name]->body()->demands());")
    tests = Path(__file__).resolve().parent
    fixture = work / 'tests/phase_b'
    fixture.mkdir(parents=True)
    shutil.copy(tests / 'traversal.php', fixture)
    driver = fixture.parent / 'collection_edit_check.php'
    shutil.copy(tests.parent / driver.name, driver)
    after(driver, 'namespace scpp\\compiler;', r"""
function trace_body($fn, $event, $demands = null) {
    if (basename($fn->source()->path) !== 'types.phs') return;
    static $ids, $next = 0;
    $ids ??= new \WeakMap();
    $generation = $demands ? ($ids[$demands] ??= ++$next) : null;
    echo json_encode([$fn->name(), $event, $generation], JSON_THROW_ON_ERROR), "\n";
}
""")
    after(driver, 'use ($app, $sdk, $config, $facts): array {',
          r'echo json_encode([basename($out)], JSON_THROW_ON_ERROR), "\n";')
    output = subprocess.check_output(['php', fixture / 'traversal.php', work, shadow],
                                     env=dict(os.environ, XDEBUG_MODE='off'), text=True, timeout=60)
    runs = []
    for line in output.splitlines():
        item = json.loads(line)
        if len(item) == 1:
            runs.append((item[0], defaultdict(list)))
        else:
            name, event, generation = item
            runs[-1][1][name].append((event, generation))
    verify_counts(runs)
    verify_edits(work)


def verify_counts(runs):
    # Each successful edit is compiled retained, fresh and unchanged. Failed edits skip idle work.
    phases = [(edit, mode) for edit in range(4) for mode in ('retained', 'fresh', 'idle')
              if not (edit == 2 and mode == 'idle')]
    published = set()
    retained = {}
    for (edit, mode), (label, events) in zip(phases, runs, strict=True):
        if label != (f'fresh-{edit}' if mode == 'fresh' else 'resident'):
            raise AssertionError((edit, mode, label))
        reuse = mode == 'idle' or (mode == 'retained' and edit == 1)
        graph = Counter()
        for name in ('twice', 'relay', 'declined'):
            trace = events[name]
            generation = retained.get(name) if reuse else None
            body = []
            for event, sequence in trace:
                if event == 'seal':
                    if sequence is None or sequence in published:
                        raise AssertionError((edit, mode, name, trace))
                    generation = sequence
                    published.add(sequence)
                    if mode == 'retained':
                        retained[name] = sequence
                if event != 'enter' and sequence != generation:
                    raise AssertionError((edit, mode, name, trace))
                if name == 'relay' and event in ('discover:twice', 'propagate:twice'):
                    graph[event] += 1
                else:
                    body.append(event)
            expected = ['enter', 'seal', 'bind', 'bound']
            if reuse:
                expected = []
            elif edit == 2:
                expected = ['enter'] if name == 'twice' else ['enter', 'seal']
            elif name == 'declined':
                expected[-1] = 'element.callback_signature'
                if body:
                    body[-1] = (body[-1] or '').partition(' at ')[0]
            if body != expected:
                raise AssertionError((edit, mode, name, expected, trace))
        counts = graph['discover:twice'], graph['propagate:twice']
        if mode == 'fresh' and edit != 2 and not all(counts):
            raise AssertionError((edit, mode, counts))
        print(edit, mode, 'relay -> twice discovery and propagation', *counts)


if __name__ == '__main__':
    with TemporaryDirectory(prefix='phase-b-counts-') as tmp:
        measure(Path(tmp), Path(sys.argv[1]).resolve())

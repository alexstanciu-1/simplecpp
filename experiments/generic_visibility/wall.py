"""Measure complete fresh processes, including PHP startup and the experimental rewrite."""
from run import build, execute, json, measure, os, root, run, sources, time, transform


def full(key, iteration):
    layout, b, mode, _ = key.split('-')
    dest = root / (layout + b + mode)
    start = time.perf_counter()
    report = json.loads(run(['php', 'compiler/tools/lowered_ir.php', b, root/layout/'module.json', dest],
                            env=dict(os.environ, SCPP_SHARED_GENERICS=str(int(mode != 'spec')))))
    generated = time.perf_counter()
    if mode not in ('spec', 'shared'):
        for f in sources(dest):
            f.write_text(transform(f.read_text(), f.suffix == '.ll', mode))
    rewritten = time.perf_counter()
    build(key)
    end = time.perf_counter()
    execute(key, 51 + iteration)
    return [report['total_ns']/1e6, (generated-start)*1000, (rewritten-generated)*1000, (end-start)*1000]


keys = list(json.loads((root / 'info.json').read_text()))
(root / 'wall.json').write_text(json.dumps(measure(keys, full, 3)))

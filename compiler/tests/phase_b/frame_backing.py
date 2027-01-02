"""Measure frame allocation independently of payloads and force failure before publication."""
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import run_case


SOURCE = """
data struct Box<X> { public buffer<X,128> $big; public buffer<X,127> $small; }
function leaf<U>(Box<U> $x): int where U: Integer {
    return 10*$x->big->initialized_count()+$x->small->initialized_count();
}
function probe<T>(Box<T> $a, bool $skip): int where T: Integer {
    if ($skip) return 7;
    try {
        $r = 0;
        while ($r < 36) { $r += leaf<T>($a); }
        return $r;
    } finally { echo leaf<T>($a); }
}
$v buffer<int,128>; $v->construct_next(2);
$w buffer<int,127>; $w->construct_next(3); $w->construct_next(4);
$a Box<int> = {big:$v, small:$w};
echo probe<int>($a,true), "|", probe<int>($a,false);
"""

TRACE = r"""
#include <stdio.h>
#include <stdlib.h>
void *scratch_malloc(size_t bytes) {
    fprintf(stderr, "alloc %zu\n", bytes);
    return getenv("FAIL_FRAME") ? NULL : malloc(bytes);
}
void scratch_free(void *owner) {
    fprintf(stderr, "free\n");
    free(owner);
}
"""


def trace_frame(ir: str, expected: str, trace: str, *, all_units: bool = False,
                failure: tuple[str, str] | None = None):
    """Instrument only the frame call sites, leaving descriptor payload allocation unchanged."""
    units = [text for text in re.split(r'(?=^target datalayout)', ir, flags=re.M) if text.strip()]
    if not all_units:
        units = [text for text in units if "define i32 @main(" in text]
    with TemporaryDirectory(prefix='frame-count-') as tmp:
        folder = Path(tmp)
        files = []
        for i, app in enumerate(units):
            app = app.replace('declare ptr @malloc(i64)', 'declare ptr @malloc(i64)\n'
                              'declare ptr @scratch_malloc(i64)\ndeclare void @scratch_free(ptr)')
            app = app.replace('%heap = call ptr @malloc(i64 %bytes)', '%heap = call ptr @scratch_malloc(i64 %bytes)')
            app = app.replace('call void @free(ptr %frame.final)', 'call void @scratch_free(ptr %frame.final)')
            app = app.replace('%frame.fixed = call ptr @malloc(', '%frame.fixed = call ptr @scratch_malloc(')
            app = app.replace('call void @free(ptr %frame.fixed)', 'call void @scratch_free(ptr %frame.fixed)')
            path = folder / f'unit-{i}.ll'
            path.write_text(app)
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', path], check=True, timeout=30)
            files.append(path)
        (folder / 'trace.c').write_text(TRACE)
        subprocess.run(['clang-18', *files, 'trace.c', '-o', 'app'], cwd=folder, check=True, timeout=30)
        cases = [({}, 0, expected, trace)]
        if failure is not None:
            cases.append(({'FAIL_FRAME': '1'}, 1, *failure))
        for env, code, stdout, stderr in cases:
            result = subprocess.run([folder / 'app'], env=env, text=True, capture_output=True, timeout=5)
            if (result.returncode, result.stdout, result.stderr) != (code, stdout, stderr):
                raise AssertionError((env, code, stdout, stderr, result))


def main(sdk: Path):
    # The first call skips all acquisitions. The next reaches three iterations and a finalizer.
    out = '7|1236'
    trace_frame(run_case(sdk, SOURCE.replace(',127>', ',126>'), out), out, '')
    trace_frame(run_case(sdk, SOURCE, out), out, 'alloc 2056\nfree\n',
                failure=('7|', 'alloc 2056\nallocation_failed\n'))


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())

"""Run the C++ named-call and incremental recovery oracle on fresh LLVM."""
import os
import sys
from pathlib import Path
import tempfile

from llvm_writable_revisions import revisions
from named_arguments_native import prove, prove_methods, prove_qualifier

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
case, flavor = sys.argv[1:3]
del sys.argv[1:3]
with tempfile.TemporaryDirectory() as work:
    if case == "defaults":
        api = r'''function label(string $text="first-long-enough-for-heap\0B", bool $show=true, float $rate=2.5):string {
            if ($show && $rate === 2.5) { return $text; } return "hidden";
        }'''
        omitted = 'function implicitLabel():string { return label(); }'
        explicit = 'function explicitLabel():string { return label(rate:2.5, show:true, text:"fixed"); }'
        main = 'echo implicitLabel(),"|",explicitLabel(); return 8;'
        edited = api.replace("first-", "other-")
        revisions(Path(work), flavor, dict(main=main, api=api, omitted=omitted, explicit=explicit), [
            (None, None, b"first-long-enough-for-heap\0B|fixed"),
            ("api", edited, b"other-long-enough-for-heap\0B|fixed"),
            ("api", edited.replace("show=true", "show=false"), b"hidden|fixed"),
            (None, None, b"hidden|fixed"),
        ], restart_before=(2,), rebuilt={1: ["omitted"], 2: ["omitted"], 3: []})
    elif case == "qualifier":
        prove_qualifier(Path(work), run_revisions=revisions, restart_before=(4,))
    elif case == "methods":
        prove_methods(Path(work), flavor, run_revisions=revisions)
    else:
        assert case == "functions"
        prove(Path(work), flavor, quick=True, run_revisions=revisions)

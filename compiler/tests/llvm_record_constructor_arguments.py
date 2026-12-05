"""By-value nested record constructors, owner identity and incremental signature repair."""
from pathlib import Path
import sys
import tempfile

from struct_constructors_native import record_arguments

flavor = sys.argv.pop(1)
with tempfile.TemporaryDirectory() as work:
    record_arguments(Path(work), flavor, llvm=True)

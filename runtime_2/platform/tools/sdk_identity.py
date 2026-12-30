"""Content identity of the compiler shared by a host SDK and its optional targets."""

import hashlib
import json


def compiler_identity(sdk, digest):
    compiler = sdk / "compiler"
    sources = {path.relative_to(compiler).as_posix(): digest(path) for path in sorted(compiler.rglob("*.php"))
               if path.relative_to(compiler).parts[0] != "generated"}
    return hashlib.sha256(json.dumps(sources, sort_keys=True).encode()).hexdigest()

"""Resources owned by one native build session. Its disk checkpoint remains independently usable."""
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
from hashlib import file_digest
import os
from pathlib import Path
import re
import subprocess
from threading import local


def worker_limit():
    cpus = len(os.sched_getaffinity(0))
    quota = Path("/sys/fs/cgroup/cpu.max")
    if quota.is_file():
        limit, period = quota.read_text().split()
        if limit != "max":
            cpus = min(cpus, int(limit) // int(period))
    return max(1, 2 * cpus // 3)


def stamp(path):
    stat = path.stat()
    return stat.st_dev, stat.st_ino, stat.st_size, stat.st_mtime_ns, stat.st_ctime_ns


class NativeSession:
    def __init__(self, jobs, worker, adaptive=True):
        self.stack = ExitStack()
        self.thread = local()
        self.pool = self.stack.enter_context(ThreadPoolExecutor(jobs))
        self.worker = worker
        self.adaptive = adaptive
        self.files = {}
        self.last = None
        self.edits = {}
        self.hashed = 0
        self.qualification = None

    def close(self):
        self.pool.shutdown(wait=True)
        self.stack.close()

    def digest(self, path):
        identity = stamp(path)
        item = self.files.get(path)
        if item and item[0] == identity:
            return item[1]
        with path.open("rb") as stream:
            value = file_digest(stream, "sha256").hexdigest()
        self.files[path] = identity, value
        self.hashed += 1
        return value

    def qualify(self, clang):
        # Include the actual LLVM shared library in the persisted native action key.
        identity = (self.digest(self.worker), self.digest(Path(clang)), os.environ.get("LD_LIBRARY_PATH"))
        if self.qualification is None or self.qualification[0] != identity:
            target = subprocess.check_output([clang, "-dumpmachine"], text=True).strip()
            libs = subprocess.check_output(["ldd", self.worker], text=True)
            match = re.search(r"libLLVM(?:-18|\.so\.18)[^ ]* => (.+?) \(", libs)
            library = Path(match[1]) if match and target.startswith("x86_64-") else None
            self.qualification = identity, target, library
        _, target, library = self.qualification
        if library:
            return {"binary": identity[0], "library": self.digest(library), "target": target}
        return None

    def compile(self, source, output, level, mode):
        identity = (mode["binary"], mode["library"], level, mode["target"])
        worker = getattr(self.thread, "worker", None)
        if not worker or self.thread.identity != identity or worker.poll() is not None:
            if worker:
                self.thread.close_worker()
            worker = subprocess.Popen([self.worker, level], stdin=subprocess.PIPE, stdout=subprocess.PIPE)
            def stop():
                try:
                    worker.stdin.close()
                except BrokenPipeError:
                    pass
                worker.wait()
                worker.stdout.close()
            self.stack.callback(stop)
            self.thread.worker = None
            if worker.stdout.readline().decode().strip() != mode["target"]:
                stop()
                raise RuntimeError("LLVM worker target does not match the Clang target")
            self.thread.worker = worker
            self.thread.identity = identity
            self.thread.close_worker = stop
        worker.stdin.write(os.fsencode(source) + b"\0" + os.fsencode(output) + b"\0")
        worker.stdin.flush()
        if worker.stdout.readline() != b"ok\n":
            raise RuntimeError(f"LLVM worker failed to compile {source}")

    def candidate(self, state, unit):
        """Use body identities only as hints. Partition bytes determine actual object reuse."""
        if not self.adaptive or not self.last or self.last["context"] != state["context"]:
            return None
        prev = self.last["files"].get(unit)
        now = state["files"][unit]
        if not prev or not isinstance(now["bodies"], dict) or prev["symbols"] != now["symbols"] or prev["environment"] != now["environment"]:
            return None
        changed = [name for name, value in now["bodies"].items() if prev["bodies"].get(name) != value]
        return changed[0] if len(changed) == 1 else None


# Accept only the simple top-level grammar emitted for function-only units. Anything
# involving data identity, metadata, attributes or unusual linkage stays a whole module.
FUNCTION = re.compile(rb"^define (internal )?(i64|ptr|void) @(\w+)\(([^()\n]*)\) \{\n.*?^\}\n", re.M | re.S)
DECL = re.compile(rb"declare (?:void|ptr|i\d+) @\w+\((?:[\w, ]*)\)")
PARAMS = re.compile(rb"(?:(?:i\d+|ptr) %\w+(?:, (?:i\d+|ptr) %\w+)*)?")


def partition(text, key):
    """Split one externally visible provider plus its private body from its siblings."""
    definitions = list(FUNCTION.finditer(text))
    header = FUNCTION.sub(b"", text)
    if not definitions or any(line and not DECL.fullmatch(line) for line in header.splitlines()):
        return None
    suffix = b"_fn_" + key.encode().hex().encode()
    chosen = [f[3] for f in definitions if not f[1] and f[3].endswith(suffix)]
    if len(chosen) != 1:
        return None
    hot = chosen[0]
    groups = [[], []]
    declarations = [[], []]
    privates = [set(), set()]
    for fn in definitions:
        if not PARAMS.fullmatch(fn[4]):
            return None
        side = int(fn[3] in (hot, hot + b"_body", hot + b"_staged_body", hot + b"_expression"))
        groups[side].append(fn[0])
        if fn[1]:
            privates[side].add(fn[3])
        else:
            types = re.sub(rb" %\w+", b"", fn[4])
            declarations[1-side].append(b"declare "+fn[2]+b" @"+fn[3]+b"("+types+b")\n")
    if not groups[0] or not declarations[1]:
        return None
    result = []
    for side in range(2):
        bodies = b"".join(groups[side])
        refs = set(re.findall(rb"@(\w+)", bodies))
        if refs & privates[1-side]:
            return None
        result.append(header+b"".join(declarations[side])+bodies)
    return result

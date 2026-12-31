"""Measure header and object facts separately for three Apple SDKs."""
import json
from pathlib import Path
import platform
import re
import subprocess
import sys
import tempfile


def run(*command):
    return subprocess.check_output(command, text=True).strip()


def probe(sdk, triple, platform_id, floor, output):
    root = run("xcrun", "--sdk", sdk, "--show-sdk-path")
    clang = ["xcrun", "--sdk", sdk, "clang", "-target", triple, "-isysroot", root,
             "-Wall", "-Wextra", "-Werror", str(Path(__file__).with_name("facts.c"))]
    ir = run(*clang, "-S", "-emit-llvm", "-o", "-")
    target = dict(re.findall(r'^target (\w+) = "([^"]+)"', ir, re.M))
    if target["triple"] != triple:
        raise ValueError(target)
    fields = ("stat_size stat_align st_size st_mtimespec dirent_size d_name rusage_size "
              "ru_maxrss timespec_size O_CREAT O_EXCL O_NOFOLLOW AT_FDCWD CLOCK_MONOTONIC "
              "EAGAIN ENOTSUP").split()
    constants = re.search(r"^@facts = .*", ir, re.M).group()
    values = [int(value) for value in re.findall(r"i64 (-?\d+)", constants)]
    if len(fields) != len(values):
        raise ValueError(constants)
    binary = output / sdk
    run(*clang, "-o", binary)
    version = run("xcrun", "vtool", "-show-build", binary)
    if (run("xcrun", "lipo", "-archs", binary) != "arm64"
            or not re.search(r"platform\s+" + platform_id + r"\b", version)
            or not re.search(r"minos\s+" + re.escape(floor) + r"\s", version)):
        raise ValueError(version)
    if sdk == "macosx":
        run(binary)
    receipt = dict(target=target, sdk=root, build=version, facts=dict(zip(fields, values)),
                   libraries=run("xcrun", "otool", "-L", binary))
    data = json.dumps(receipt, indent=2)
    print(data, flush=True)
    (output / (sdk + ".json")).write_text(data + "\n")


def filesystem(output):
    symbols = run('xcrun', '--sdk', 'macosx', 'clang', '-target', 'arm64-apple-macosx15.0.0',
                  '-std=c17', '-Wall', '-Wextra', '-Werror', '-S', '-emit-llvm', '-o', '-',
                  Path(__file__).with_name('symbols.c'))
    (output / 'filesystem-symbols.ll').write_text(symbols + '\n')
    print('\n'.join(line for line in symbols.splitlines() if line.startswith('@symbol_')), flush=True)
    binary = output / 'filesystem'
    run('xcrun', '--sdk', 'macosx', 'clang', '-target', 'arm64-apple-macosx15.0.0',
        '-Wall', '-Wextra', '-Werror', Path(__file__).with_name('filesystem.c'), '-o', binary)
    with tempfile.TemporaryDirectory(dir=output) as directory:
        result = subprocess.check_output([binary], cwd=directory, text=True, timeout=15)
        if list(Path(directory).iterdir()):
            raise SystemExit('Filesystem probe left a directory entry')
    print(result, flush=True)
    (output / 'filesystem.json').write_text(result)


def audit_providers(output):
    """Report unmodified Linux probe compatibility without claiming provider support."""
    root = Path(__file__).resolve().parents[3]
    results = {}
    for family in ('datetime', 'filesystem', 'io', 'process', 'curl', 'mysqli', 'ui', 'webview', 'fcgi'):
        for source in sorted((root / family).glob('*.c')):
            result = subprocess.run(
                ['xcrun', '--sdk', 'macosx', 'clang', '-target', 'arm64-apple-macosx15.0.0',
                 '-Wall', '-Wextra', '-Werror', '-fsyntax-only', '-ferror-limit=2', source],
                text=True, capture_output=True)
            name = str(source.relative_to(root))
            results[name] = dict(compiles=result.returncode == 0, diagnostics=result.stderr)
            print(name, 'OK' if result.returncode == 0 else result.stderr.splitlines()[:1])
    (output / 'provider-audit.json').write_text(json.dumps(results, indent=2) + '\n')


if __name__ == "__main__":
    output = Path(sys.argv[1]).resolve()
    output.mkdir()
    if platform.machine() != "arm64" or platform.mac_ver()[0].split(".")[0] != "15":
        raise SystemExit("Expected an Apple Silicon macOS 15 host")
    print(run("sw_vers"), run("xcodebuild", "-version"), run("xcrun", "clang", "--version"), flush=True)
    probe("macosx", "arm64-apple-macosx15.0.0", "MACOS", "15.0", output)
    probe("iphoneos", "arm64-apple-ios18.0.0", "IOS", "18.0", output)
    probe("iphonesimulator", "arm64-apple-ios18.0.0-simulator", "IOSSIMULATOR", "18.0", output)
    audit_providers(output)
    filesystem(output)

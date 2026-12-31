"""Measure one Linux host. This does not select or qualify an installed SDK."""

import argparse
import json
from pathlib import Path
import platform
import re
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
RUNTIME = HERE.parents[2]
BASELINES = {"x86_64": "x86-64-v2", "aarch64": "armv8-a"}


def require(condition, message):
    if not condition:
        raise SystemExit(message)


def check_host(environment, arch):
    release = platform.freedesktop_os_release()
    require(platform.system() == "Linux" and platform.machine() == arch, "Wrong OS or architecture")
    require((release["ID"], release["VERSION_ID"]) == ("ubuntu", "24.04"), "Expected Ubuntu 24.04")
    kernel = platform.release().lower()
    if environment == "wsl2":
        require("wsl2" in kernel and arch == "x86_64", "Expected an x86-64 WSL2 guest")
    else:
        require("microsoft" not in kernel and "wsl" not in kernel, "WSL requires a separate run")
    check_cpu(arch, Path("/proc/cpuinfo").read_text())
    return release["PRETTY_NAME"]


def check_cpu(arch, cpuinfo):
    if arch == "x86_64":
        name = "flags"
        required = set("cx16 lahf_lm popcnt pni ssse3 sse4_1 sse4_2".split())
    else:
        name = "Features"
        required = {"fp", "asimd"}
    rows = re.findall(rf"^{name}[ \t]*:[ \t]*(.*)$", cpuinfo, re.M)
    cores = len(re.findall(r"^processor[ \t]*:", cpuinfo, re.M))
    require(rows and len(rows) == cores and all(required <= set(row.split()) for row in rows),
            "Missing " + BASELINES[arch] + " CPU features")


def run(*args):
    return subprocess.check_output(args, text=True).strip()


def check_filesystem_headers(cc, row):
    """Match the entire provider row to the selected native libc headers."""
    expressions = {
        "filesystem_status": {
            "stat_bytes": "sizeof(struct stat)", "stat_alignment": "_Alignof(struct stat)",
            "mode_offset": "offsetof(struct stat, st_mode)", "mode_bytes": "sizeof(mode_t)",
            "size_offset": "offsetof(struct stat, st_size)", "mtime_seconds_offset": "offsetof(struct stat, st_mtim.tv_sec)",
            "word_alignment": "_Alignof(off_t)", "current_directory": "AT_FDCWD",
            "no_follow": "AT_SYMLINK_NOFOLLOW", "type_mask": "S_IFMT", "regular": "S_IFREG",
            "directory": "S_IFDIR", "symbolic_link": "S_IFLNK",
        },
        "filesystem_snapshot": {
            "device_offset": "offsetof(struct stat, st_dev)", "inode_offset": "offsetof(struct stat, st_ino)",
            "identity_alignment": "_Alignof(dev_t)", "open_readonly": "O_RDONLY",
            "open_close_on_exec": "O_CLOEXEC", "open_no_follow": "O_NOFOLLOW",
            "open_nonblocking": "O_NONBLOCK", "errno_alignment": "_Alignof(int)", "interrupted": "EINTR",
        },
        "filesystem_copy": {
            "open_writeonly": "O_WRONLY", "open_create": "O_CREAT", "no_entry": "ENOENT",
            "permission_mask": "(S_ISUID | S_ISGID | S_ISVTX | S_IRWXU | S_IRWXG | S_IRWXO)",
        },
        "filesystem_lock": {"open_readwrite": "O_RDWR", "create_mode": "0666"},
    }
    source = ["#define _GNU_SOURCE 1", "#include <errno.h>", "#include <stddef.h>",
              "#include <fcntl.h>", "#include <sys/stat.h>"]
    require(row.keys() == expressions.keys(), "Unexpected filesystem operations")
    for section, fields in expressions.items():
        require(row[section].keys() == fields.keys(), f"Unexpected fields in {section}")
        for key, expression in fields.items():
            value = row[section][key]
            require(type(value) is int, f"Invalid {section}.{key}")
            source.append(f'_Static_assert(({expression}) == {value}, "{section}.{key}");')
    subprocess.run([*cc, "-x", "c", "-fsyntax-only", "-"], input="\n".join(source), text=True, check=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("environment", choices=("linux", "wsl2"))
    parser.add_argument("arch", choices=BASELINES)
    args = parser.parse_args()
    os_name = check_host(args.environment, args.arch)
    php = run("php", "-r", "echo PHP_VERSION;")
    require(php.startswith("8.5."), "Expected PHP 8.5")
    flags = ["-O2", "-march=" + BASELINES[args.arch], "-Wall", "-Wextra", "-Werror"]
    cc = ["clang-18", "-std=c17", *flags]
    witnesses = ["datetime/clock_abi", "datetime/utc_abi", "filesystem/scan_abi",
                 "filesystem/stage_abi", "filesystem/pin_abi", "filesystem/lock_abi",
                 "io/abi", "json/boxed_number_abi", "process/current_abi",
                 "process/peak_abi", "process/shell_abi"]
    witnesses.extend(["filesystem/snapshot_abi", "filesystem/status_abi"])
    run(*cc, "-DSCPP_JSON_NUMERIC_MASK=2", "-DSCPP_JSON_FREE_RESULT=void", "-fsyntax-only", *(RUNTIME / (name + ".c") for name in witnesses))
    with tempfile.TemporaryDirectory() as work:
        root = Path(work)
        ir = root / "stamp.ll"
        run(*cc, "-S", "-emit-llvm", HERE / "stamp.c", "-o", ir)
        target = dict(re.findall(r'^target (\w+) = "([^"]+)"', ir.read_text(), re.M))
        require(re.fullmatch(args.arch + r"-\w+-linux-gnu", target["triple"]), "Unexpected target")
        run("clang-18", *flags, "-c", ir, "-o", root / "stamp.o")
        run("llvm-ar-18", "rcs", root / "libstamp.a", root / "stamp.o")
        run("clang++-18", "-std=c++23", "-stdlib=libc++", *flags,
            "-x", "c++", "-include", "version", "-fsyntax-only", "/dev/null")
        run(*cc, "--ld-path=ld.lld-18", HERE / "probe.c", root / "libstamp.a", "-o", root / "probe")
        facts = json.loads(subprocess.check_output([root / "probe"], cwd=root))
    alpha = json.loads((RUNTIME.parent / "compiler/metadata/linux-x86_64.json").read_text())
    catalog = json.loads((RUNTIME / "platform/linux/filesystem.json").read_text())
    require(catalog["revision"] == 1, "Unknown Linux filesystem catalog")
    row = catalog["targets"][target["triple"]]
    check_filesystem_headers(cc, row)
    reference = {**row["filesystem_status"], **row["filesystem_snapshot"],
                 **alpha["filesystem_directory"], **alpha["process_peak_rss"]}
    original = {**alpha["filesystem_status"], **alpha["filesystem_snapshot"], **alpha["filesystem_directory"],
                **alpha["process_peak_rss"]}
    differences = {k: original[k] for k, v in facts.items() if v != original[k]}
    expected_target = {"triple": alpha["triple"], "datalayout": alpha["layout"]}
    if args.arch == "aarch64":
        expected_target = {"triple": "aarch64-unknown-linux-gnu",
                           "datalayout": "e-m:e-i8:8:32-i16:16:32-i64:64-i128:128-n32:64-S128"}
    require(target == expected_target and all(reference[k] == v for k, v in facts.items()),
            f"Mismatch with {args.arch} observations: {target} {facts}")
    print(json.dumps(dict(environment=args.environment, os=os_name, kernel=platform.release(),
                          baseline=BASELINES[args.arch], php=php, clang=run("clang-18", "--version").splitlines()[0],
                          linker=run("ld.lld-18", "--version"), libc=run("getconf", "GNU_LIBC_VERSION"),
                          target=target, observed=facts, differing_x86_64_values=differences,
                          header_witnesses=witnesses), indent=2))


if __name__ == "__main__":
    main()

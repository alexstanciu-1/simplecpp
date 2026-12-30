"""Optional no-LTO provider identity test. Run after building the default preset."""

from pathlib import Path
import subprocess
import tempfile


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[4]


def check(directory: Path) -> None:
    def run(*args):
        subprocess.run(args, cwd=directory, check=True)

    run("php", HERE / "check.php", directory)
    flags = ["-O2", "-fno-lto", "-ffunction-sections", "-fdata-sections"]
    cpp = ["-std=c++23", "-stdlib=libc++", "-I.", "-I", ROOT / "runtime/generated/public",
           "-I", ROOT / "compiler/05_backend/native"]
    run("clang++", *flags, *cpp, "-c", HERE / "providers.cpp", "-o", "providers.o")
    build = ROOT / "build/clang"
    for extension, options in (("cpp", cpp), ("ll", ["-Wno-override-module"])):
        archive = f"libtable-{extension}.a"
        run("clang++", *flags, *options, "-c", f"table.{extension}", "-o", "table.o")
        run("ar", "rcs", archive, "table.o")
        run("clang++", "-stdlib=libc++", "-fno-lto", "-Wl,--gc-sections", "providers.o", archive,
            build / "libscpp_llvm_support.a", build / "libscpp_runtime.a", "-o", "probe")
        run("./probe")
        print(f"{extension} provider checks passed")


if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as work:
        check(Path(work))

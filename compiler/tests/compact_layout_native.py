"""Check compact field layout and restricted union lifetime on both IR backends."""
import argparse
import os
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]

# The full two-backend check took 3.70 s in a focused batch and 3.68 s in
# isolation. It also checks restricted unions and their native runtime paths.
# The grouped inline-struct test provides a separate fast scalar-default check.
SOURCE = """
struct Header {
    public uint8 $tag = 255;
    public uint8 $code = 23;
    public int $length = 42;
}
struct Pair {
    public int $left = 11;
    public int $right = 22;
}
union Scalar {
    public uint8 $tag;
    public int $whole;
    public float $fraction;
    public Pair $pair;
    public fixed_array<byte,3> $bytes;
}
class Holder { public Scalar $value; }
function switch_arm(Holder $holder): int {
    $holder->value->whole = 99;
    return 40;
}
function fail(): float {
    throw new Exception("F");
}
function make_scalar(): Scalar { return new Scalar(); }
function copy_scalar(Scalar $value): Scalar { return $value; }
$value = make_scalar();
if (cli_argc() === 2) echo $value->whole;
$value->whole = 42;
$copy = copy_scalar($value);
try {
    $value->fraction = fail();
} catch (Exception $err) {
    echo $err->get_message(), ":", $value->whole, ":";
}
$value->fraction = 1.5;
if (cli_argc() === 3) echo $value->whole;
echo ($value->fraction === 1.5 ? "yes" : "no"), ":", $copy->whole, ":";
$pair Pair;
$value->pair = $pair;
if (cli_argc() === 4) {
    $holder = new Holder();
    $holder->value->pair = $pair;
    $holder->value->pair->right = switch_arm($holder);
}
$value->pair->right = 65;
echo $value->pair->left, ":", $value->pair->right, ":", $pair->right, ":";
$bytes fixed_array<byte,3> = [2,3,5];
$value->bytes = $bytes;
echo $value->bytes[2], ":";
echo layout_offsetof(Scalar, whole) === layout_offsetof(Scalar, pair) ? "overlap:" : "split:";
$header Header;
$header->tag = (uint8)254;
echo $header->tag, ":", $header->code, ":", $header->length, ":";
echo layout_sizeof(Header), ":", layout_alignof(Header), ":", layout_offsetof(Header, length), ":";
echo layout_offsetof(Header, code), ":", layout_field_sizeof(Header, tag);
"""


def check(args, work, mode, suffix):
    source = work / 'compact.phs'
    source.write_text(SOURCE)
    emitted = work / ('compact.' + suffix)
    subprocess.run([args.php, ROOT / 'compiler/tools/lowered_ir.php', mode, source, emitted],
                   check=True, env={**os.environ, 'XDEBUG_MODE': 'off'}, stdout=subprocess.DEVNULL)
    inputs = [emitted]
    if suffix == 'll':
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', emitted], check=True)
        native = ROOT / 'compiler/05_backend/emit_llvm/native'
        inputs.extend(native / file for file in ('entry.cpp', 'cleanup.cpp', 'errors.cpp', 'packs.cpp', 'owners.cpp'))
        bindings = emitted.with_suffix('.ll.bindings.cpp')
        if bindings.exists():
            inputs.append(bindings)
    exe = work / mode
    subprocess.run([args.clang, '-std=c++23', '-stdlib=libc++', '-Wno-override-module',
                    '-ffunction-sections', '-Wl,--gc-sections', '-I', args.headers,
                    *inputs, args.archive, '-o', exe], check=True)
    for count, expected in (
        (0, (0, b'F:42:yes:42:11:65:22:5:overlap:254:23:42:16:8:8:1:1', b'')),
        (1, (1, b'', b'inactive_union_member\n')),
        (2, (1, b'F:42:', b'inactive_union_member\n')),
        (3, (1, b'F:42:yes:42:', b'inactive_union_member\n')),
    ):
        result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == expected, (mode, result)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++-18')
    parser.add_argument('--archive', type=Path, default=ROOT / 'build/clang/libscpp_runtime.a')
    parser.add_argument('--headers', type=Path, default=ROOT / 'runtime/generated/public')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as work:
        check(args, Path(work), 'structured-cpp', 'cpp')
        check(args, Path(work), 'structured-llvm', 'll')

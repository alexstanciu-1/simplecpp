#!/usr/bin/env bash
# Run from the project root with a fresh disposable directory on dev002.
set -euo pipefail
here=$(dirname "$0")
out=$(realpath -m "$1")
export SCPP_COMPACT_BUFFER=1
for opt in O0 O2 O3 Os; do
    mkdir -p "$out/$opt"
    cp -r "$here/private_header" "$out/$opt/"
    OPT=-$opt bash "$here/../native.sh" "$out/$opt"
done
ir="$out/O2-build/private_header/llvm/private_header/ops.ll"
grep -q 'and i64 ' "$ir"
grep -q 'invoke void @scpp_generic_integer_error' "$ir" || grep -q 'call void @scpp_generic_integer_error' "$ir"
grep -q '@buffer.local.grow(' "$ir"
grep -q '@buffer.local.drop(' "$ir"
grep -q '@scpp_buffer_grow(ptr @.*ptr %p0,' "$ir"
if grep -q '@scpp_checked_byte' "$ir"; then exit 1; fi

# Native conversion errors unwind through finally and reach the program boundary.
while read -r type lo hi; do
    for value in "$lo" "$hi"; do
        app="$out/errors/${type}_${value/-/neg}"
        mkdir -p "$app"
        cp "$here/private_header/module.json" "$app/"
        echo "return narrow($value);" >"$app/main.phs"
        sed "s/TARGET/$type/" >"$app/ops.phs" <<'PHS'
function narrow(int $value):int {
    $b buffer<byte>;
    $b->grow_to(4);
    $b->construct_next((byte)77);
    try {
        $x=(TARGET)$value;
        return (int)$x;
    } finally { echo (int)$b->read_initialized(0); }
}
PHS
        echo '77 integer_cast_out_of_range' >"$app/failure"
    done
done <<'LIMITS'
int8 -129 128
byte -1 256
int16 -32769 32768
uint16 -1 65536
int32 -2147483649 2147483648
uint32 -1 4294967296
LIMITS
bash "$here/../native.sh" "$out/errors"

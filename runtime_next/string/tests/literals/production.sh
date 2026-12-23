#!/usr/bin/env bash
# Use the production runtime for fields, nullable payloads and indexed write-back.
set -euo pipefail
out=${1:?scratch}
p=runtime_next/string/tests
build=${2:-build/clang}
mkdir -p "$out"
cat > "$out/driver.cpp" <<'CPP'
#include <cassert>
#include <cstdint>
#include <stdexcept>
#include <string_view>
extern "C" int64_t fn_Q_export_636f6e73756d6572_636865636b(int64_t);
extern "C" int64_t fn_Q_export_74657874_74657374(int64_t);
int main() {
    assert(fn_Q_export_636f6e73756d6572_636865636b(1)==0);
    assert(fn_Q_export_74657874_74657374(0)==97);
    try { fn_Q_export_636f6e73756d6572_636865636b(0); assert(false); }
    catch (const std::runtime_error& e) { assert(std::string_view(e.what())=="carrier_no_value"); }
}
CPP
for m in cpp llvm; do
    php compiler/tools/lowered_ir.php "$m" "$p/literals/production/module.json" "$out/$m"
    php compiler/tools/lowered_ir.php "$m" "$p/transfers/module.json" "$out/transfers-$m"
    units=("$out/$m"/consumer/use.* "$out/transfers-$m"/text/ops.*)
    if [[ $m == llvm ]]; then units+=("$out/$m/runtime_bindings.cpp"); fi
    clang++ -O2 -std=c++23 -stdlib=libc++ -Wno-override-module -Iruntime/generated/public \
        "$out/driver.cpp" "${units[@]}" -L"$build" -lscpp_llvm_support -lscpp_runtime -o "$out/check-$m"
    "$out/check-$m"
    echo "Production $m passed"
done

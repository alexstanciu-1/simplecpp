#!/usr/bin/env bash
set -euo pipefail
export SPARSE_VISIBLE=1 SPARSE_POLICIES=1
source experiments/sparse_hash/env.sh
mkdir -p "$out/checks"
clang++ "${flags[@]}" -c "$s/abi.cpp" -o "$out/abi.o"
for l in llvm cpp; do
    dir=$out/client-$l
    php "$s/publish.php" "$out/provider-$l" "$l"
    export SPARSE_PROVIDER=$out/provider-$l/pkg
    SPARSE_CONSUMER=1 php "$s/publish.php" "$dir" "$l"
    pin=$(php -r 'echo json_decode(file_get_contents($argv[1]),true)["publication"];' "$dir/pkg/module.json")
    clang++ "${flags[@]}" -fuse-ld=lld "$s/client.cpp" "$out/abi.o" -nostdlib++ -Wl,--start-group "$dir/pkg/$pin/"*.a "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a /usr/lib/llvm-18/lib/{libc++,libc++abi,libunwind}.a -Wl,--end-group -lpthread -o "$out/checks/$l-client"
    "$out/checks/$l-client"
    echo "$l consumer passed"
done

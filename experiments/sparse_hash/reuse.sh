#!/usr/bin/env bash
set -euo pipefail
source experiments/sparse_hash/env.sh
export SPARSE_VISIBLE=1 SPARSE_POLICIES=1 SPARSE_REBUILD_TRACE=1 SPARSE_CONSUMER=1
for l in llvm cpp; do
    export SPARSE_PROVIDER=$out/provider-$l/pkg SPARSE_CLIENT_SOURCE=$out/edit.inc
    dir=$out/client-$l
    test -f "$dir/pkg/module.json"
    cp "$s/client.inc" "$SPARSE_CLIENT_SOURCE"
    cp "$dir/pkg/module.json" "$out/base-$l.json"
    run(){ php "$s/publish.php" "$dir" "$l"; }
    [[ $(run) == 0 ]]
    sed -i 's/put($n,42)/put($n,43)/' "$SPARSE_CLIENT_SOURCE"
    [[ $(run) == 1 ]]
    ! cmp -s "$dir/pkg/module.json" "$out/base-$l.json"
    [[ $(run) == 0 ]]
    cp "$s/client.inc" "$SPARSE_CLIENT_SOURCE"
    [[ $(run) == 1 ]]
    cmp "$dir/pkg/module.json" "$out/base-$l.json"
    [[ $(run) == 0 ]]
    nm -u "$dir/work/collections/library-$l/provider.a" | grep ' U g_key_equal_word$'
    echo "$l no-op, edit, no-op, restore and no-op passed"
done

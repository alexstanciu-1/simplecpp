#!/usr/bin/env bash
# Run from a numeric + JSON checkout on dev002. These are normal module imports.
set -euo pipefail
out=$(realpath -m "${1:?expected a fresh disposable directory}")
here=$(dirname "$0")
mkdir "$out"
php "$here/profiles.php" "$out/profiles"
for name in text_builder string_parts_builder json_document json_pull_reader json_fields; do
    mkdir "$out/$name"
    cp "$here/providers/$name.phs" "$out/$name/main.phs"
    modules='[]'
    if [[ $name == json_* ]]; then modules='["json"]'; fi
    printf '{"entry":"main.phs","general_api":true,"sources":["main.phs"],"dependencies":{"runtime":{"modules":%s}}}\n' \
        "$modules" >"$out/$name/module.json"
done
export SCPP_COMPACT_BUFFER=1 SCPP_SHARED_GENERICS=unified ASAN_OPTIONS=detect_leaks=1
bash "$here/../unified_composition/native.sh" "$out"

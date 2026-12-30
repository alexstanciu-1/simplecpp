#!/usr/bin/env bash
# Publish only the text SDK, relocate it, then use its ordinary launcher.
set -euo pipefail
[[ $(uname -m) == x86_64 ]]
publisher=$(realpath "${1:?expected publisher checkout}")
out=$(realpath "${2:?expected result directory}")
cd "$out"
export SCPP_PHP_EXECUTABLE=php
export PATH="/usr/lib/llvm-18/bin:$PATH"
sdk="$out/staged SDK"
bash "$publisher/runtime_2/stage.sh" "$sdk" --target=linux-arm64
php "$sdk/compiler/metadata/publish.php" "$sdk/compiler/generated"
php "$sdk/publish_text.php"
php "$sdk/publish_text_archive.php" "$out/text" -O2
mv "$sdk" "$out/moved SDK"
launcher="$out/moved SDK/scpp"
"$launcher" targets | tee targets.txt
grep -Fx 'linux-arm64 aarch64-unknown-linux-gnu' targets.txt
"$launcher" doctor --target=linux-arm64 | tee doctor.txt
grep -Fx 'Target catalog verified' doctor.txt
project="$out/starter"
"$launcher" new "$project"
for profile in debug release; do
    flags=(--target=linux-arm64)
    if [[ $profile == release ]]; then flags+=(--release); fi
    product=$("$launcher" build "$project" "${flags[@]}")
    [[ $product == "$project/build/$profile-linux-arm64/"* && -x $product ]]
    cp -L "$product" "starter-$profile"
    cmp "$product" "starter-$profile"
    for operation in run test; do
        log="refused-$operation-$profile.txt"
        status=0
        "$launcher" "$operation" "$project" "${flags[@]}" > "$log" 2>&1 || status=$?
        [[ $status == 1 ]]
        grep -F 'Cannot execute a foreign SDK target' "$log"
    done
done

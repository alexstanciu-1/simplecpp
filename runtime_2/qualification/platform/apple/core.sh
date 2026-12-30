#!/usr/bin/env bash
# Replay Core publishers in staging order while retaining each independent diagnostic.
set -euo pipefail
source_root=$(cd "$1" && pwd)
work=$2
sdk="$work/sdk"
export SCPP_PHP_EXECUTABLE=php XDEBUG_MODE=off
export PATH="$(brew --prefix coreutils)/libexec/gnubin:$(brew --prefix llvm@18)/bin:$PATH"
mkdir "$work"
test "$(uname -m)" = arm64
git -C "$source_root" rev-parse HEAD | tee "$work/revision.txt"
bash "$source_root/runtime_2/stage.sh" "$sdk" --target=macos-arm64
cd "$work"
failed=0
publish_component() {
  local name=$1
  shift
  if php "$@" > "$name.log" 2>&1; then
    printf '%s\tpass\n' "$name" | tee -a results.tsv
  else
    printf '%s\tfail\n' "$name" | tee -a results.tsv
    failed=1
  fi
  cat "$name.log"
}
publish_component metadata "$sdk/compiler/metadata/publish.php" "$sdk/compiler/generated" \
  --profile=private-boxed-packed-history-proof-v1 --cooperative-async
publish_component text "$sdk/publish_text.php"
publish_component text_archive "$sdk/publish_text_archive.php" "$work/text-archive" -O2
for name in sparse_cursor query form json json_structural filesystem fields; do
  publish_component "$name" "$sdk/publish_$name.php"
done
publish_component cooperative "$sdk/publish_cooperative.php" --activate
publish_component worker_probe "$sdk/publish_worker_probe.php" --activate
cp "$sdk/runtime_2/module.json" "$work/catalog.json"
exit "$failed"

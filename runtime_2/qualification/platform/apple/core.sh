#!/usr/bin/env bash
# Replay Core publishers in staging order while retaining each independent diagnostic.
set -euo pipefail
source_root=$(cd "$1" && pwd)
checks=$(cd "$(dirname "$0")" && pwd)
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
if grep -q $'worker_probe\tpass' results.tsv; then
  mkdir workers
  cp "$source_root/compiler/tests/compiler_capabilities/release/workers.phs" workers/main.phs
  printf '%s\n' '{"name":"consumer","entry":"main.phs","sources":["main.phs"]}' > workers/module.json
  for mode in debug release; do
    args=(workers)
    if [[ "$mode" == release ]]; then args+=(--release); fi
    if ! product=$("$sdk/scpp" build "${args[@]}" 2>"workers-$mode.log"); then
      cat "workers-$mode.log"
      printf 'workers-%s\tfail\n' "$mode" | tee -a results.tsv
      failed=1
      continue
    fi
    for wait in active sleep; do
      if SCPP_MT_WAIT="$wait" timeout 20 "$product" > "workers-$mode-$wait.log" 2>&1 &&
          printf '48|95|59|3' | cmp - "workers-$mode-$wait.log"; then
        printf 'workers-%s-%s\tpass\n' "$mode" "$wait" | tee -a results.tsv
      else
        cat "workers-$mode-$wait.log"
        printf 'workers-%s-%s\tfail\n' "$mode" "$wait" | tee -a results.tsv
        failed=1
      fi
    done
  done
fi
check_program() {
  local name=$1 expected=$2
  shift 2
  if timeout 60 "$sdk/scpp" run "$name" --release -- "$@" > "$name-run.log" 2>&1 &&
      printf '%s' "$expected" | cmp - "$name-run.log"; then
    printf '%s-run\tpass\n' "$name" | tee -a results.tsv
  else
    cat "$name-run.log"
    printf '%s-run\tfail\n' "$name" | tee -a results.tsv
    failed=1
  fi
}
if grep -q $'cooperative\tpass' results.tsv; then
  cp -R "$source_root/runtime_2/qualification/authored_scheduler/timers" timers
  check_program timers OIJMP2 short
fi
if grep -q $'^json\tpass' results.tsv; then
  mkdir decimal
  cat > decimal/module.json <<'JSON'
{"name":"decimal","entry":"main.phs","sources":["main.phs"],"dependencies":{"runtime":{"modules":["json"]}}}
JSON
  cat > decimal/main.phs <<'PHS'
$value dynamic = null;
take($value,$error,$ok) = json_decode("[1.25,-2.5e1]");
if (!$ok) return 1;
echo json_encode($value);
return 0;
PHS
  check_program decimal '[1.25,-25]'
fi
if grep -q $'^filesystem\tpass' results.tsv; then
  if python3 -B "$checks/filesystem.py" "$sdk" "$source_root" "$work/files" >filesystem-run.log 2>&1; then
    printf 'filesystem-run\tpass\n' | tee -a results.tsv
  else
    printf 'filesystem-run\tfail\n' | tee -a results.tsv
    failed=1
  fi
  cat filesystem-run.log
fi
exit "$failed"

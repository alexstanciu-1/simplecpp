#!/usr/bin/env bash
# Exercise the installed launcher and real application object graph for one native target.
set -euo pipefail
out=$(realpath -m "${1:?expected a fresh work directory}")
mkdir "$out"
case "$(uname -m)" in
  x86_64) target=linux-x86_64; other=linux-arm64; machine='Advanced Micro Devices X86-64' ;;
  aarch64) target=linux-arm64; other=linux-x86_64; machine=AArch64 ;;
  *) exit 2 ;;
esac
export SCPP_PHP_EXECUTABLE=${SCPP_PHP_EXECUTABLE:-php}
sdk="$out/SDK with spaces"
bash runtime_2/stage.sh "$sdk" "--target=$target" --boxed-sdk --cooperative-async --threaded-workers
mutex=$(jq -er .workers.mutex_bytes "$sdk/compiler/metadata/installed-target.json")
clang -std=c17 -DSCPP_MUTEX_BYTES="$mutex" -fsyntax-only runtime_2/qualification/worker_host/probe.c
mv "$sdk" "$out/moved SDK"
sdk="$out/moved SDK"
launcher="$sdk/scpp"
"$launcher" targets | grep -F "$target "
"$launcher" doctor --target="$target"
python3 -B runtime_2/qualification/platform/check_observation.py "$sdk"
python3 -B runtime_2/qualification/platform/check_handles.py "$sdk" "$SCPP_PHP_EXECUTABLE"
python3 -B runtime_2/qualification/platform/check_system_error.py "$sdk"
PHP="$SCPP_PHP_EXECUTABLE" python3 -B runtime_2/qualification/filesystem_scan/native_errors.py "$sdk"
python3 -B runtime_2/qualification/authored_scheduler/check_installed.py --host-fault-sdk "$sdk" --work "$out/timer"
cp -r runtime_2/qualification/filesystem_lock "$out/lock"
ln -s "$out/held" "$out/alias"
[[ "$("$launcher" run "$out/lock" -- "$out/held" "$out/alias")" == verified ]]
mkdir "$out/workers"
cp compiler/tests/compiler_capabilities/release/workers.phs "$out/workers/main.phs"
echo '{"name":"consumer","entry":"main.phs","sources":["main.phs"]}' > "$out/workers/module.json"
worker=$("$launcher" build "$out/workers" --release)
for wait in active sleep; do
  [[ "$(SCPP_MT_WAIT="$wait" timeout 20 "$worker")" == '48|95|59|3' ]]
done
project="$out/starter"
"$launcher" new "$project"
for opt in '' --release; do
  product=$("$launcher" build "$project" --target="$target" ${opt:+"$opt"})
  LC_ALL=C readelf -h -d "$product" > "$out/elf$opt.txt"
  grep -F 'Machine:' "$out/elf$opt.txt" | grep -F "$machine"
  if grep -Eq 'NEEDED.*(libc\+\+|libstdc\+\+)' "$out/elf$opt.txt"; then exit 1; fi
  [[ "$(env -i "$product")" == 'Hello, world!' ]]
  [[ "$("$launcher" run "$project" ${opt:+"$opt"})" == 'Hello, world!' ]]
done
for bad in "--target=$other" '--target=../uninstalled' '--target='; do
  if "$launcher" build "$project" "$bad" > "$out/bad.log" 2>&1; then exit 1; fi
  grep -F 'Expected an installed SDK target' "$out/bad.log"
done
cp "$sdk/compiler/generated/fundamentals.json" "$out/original.json"
echo '{"target":"mismatch"}' > "$sdk/compiler/generated/fundamentals.json"
if "$launcher" doctor > "$out/mismatch.log" 2>&1; then exit 1; fi
grep -F 'Republish the SDK target' "$out/mismatch.log"
cp "$out/original.json" "$sdk/compiler/generated/fundamentals.json"
"$launcher" doctor
python3 runtime_2/qualification/core_frozen/check.py "$sdk" "$out/core"
descriptor="$sdk/compiler/metadata/installed-target.json"
cp "$descriptor" "$out/descriptor.json"
jq '.cpu = "different-baseline"' "$out/descriptor.json" > "$descriptor"
if "$launcher" build "$project" > "$out/stale.log" 2>&1; then exit 1; fi
grep -F 'Republish the standalone runtime_2 compiler catalog' "$out/stale.log"
[[ "$("$product")" == 'Hello, world!' ]]
cp "$out/descriptor.json" "$descriptor"
[[ "$("$launcher" run "$project")" == 'Hello, world!' ]]

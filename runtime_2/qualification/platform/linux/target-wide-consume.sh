#!/usr/bin/env bash
# This x86-64 consumer runs natively and under emulation on an ARM64 runner.
set -euo pipefail
[[ $(uname -m) == x86_64 && ! -e /usr/aarch64-linux-gnu && ! -e /usr/lib/gcc-cross ]]
sdk='/opt/SDK trial'
scpp=(env -i PATH= "$sdk/scpp")
manager=(env -i PATH= "$sdk/host-tools/manage-target")
target=--target=linux-arm64
profile=${1:-core}
cd /tmp
for tool in php clang ld.lld ninja aarch64-linux-gnu-gcc; do
    if command -v "$tool"; then exit 1; fi
done
# Changing a receipt for the same triple must refresh the active link plan.
selected_archive() {
    # shellcheck disable=SC2016 # PHP variables belong to the bundled interpreter.
    "$sdk/host-tools/bin/php" -n -r '
        $root = $argv[1] . "/targets/";
        $id = hash_file("sha256", $argv[2] . "/target.json");
        $selection = json_decode(file_get_contents($root . "selection.json"), true);
        if ($selection["active"] !== $id) exit(1);
        $plan = json_decode(file_get_contents(
            "starter/.scpp/release-linux-arm64/compiler/native/llvm-current/build.json"
        ), true)["plan"];
        $found = false;
        foreach ($plan["inputs"] as [$path, $digest]) {
            if (!str_contains($path, "/runtime_2/fields/")) continue;
            if (!str_starts_with($path, $root . $id . "/runtime_2/fields/")) exit(1);
            if (hash_file("sha256", $path) !== $digest) exit(1);
            $found = true;
        }
        if (!$found) exit(1);
        echo "Linked active archive for ", $argv[2], " ", $id, PHP_EOL;
    ' "$sdk" "$1"
}
"${scpp[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\n')
cp -r /project service_app
"${scpp[@]}" new starter
native=$("${scpp[@]}" build starter --release)
sha256sum "$native" > native.sha256
"${manager[@]}" add /core
core=$("${scpp[@]}" build starter "$target" --release)
sha256sum "$core" > core.sha256
selected_archive /core
# An ARM64 Core target must never inherit the native Wide providers.
if "${scpp[@]}" build service_app "$target" > core-error 2>&1; then exit 1; fi
grep -Fx 'Unknown submodule: runtime::regex' core-error
native_profile() {
    case $profile in
        core)
            if "${scpp[@]}" build service_app > native-error 2>&1; then exit 1; fi
            cmp native-error core-error ;;
        wide)
            "${scpp[@]}" run service_app | cmp - <(printf '{"route":"c"}|closed') ;;
        *) exit 2 ;;
    esac
}
native_profile
cp "$sdk/targets/selection.json" installed
if "${manager[@]}" add /incomplete > incomplete-error 2>&1; then exit 1; fi
grep -F 'Unexpected ARM64 companion library set' incomplete-error
cmp installed "$sdk/targets/selection.json"
"${manager[@]}" add /wide
"${scpp[@]}" doctor "$target"
"${scpp[@]}" build starter "$target" --release
selected_archive /wide
sha256sum "$core" > wide-starter.sha256
native_profile
for mode in debug release; do
    flags=()
    if [[ $mode == release ]]; then flags+=(--release); fi
    product=$("${scpp[@]}" build service_app "$target" "${flags[@]}")
    [[ $product == "/tmp/service_app/build/$mode-linux-arm64/service_app" ]]
    cp -L "$product" "/products/service-$mode"
    sha256sum "$product" >> wide.sha256
done
"${manager[@]}" rollback
if "${scpp[@]}" build service_app "$target" > rollback-error 2>&1; then exit 1; fi
cmp core-error rollback-error
sha256sum --check native.sha256 wide-starter.sha256 wide.sha256
"${scpp[@]}" build starter "$target" --release
selected_archive /core
sha256sum --check core.sha256
"${manager[@]}" remove
sha256sum --check native.sha256
"${scpp[@]}" run starter --release | cmp - <(printf 'Hello, world!\n')
native_profile
echo "Native $profile isolation and ARM64 Wide rollback verified"

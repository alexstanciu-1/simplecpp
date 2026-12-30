#!/usr/bin/env bash
# The fresh Ubuntu image contains the system C development files, without compiler tools.
set -euo pipefail
sdk="/opt/SDK trial"
tools="$sdk/host-tools"
for name in php php8.5 clang clang-18 llvm-ar ld.lld ninja; do
    if command -v "$name"; then echo "Unexpected system tool: $name" >&2; exit 1; fi
done
cd "$tools"
sha256sum --check SHA256SUMS
[[ -f /usr/share/zoneinfo/UTC ]]
[[ $(readlink bin/ar) == llvm-ar && $(readlink bin/ld) == ld.lld && $(readlink bin/ldd) == /usr/bin/ldd ]]
[[ $(readlink bin/mv) == /usr/bin/mv && $(readlink bin/rm) == /usr/bin/rm ]]
for command in php clang llvm-ar ld.lld ninja; do
    env -i PATH= "$tools/bin/$command" --version
done
ldd bin/clang | tee /tmp/clang-libs
grep -F "libLLVM.so.18.1 => $tools/" /tmp/clang-libs
grep -F "libclang-cpp.so.18.1 => $tools/" /tmp/clang-libs
cd /tmp
launcher=(env -i PATH= "$sdk/scpp")
if env -i PATH= "$sdk/scpp-selector" 2>selector.err; then exit 1; fi
grep -F 'Expected an inventory and output staging directory' selector.err
"${launcher[@]}" targets
"${launcher[@]}" doctor
"${launcher[@]}" new starter
"${launcher[@]}" check starter
for profile in debug release; do
    flags=()
    if [[ $profile == release ]]; then flags+=(--release); fi
    product=$("${launcher[@]}" build starter "${flags[@]}")
    [[ $product == "/tmp/starter/build/$profile/"* && -x $product ]]
    sha256sum "$product"
    ldd "$product" | tee /tmp/product-libs
    if grep -Eq 'lib(LLVM|clang|php|stdc\+\+|c\+\+)|not found' /tmp/product-libs; then exit 1; fi
    env -i PATH= "$product" | cmp - <(printf 'Hello, world!\n')
    "${launcher[@]}" run starter "${flags[@]}" | cmp - <(printf 'Hello, world!\n')
    "${launcher[@]}" test starter "${flags[@]}"
    echo "$profile starter build, run and test passed with empty incoming PATH"
done
# The starter may never invoke Ninja or ar. Publish a real authored library too.
mkdir library
printf '%s\n' '{"name":"example","kind":"library","sources":["main.phs"]}' > library/module.json
printf '%s\n' 'export function answer(): int { return 42; }' > library/main.phs
published=$("${launcher[@]}" build library)
[[ -f $published/module.json ]]
for archive in "$published"/*/*.a; do
    env -i PATH= "$tools/bin/llvm-ar" t "$archive" | grep -Ec '\.o$'
done
# The Core application exercises the published filesystem, fields, form and query providers.
cp -r /core_fixture core_fixture
for option in '' --release; do
    result=$(env -i PATH= SCPP_CATEGORY11_EMPTY='' SCPP_CATEGORY11_VALUE='ok:é' \
        "$sdk/scpp" run core_fixture ${option:+"$option"} -- cli 'two words' '' 'é' 2>core-stderr)
    if [[ -s core-stderr ]]; then cat core-stderr >&2; exit 1; fi
    [[ $result == 'ok:é' ]]
done
mkdir workers
cp /workers.phs workers/main.phs
echo '{"name":"consumer","entry":"main.phs","sources":["main.phs"]}' > workers/module.json
worker=$("${launcher[@]}" build workers --release)
for wait in active sleep; do
    [[ $(env -i PATH= SCPP_MT_WAIT="$wait" /usr/bin/timeout 20 "$worker") == '48|95|59|3' ]]
done
echo 'Core archive consumers and both worker wait strategies passed'
"${launcher[@]}" new path_app
cat >path_app/main.phs <<'PHS'
$value = getenv("PATH");
if (is_success($value)) { echo "present|", $value; }
else { echo "absent"; }
PHS
cp path_app/main.phs path_app/tests/main.phs
[[ $(env -i "$sdk/scpp" run path_app) == absent ]]
[[ $("${launcher[@]}" test path_app) == 'present|' ]]
caller='/caller tools:/with spaces::.'
[[ $(env -i PATH="$caller" "$sdk/scpp" run path_app/main.phs) == "present|$caller" ]]
# Keep the compiler process alive after a rejected project and inspect its environment.
mkdir invalid
printf '%s\n' '{' > invalid/module.json
for path in absent '' "$caller"; do
    flags=()
    if [[ $path != absent ]]; then flags+=("PATH=$path"); fi
    # shellcheck disable=SC2016 # PHP variables belong to the invoked interpreter.
    env -i "${flags[@]}" "$tools/bin/php" -n -d "extension=$tools/extensions/ctype.so" -r '
        require $argv[1] . "/compiler/host/developer.php";
        $before = getenv("PATH");
        $status = \scpp\compiler\Developer_Command::run(["build", "invalid"], true, host_tools: $argv[1] . "/host-tools/bin");
        exit($status === 1 && getenv("PATH") === $before ? 0 : 1);
    ' "$sdk" 2>invalid/diagnostic
    test -s invalid/diagnostic
done
echo 'PATH isolation verified for run, test, standalone and failed builds'

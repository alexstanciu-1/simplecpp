#!/usr/bin/env bash
# The fresh Ubuntu image supplies runtime libraries only, plus test utilities.
set -euo pipefail
sdk="/opt/SDK trial"
tools="$sdk/host-tools"
for name in php php8.5 clang clang-18 llvm-ar ld.lld ninja; do
    if command -v "$name"; then echo "Unexpected system tool: $name" >&2; exit 1; fi
done
for package in libc6-dev libgcc-13-dev libmariadb-dev libfcgi-dev libcurl4-openssl-dev libgtk-3-dev libwebkit2gtk-4.1-dev libjson-glib-dev libpcre2-dev; do
    # shellcheck disable=SC2016 # dpkg-query owns the format string.
    if dpkg-query -W -f='${db:Status-Status}' "$package" 2>/dev/null | grep -qx installed; then
        echo "Unexpected development dependency: $package" >&2
        exit 1
    fi
done
if compgen -G "$sdk/*-build" >/dev/null; then exit 1; fi
cd "$tools"
for name in crtbeginS.o Scrt1.o libc_nonshared.a libgcc.a libc.so; do
    input=$(env -i PATH= bin/clang -print-file-name="$name")
    [[ $(realpath -e "$input") == "$tools/lib/gcc/"* ]]
done
echo 'Clang selected private startup inputs without installed development packages'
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
if [[ -f /wide/module.json ]]; then
    bash /wide/tool-selector.sh "$sdk" /wide/invoice
    mkdir wide
    cp /wide/{main.phs,module.json} wide/
    # shellcheck disable=SC2016 # Parse the installed catalog with the bundled PHP.
    env -i PATH= "$tools/bin/php" -n -r '
        $catalog = json_decode(file_get_contents($argv[1] . "/runtime_2/module.json"), true)["modules"];
        $requested = json_decode(file_get_contents("wide/module.json"), true)["dependencies"]["runtime"]["modules"];
        $expected = ["numeric","datetime","json","regex","filesystem","io","process","curl","mysqli","ui","webview","fcgi"];
        if ($requested !== $expected || array_diff($expected, array_keys($catalog))) exit(1);
    ' "$sdk"
    sha256sum "$sdk"/runtime_2/regex/*/LICENSE.{pcre2,unicode}.txt
    export HOME=/tmp/home XDG_RUNTIME_DIR=/tmp/desktop
    mkdir -m 700 "$HOME" "$XDG_RUNTIME_DIR"
    for profile in debug release; do
        flags=()
        if [[ $profile == release ]]; then flags+=(--release); fi
        product=$("${launcher[@]}" build wide "${flags[@]}")
        sha256sum "$product"
        ldd "$product" > wide-dependencies
        if grep -F 'not found' wide-dependencies; then exit 1; fi
        grep -E 'lib(webkit2gtk|gtk-3|json-glib|javascriptcoregtk)' wide-dependencies
        # D-Bus may start accessibility services that also write to the session stdout.
        # shellcheck disable=SC2016 # The inner shell receives the product as its first argument.
        timeout 40 xvfb-run -a dbus-run-session -- /bin/sh -c 'exec "$1" > desktop-output' sh "$product"
        cat desktop-output
        printf '\n'
        cmp desktop-output <(printf 'wide selection verified')
        echo "$profile Wide offline desktop and regex passed"
    done
fi

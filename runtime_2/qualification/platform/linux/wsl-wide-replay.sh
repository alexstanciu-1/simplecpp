#!/usr/bin/env bash
# Consumer of an existing private Wide archive and a runtime-only desktop overlay.
set -euo pipefail

sdk='/opt/Wide SDK'
if [[ ${1-} == --client ]]; then
    cd /client
    for tool in php php8.5 clang llvm-ar-18 ld.lld ninja; do
        if [[ -x $(command -v "$tool") ]]; then echo "Unexpected host tool $tool"; exit 1; fi
    done
    mkdir -m 700 /tmp/.X11-unix
    chmod 1777 /tmp/.X11-unix
    if [[ $2 == standalone ]]; then
        [[ ! -e $sdk && ! -e starter && ! -e wide ]]
        sha256sum --check SHA256SUMS
        for mode in debug release; do
            env -i "./starter-$mode" | cmp - <(printf 'Hello, world!\n')
            # Keep accessibility service output separate from application stdout.
            # shellcheck disable=SC2016
            timeout 45 xvfb-run -a dbus-run-session -- /bin/sh -c 'exec "$1" > output' sh "./wide-$mode"
            cmp output <(printf 'wide selection verified')
            echo "$mode standalone desktop passed"
        done
        exit
    fi
    for name in gtk+-3.0 webkit2gtk-4.1 javascriptcoregtk-4.1 json-glib-1.0; do
        if pkg-config --exists "$name"; then echo "Unexpected development module $name"; exit 1; fi
    done
    [[ ! -e /usr/include/fcgiapp.h ]]
    for name in crtbegin.o crtbeginS.o crtendS.o libgcc.a libgcc_s.so Scrt1.o crti.o crtn.o libc_nonshared.a libpthread.a libc.so; do
        input=$(env -i "$sdk/host-tools/bin/clang" -print-file-name="$name")
        [[ $(realpath -e "$input") == "$sdk/host-tools/lib/gcc/"* ]]
    done
    launcher=(env -i HOME="$HOME" "$sdk/scpp")
    if [[ $2 == base ]]; then
        (cd "$sdk/host-tools" && sha256sum --quiet --check SHA256SUMS)
        "${launcher[@]}" doctor
        "${launcher[@]}" targets | cmp - <(printf 'linux-x86_64 x86_64-pc-linux-gnu\n')
        "${launcher[@]}" new starter
        for mode in debug release; do
            flags=()
            if [[ $mode == release ]]; then flags+=(--release); fi
            product=$("${launcher[@]}" build starter "${flags[@]}")
            [[ $product == "/client/starter/build/$mode/starter" ]]
            readelf -d "$product" > "$mode.dynamic"
            [[ $(sed -n 's/.*(NEEDED).*\[\(.*\)\].*/\1/p' "$mode.dynamic") == libc.so.6 ]]
            cp -L "$product" "bin/starter-$mode"
        done
        if "${launcher[@]}" build wide > missing.log 2>&1; then exit 1; fi
        grep -Fx 'Missing qualified Runtime 2 Webview webkit library' missing.log
        exit
    fi
    for mode in debug release; do
        flags=()
        if [[ $mode == release ]]; then flags+=(--release); fi
        product=$("${launcher[@]}" build wide "${flags[@]}")
        readelf -d "$product" > "wide-$mode.dynamic"
        ldd "$product" > "wide-$mode.libs"
        if grep -F 'not found' "wide-$mode.libs"; then exit 1; fi
        sed -n 's/.*(NEEDED).*\[\(.*\)\].*/\1/p' "wide-$mode.dynamic" | sort > needed
        cat needed
        cmp needed <(printf '%s\n' libc.so.6 libgio-2.0.so.0 libglib-2.0.so.0 libgobject-2.0.so.0 \
            libgtk-3.so.0 libjavascriptcoregtk-4.1.so.0 libjson-glib-1.0.so.0 libwebkit2gtk-4.1.so.0)
        comm -23 needed declared > undeclared
        [[ ! -s undeclared ]]
        cp -L "$product" "bin/wide-$mode"
    done
    (cd bin && sha256sum starter-* wide-* > SHA256SUMS)
    exit
fi

[[ $(uname -m) == x86_64 && ${EUID} -ne 0 ]]
grep -qi microsoft-standard-wsl2 /proc/sys/kernel/osrelease
package=$(realpath "${1:?expected checked Wide archive directory}")
work=$(realpath -m "${2:?expected new work directory}")
runtime=$(realpath "${3:?expected private desktop runtime payload}")
script=$(realpath "$0")
fixture=$(dirname "$script")/../../wide_selection
umask 077
mkdir "$work"
(cd "$package" && sha256sum --check SHA256SUMS)
tar -xzf "$package/scpp-linux-x86_64-wide.tar.gz" -C "$work"
mv "$work/scpp" "$work/Relocated SDK"
client=$work/client
mkdir -p "$client"/{wide,bin}
cp "$fixture"/{main.phs,module.json} "$client/wide/"
manifest="$work/Relocated SDK/host-tools/manifest.json"
cmp "$package/manifest.json" "$manifest"
jq -e '.profile == "wide"' "$manifest"
jq -r '.application_base[],(.application_libraries | keys[])' "$manifest" | sort -u > "$client/declared"
# Compose only runtime directories in a private mount namespace. The inner
# bwrap sees them read-only and cannot see the payload or the producer tree.
overlay() {
    local payload=$1 view=$2 part
    shift 2
    for part in lib/x86_64-linux-gnu share libexec bin sbin; do
        [[ -d $payload/usr/$part ]] || continue
        mkdir -p "$view/$part"
        mount -t overlay overlay -o "ro,lowerdir=$payload/usr/$part:/usr/$part" "$view/$part"
        mount --bind "$view/$part" "/usr/$part"
    done
    exec setpriv --ambient-caps=-all --inh-caps=-all --bounding-set=-all --no-new-privs -- "$@"
}
for phase in base desktop standalone; do
    wrapper=()
    if [[ $phase != base ]]; then
        wrapper=(unshare --map-current-user --keep-caps --mount --propagation private --
            /bin/bash -eu -c "$(declare -f overlay)"$'\n''overlay "$@"' bash "$runtime" "$work/$phase-view")
    fi
    mounts=(--ro-bind "$work/Relocated SDK" "$sdk" --bind "$client" /client)
    if [[ $phase == standalone ]]; then mounts=(--bind "$client/bin" /client); fi
    mkdir "$work/$phase-home" "$work/$phase-runtime"
    for tool in /usr/bin/php8.5 /usr/bin/ninja; do
        if [[ -f $tool ]]; then mounts+=(--ro-bind /dev/null "$tool"); fi
    done
    for directory in /usr/lib/llvm-18 /usr/lib/gcc /usr/include; do
        if [[ -d $directory ]]; then mounts+=(--tmpfs "$directory"); fi
    done
    for input in /usr/lib/x86_64-linux-gnu/{Scrt1.o,crti.o,crtn.o,libc_nonshared.a,libpthread.a,libc.so}; do
        if [[ -f $input ]]; then mounts+=(--ro-bind /dev/null "$input"); fi
    done
    env -i PATH=/usr/bin:/bin "${wrapper[@]}" bwrap --die-with-parent --new-session \
        --unshare-user --unshare-net --unshare-pid --unshare-ipc --proc /proc --dev /dev \
        --tmpfs /tmp --tmpfs /run --ro-bind /usr /usr --ro-bind /etc /etc \
        --symlink usr/bin /bin --symlink usr/sbin /sbin --symlink usr/lib /lib --symlink usr/lib64 /lib64 \
        --bind "$work/$phase-home" /home/user --setenv HOME /home/user \
        --bind "$work/$phase-runtime" /run/user --setenv XDG_RUNTIME_DIR /run/user \
        --ro-bind "$script" /replay "${mounts[@]}" --chdir /client /bin/bash /replay --client "$phase"
done

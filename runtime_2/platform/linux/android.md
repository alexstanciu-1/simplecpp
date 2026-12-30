# Optional embedded Android targets on Linux x86-64

This private qualification uses the existing Runtime 2
[embedded application fixture](../../qualification/mobile/android/app/).
The Android app owns its Activity, WebView and lifecycle. The target package
contains an archive, C header and Runtime 2 manifest per ABI and API, plus
the fixture's JNI adapter. The NDK, Android SDK, emulator, Java runtime,
app signing credentials and application package are external.

| Package | Installed target identifiers |
| --- | --- |
| `baseline` | `android-arm64-api33`, `android-x86_64-api33` |
| `expanded` | Both baseline targets and `android-x86_64-api35` |

## Produce the private packages

Use Python 3.12, PHP 8.5, Android NDK 27.2.12479018 and an unpacked
[Linux x86-64 Core or Wide package](tools/README.md) from the same revision.
Set `ANDROID_NDK_HOME` to the NDK root and `sdk` to the unpacked SDK.
From the source root, choose a fresh output directory.

```sh
python3 -B runtime_2/platform/linux/tools/android_package.py \
    "$ANDROID_NDK_HOME" "$sdk" /tmp/android-packages
```

The producer calls the ordinary embedded publisher and copies its exact
archive, header and manifest. Each package includes a compiler identity,
the required NDK revision, a Runtime 2 ABI per target and SHA-256 for each
file. Use trusted packages. The integrity checks do not authenticate the
producer.

## Use the installed SDK offline

Only `$sdk/targets` must be writable in the installation. Listing and package
maintenance work without the NDK. Set `ANDROID_NDK_HOME` before using
`doctor` or linking an application.

```sh
manager="$sdk/host-tools/manage-target"
"$manager" android add /tmp/android-packages/baseline
"$sdk/scpp" targets
"$sdk/scpp" doctor --target=android-arm64-api33
"$manager" android add /tmp/android-packages/expanded
"$sdk/scpp" doctor --target=android-x86_64-api35
"$manager" android export android-x86_64-api35 /tmp/android-app-input
"$manager" android rollback
"$manager" android remove
```

The first two targets remain available after rollback. Removal retires both
Android generations. The exported directory remains usable by the app.
Android and [Linux ARM64](targets.md) have separate selection files. Both
use the SDK's directory lock and atomically replace their own selection.
The command checks target identity, archive digest and Runtime 2 ABI even
when two API levels have byte-identical archives. Doctor checks NDK tools,
the JNI header, the API-specific libc link input and the machine type of
archive members.

## Link the exported fixture

```sh
cd /tmp/android-app-input
tools="$ANDROID_NDK_HOME/toolchains/llvm/prebuilt/linux-x86_64/bin"
"$tools/clang" --target=x86_64-unknown-linux-android35 -std=c17 \
    -fPIC -fvisibility=hidden -shared host.c libscpp_embedded_smoke_v1.a \
    -Wl,--no-undefined -Wl,--exclude-libs,ALL -o libscpp_mobile_smoke.so
```

The [workflow](../../../.github/workflows/mp-linux-android.yml) links all
three exports offline and sends the exact x86-64 libraries to the existing
APK and Activity checks on the same runner. The ARM64 device profile has
link evidence only. Android support here is limited to the private
`scpp_embedded_smoke_v1` interface. General application compilation,
desktop execution of Android binaries and physical device qualification
remain outside this trial.

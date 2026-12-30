# Optional embedded Android targets on Windows x64

The private Windows Core and Wide packs use the same
[embedded package format and target sets](../linux/android.md).
The Windows producer verifies the compiler sources against the checkout,
including the selected Windows generator publication service. Both packs
can consume the same Android package when their compiler identities match.

## Build the two target sets

Use a private Windows host pack from the same revision, native Python and
Android NDK r27c (27.2.12479018). Use a new directory for the output and
run from the source root. The NDK remains outside the pack.

```powershell
$sdk = 'C:\private Windows SDK'
$packages = 'C:\scratch\Android packages'
$env:ANDROID_NDK_HOME = 'C:\scratch\android-ndk-r27c'
$env:SCPP_PHP_EXECUTABLE = "$sdk\host-tools\bin\php.exe"
python.exe -B runtime_2/platform/linux/tools/android_package.py $env:ANDROID_NDK_HOME $sdk $packages
```

## Manage targets offline

Use trusted package input. Checksums bind the files to the receipt and
the host's compiler identity. The producer's authenticity must be checked
separately. Only the SDK's `targets` directory needs write access. Keep its
regular `.lock` file with the pack. Package operations and listing work
without an NDK. Doctor and JNI linking need the external NDK.

```powershell
$manage = "$sdk\host-tools\manage-target.cmd"
& $manage android add "$packages\baseline"
& "$sdk\scpp.cmd" targets
& "$sdk\scpp.cmd" doctor --target=android-arm64-api33
& $manage android add "$packages\expanded"
& "$sdk\scpp.cmd" doctor --target=android-x86_64-api35
& $manage android export android-x86_64-api35 'C:\scratch\app input'
& $manage android rollback
& $manage android remove
```

Rollback selects the two API 33 targets again. Removal retires both
generations. The Android app keeps its exported files. In the export
directory, link the JNI adapter for the matching ABI and API.

```powershell
Set-Location 'C:\scratch\app input'
$bin = "$env:ANDROID_NDK_HOME\toolchains\llvm\prebuilt\windows-x86_64\bin"
& "$bin\clang.exe" --target=x86_64-unknown-linux-android35 -std=c17 -fPIC -fvisibility=hidden -shared host.c libscpp_embedded_smoke_v1.a '-Wl,--no-undefined' '-Wl,--exclude-libs,ALL' -o libscpp_mobile_smoke.so
```

## Replay

From the checkout use a fresh work directory and a pack with no Android
targets selected. The [native replay](../../qualification/platform/windows/android.py)
runs the desktop launcher with only System32 on PATH. It checks bad NDK
versions, changed inputs, package selection, exports and ELF machine,
link map and JNI symbol for each target. It reruns the Windows starter
after removal and verifies the desktop and export hashes.

```powershell
python.exe -B runtime_2/qualification/platform/windows/android.py $sdk $packages $env:ANDROID_NDK_HOME 'C:\scratch\trial'
```

On Windows 11 build 26300 both private profiles based on 69a30011 with
these changes passed. The [Google SDK repository index](https://dl.google.com/android/repository/repository2-3.xml)
listed SHA-1 `ac5f7762764b1f15341094e148ad4f847d050c38` for the
781511249-byte Windows NDK archive. Its observed SHA-256 was
`27e49f11e0cee5800983d8af8f4acd5bf09987aa6f790d4439dda9f3643d2494`.
The two profiles produced identical JNI library bytes for each target.

| Target | JNI library SHA-256 |
| --- | --- |
| android-arm64-api33 | `ea4f9ec6d565a54b08cf4247aa5290e61c44cfb82b3ff80977a808f746d71915` |
| android-x86_64-api33 | `3da50ea89e1163a21ae5967b28fc7dbb8be677dc6f669e1318e62be7d8f9312c` |
| android-x86_64-api35 | `c5c1384a724e83b184f0fff1e8986bce668881c7c9aac82a271cbecb063d6707` |

This checks the private embedded smoke ABI through native linking. The
Android app owns the Activity, WebView and lifecycle. APK assembly,
emulation and device execution were outside this Windows replay.

# Detached iPhone smoke payloads

Use `bash package.sh CHECKOUT PAIRED_MACOS_SDK NEW_WORK_DIR` on an Apple
Silicon producer with Homebrew LLVM 18, PHP 8.5, Python 3.12, jq, Xcode
and an iOS 18 ARM64 Simulator. Run the command from this directory.
The host directory is a native macOS tool bundle for the matching checkout.
The script leaves that SDK unchanged. It produces two independent tar.gz
files, detached JSON receipts and SHA-256 pin lists under
`NEW_WORK_DIR/restored/moved pair`. It links an unsigned device app and
runs the Simulator app using freshly restored files.

Each tarball contains a single target directory. Its `target.json` pins the
source revision, host tools manifest SHA-256, ABI, SDK name, triple,
deployment floor, object count and each payload file. The deployment
target is iOS 18.0. Both targets use ARM64. The verifier checks the Mach-O
platform of every archive member, including entries with repeated names.
The host manifest must match byte for byte even if the SDK has moved.

To restore a single qualification payload offline, supply a separately
trusted archive hash and a new destination. Keep the matching host
SDK and receipt available.

```sh
python3 -B package.py restore "$sdk" ios-arm64-simulator "$archive" "$sha256" "$destination"
```

This command validates one slice and writes a directory for the host
fixture. It does not activate a compiler target. The original
`embedded_smoke.h`, `libscpp_embedded_smoke_v1.a`, and `manifest.json`
describe the private `scpp_embedded_smoke_v1` client only. The sample
UIKit app, Info.plist and host runner remain in the checkout. The package
contains no Apple SDK, signing identity, simulator runtime or app bundle.
A device link gives no evidence of execution on a physical phone.

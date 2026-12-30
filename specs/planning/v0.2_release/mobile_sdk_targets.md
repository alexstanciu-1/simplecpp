# iPhone and Android SDK target plan

Doc Status: planning

iPhone and Android are part of the Beta platform assessment. Their first
proposed product is an embedded native SDK. The compiler runs on a development
host and builds a library for an application owned by the platform. This keeps
compiler-host coverage, the target ABI, and app packaging as separate decisions.

## What v0.1 proved

The [frozen v0.1 archive](../../../v0.1/README.md) contains
`.github/workflows/ci.yml`, `docs/ui_webview_preview.md`, the cross-platform
WebView backlog, and the original probes under `tests/native/`.

| Target | Verified historical coverage | Evidence boundary |
| --- | --- | --- |
| iOS | The macOS CI job built ARM64 iOS Simulator app bundles against the simulator SDK, signed the smoke bundles, installed and launched them with `simctl`, and captured UIKit and WKWebView screenshots. The later suite checked JavaScript-to-native message delivery. | Native simulator UI and WebView probes. A Runtime 2 SDK and a physical iPhone need their own qualification. |
| Android | NDK CI compiled ARM64 UI and WebView code and packaged a signed `arm64-v8a` debug APK. Separate CI built an `x86_64` APK and confirmed an active WebView Activity, bridge delivery, and rendered output in an emulator. | Native library, APK tooling, and emulator smoke. The ARM64 APK build gives a device-ABI artifact. A physical phone and a Runtime 2 SDK need their own qualification. |

The archive documents an Activity-owned Android WebView attached through JNI
and a UIKit-owned iOS view using WKWebView. Both translated native callbacks into
the same application event surface. Android captured logcat and window state
on launch failure. These give us app-shell designs, test fixtures and observable
outcomes to review. The previous native smoke linked C++ implementations. The
new probes will build Simple C++ through LLVM 2 and use the smallest platform
interop needed by each app shell.

[Historical app launch and packaging CI](https://github.com/alexstanciu-1/simplecpp/actions/runs/28235130333) ·
[Historical bridge CI](https://github.com/alexstanciu-1/simplecpp/actions/runs/28245240915)

## v0.2 organization

- **Target catalogs.** Model iOS device ARM64, iOS Simulator ARM64, Android
  `arm64-v8a`, and Android emulator `x86_64` as distinct qualified targets.
  Record ABI and object identity, deployment floor, toolchain and sysroot, and
  available SDK capabilities. Keep target identity on generated objects,
  detached archives, package receipts and cache keys.
- **Embedded entry and lifecycle.** Define a small C ABI entry for a host app to
  initialize, call and shut down authored code. Qualify error delivery, callback
  ownership, thread confinement and cleanup at that boundary. The platform app
  owns startup and the UI event loop. The Linux executable entry remains its own
  delivery mode. Reuse shared lowering, collections, ownership and result
  machinery with target-validated physical facts.
- **Native adapters.** Keep UIKit and WKWebView integration beside the UI and
  WebView providers. Keep Activity and JNI integration with the corresponding
  Android providers. Share the authored event and lifetime policy with desktop
  providers, and preserve the current distinction between app-owned content
  and ordinary website navigation. Platform frameworks and callbacks stay
  behind qualified boundaries. Publish platform capabilities explicitly.
- **Package assembly.** Keep app projects, signing instructions and simulator
  or emulator automation in the packaging and qualification layers. For iOS,
  evaluate a static XCFramework with separate device and simulator slices.
  For Android, publish native libraries by ABI and provide a small sample APK
  that exercises the installed SDK. Package validation checks the target ABI,
  runtime dependencies and exported C interface. [Apple XCFramework format](https://developer.apple.com/documentation/xcode/creating-a-multiplatform-binary-framework-bundle) ·
  [Android NDK ABI guide](https://developer.android.com/ndk/guides/abis)

## Approved first capability

`platform_info()` returns the running app's OS, optional version string, and
architecture. `capability_status(WebView)` returns one of four results.

| Status | Meaning |
| --- | --- |
| `Available` | A compatible provider is bound and a suitable native app host is attached. |
| `NeedsHost` | The provider is available for attachment to a native app host. |
| `NotInSdk` | The SDK omits this capability. |
| `Unavailable` | The SDK includes the capability and Runtime 2 cannot use its provider in the current environment. |

The desktop provider reports the running Linux kernel release (including
the WSL2 suffix), the macOS product version, or the Windows major, minor
and build numbers. A failed observation leaves `os_version` absent. The
embedded smoke profile keeps the field absent. The version is informational.
Use capability status for feature selection.

Runtime 2 owns provider selection and the capability query. The compiler
consumes the SDK's target ABI facts and ordinary authored interfaces. Each host
shell calls a private fixture entry to obtain the Runtime 2 observation, then
writes the test report. The C boundary for this fixture carries an adapter
observation and caller-owned bytes. A public embedded interface can be
designed separately.

Both shells exercise `NeedsHost → Available → NeedsHost` by attaching and
detaching a real native view. The authored fixture also verifies text and
vector results, checked failure, retry and cleanup. The iPhone slice uses an
ARM64 Simulator. The Android slice uses an API 35 x86-64 emulator. A successful
probe establishes those environments' capability transitions. The WebView
navigation and message-round-trip qualification follows separately.

## Qualification sequence

1. **Hosted library probe.** From a clean SDK, compile a small Simple C++ module
   on the development host and link it into a minimal platform app. Exercise
   text, a collection, a detached library call, a checked failure, and cleanup
   through the C boundary. Add a mismatched-target rejection case.
2. **App execution.** Verify output and exactly-once retirement on iOS
   Simulator and Android emulator. Retain the device ABI build receipts. Use
   a physical iPhone and an ARM64 Android device before making device support
   claims. Keep device, simulator and emulator evidence distinct.
3. **UI and WebView.** Port the archived smoke scenarios to the current
   authored interfaces. Assert app launch, navigation and bridge round trips,
   UI-thread delivery and teardown. Keep screenshots and platform diagnostics
   as supporting evidence.
4. **Support profile.** Review the actual published module selection, mobile
   lifecycle requirements, deployment floors, and signing prerequisites. Keep
   the first embedded profile explicit. Apply Core or Wide names once their
   agreed support rows pass for the target.

The common host/target split can be developed with the existing Linux SDK and
Linux ARM64 while the mobile app shells and CI fixtures are investigated.

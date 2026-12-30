# Runtime 2 and LLVM 2 Alpha defaults

Doc Status: planning

The integration merge `145c4853f` joined the frozen Alpha `0a150deae`
into `v0.2/develop-php`. The two independent defaults are reversible by
reverting their respective commits.

| Default | Commit | Effect of reverting |
| --- | --- | --- |
| Runtime 2 SDK publication | `091da05d712e909435e27074ba0847fb84e673f7` | `scpp_sdk` selects the Preview SDK publisher. The explicit Runtime 2 publisher remains available as `scpp_runtime2_sdk`. |
| LLVM 2 checkout launcher | `4167ada30f96608007d06ffb9f5db618b3e6a0a4` | The root `scpp` runs the Preview launcher. Runtime 2 SDK publication remains enabled. |

The supported rollback uses the matched Preview SDK and LLVM launcher.
`scpp-preview` is available alongside the LLVM 2 default. A complete
rollback restores the launcher, then the default SDK publisher. The
checkout builds both pairs for their respective tests.

## Verified dev002 run

Product `357a3a347d3320515be57f4570c56716248ce6cb` passed with qualification revision
`ee976a28a94c9108f8393d02c21fbefc2d5d12ea`. Core was staged on dev002. Wide was staged
with the isolated WSL development dependencies and verified and replayed
on dev002. The frozen installer archives had these SHA-256 digests.

| Package | SHA-256 |
| --- | --- |
| Core | `790526598e778ff203d5e7ef15de14bbc67372cb7748c0b42a5d70a7a705642c` |
| Wide | `83500789614a359c7f202bff3f8c154c975a308cbeba0b9304b0785f1fe69689` |

The clean build and default CTest suite used 24 jobs. All 992 CTests and
19 installed support rows passed. The 24-job composition replay matched
10,116 G03 observations and all 116 G04 observations. P01 passed its 145
paired Preview cases, E01 passed lifecycle and allocation checks, and all
five E06 sanitizer companions passed in Debug and Release. The installed
report SHA-256 is `210a92e3f1db2c6648c32cf5a3c1070625874a619b6ca23496bb95494e4111ad`.

The checkout witness exercised the root launcher and the explicit Preview
launcher in the same project cache, in Debug and Release. LLVM 2 delivery
used the sealed text archive for Release. Temporarily withdrawing the
selected SDK produced a checked diagnostic and preserved the last executable.
Restoring the SDK and switching between launchers recovered both profiles.
An unchanged SDK build preserved the selected generation.

The qualified default switches are ready for release-branch preparation.
Reconcile the release branch with main and verify the resulting packages
before publication.

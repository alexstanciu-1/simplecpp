# Explicit Runtime 2 boxed SDK installation

Doc Status: planning

`runtime_2/stage.sh NEW_DIRECTORY --boxed-sdk` publishes the same packed-history
metadata profile as `--profile=private-boxed-packed-history-proof-v1`. The
staging command runs the existing canonical text, JSON, structural JSON,
filesystem, and fields publishers in a sibling temporary directory. It only
publishes the destination when all publishers succeed. For Curl, MySQLi, and other separately published modules, use their existing
activation and host prerequisites. The boxed staging command builds a separate,
opt-in installation.

`scpp` takes the catalog and text provider from its own installation. The
loader computes the value ABI from that catalog, verifies the archives and
required collection generation, and checks runtime role authority using the
existing manifest grants. The structural reader is verified on demand for a
nominal use under `runtime::json`. The existing fields publisher registers its
ambient grant in this installation. The loader requires the matching ABI and
admitted boxed services on ordinary archive imports. Projects select the ABI by choosing their launcher installation.

## Focused installed verification

Run `python3 -B runtime_2/qualification/boxed_json/sdk_check.py NEW_WORK_DIRECTORY`.
The script relocates the installation, deletes the publishing work and sources
for the delivered archives, and builds the projects with the installed
launcher. The installed compiler support, canonical authored collection sources,
and sealed text artifact are part of the SDK. It verifies Debug and Release
results, actual archive link inputs, and the absence of an application C++ emitter
or linked C++ runtime. A second consumer loads an ordinary detached archive
that returns checked mixed and dynamic values, observes copy isolation and
alias mutation, and preserves a previous mixed value on ordinary failure. A
stale trusted catalog pin fails and the warm consumers recover. The earlier
v4 and v5 installations exercise their own boxed JSON and reject the new archive.

| Package | Observed interface pin |
| --- | --- |
| Packed-history JSON | `5f5498148976f093d6f5ea49630a7100ca8b6f6ef9c2b1f6dacb955512cc53c8` |
| Packed-history structural JSON | `5a68f45f31e25c14a4886b3884ee6bfa2cb8b4b0219a518655e769a5e6d2a1ba` |
| Packed-history filesystem | `bd11a446fda608a416145eb6932fd6699b6af9a1c5d7a4dfdc37a97d187f19e1` |
| Packed-history fields | `41d64af1b1e5794712f27a9ef030bf1faa9e2e2047d76319b95dddc6d212d58a` |
| Earlier stock JSON | `e599b98cc82cd46ac10cecdc6d448e0f267b5860593f43edd6aa5f5be01c214c` |
| Earlier v4 JSON | `6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc` |
| Earlier v5 JSON | `e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba` |

## Remaining boxed preview rows

The full preview support matrix remains the promotion target. These are first
observed stops on the selected installation.

| Published surface | Observed stop |
| --- | --- |
| PHP `cli_args()` and `cli_argv()` | Unknown functions |
| `boxed_elements.phs` | Standalone `mixed` has no generic value transport |
| `boxed_elements_buffer.phs`, `boxed_elements_collections.phs` | Standalone `mixed` fails implicit Element for `buffer` and `vector`. The record-field fixture `boxed_elements_records.phs` runs and prints `caughtrecords`. |
| `boxed_integer_operators` | Direct boxed arithmetic is unavailable |
| `boxed_float_extraction` and checked `int16` with `runtime::numeric` | Checked float64 and int16 extraction unavailable |
| `boxed_policies.phs` | Computed dynamic member at line 11 |
| PHP nonempty positional literal and ordinary vector-to-box cast | Both refused. The existing PHP keyed and C++/JS positional rows remain available. |
| Initialized boxed static property and dynamic namespace global | Unsupported storage types |

Full frozen semantic, performance, and failure qualification remain promotion
gates.

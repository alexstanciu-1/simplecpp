# Runtime 2 process channel candidate

Doc Status: planning

The Linux x86-64 opt-in process archive extends the existing managed child publication
with `new process_channel(executable, args, cwd)`, three PHP receiver methods
and their four general function spellings. Applications select the existing
`process` catalog entry from a staged install. The PHP constructor and methods
also work with the general API disabled. The fragment functions remain outside
this publication.

The [authored owner](../../../runtime_2/process/channel.phs) keeps the shared child
token and deadline. It validates offsets before installing the close guard, checks
the monotonic deadline on each poll retry, receives before sending, updates the
writable offset when the host accepts bytes and closes on an unsuccessful step.
Output is copied into canonical owned text only after socket operations complete.
The [private C adapter](../../../runtime_2/process/child.c) provides a close-on-exec
Unix socket pair, the existing signal/group and startup report logic, an integer
projection of readiness and a bounded private receive buffer. The buffer is
reserved before launching the child and released with the token. Runtime 2
reports its usual `allocation_failed` diagnostic if it cannot reserve or copy
the bytes. The view and C token stay private.

The ordinary archive uses the existing `ordinary-opaque-record-v1` signature
marker and `nullable-shared-owner-v3` storage. Its four roles are checked
against the exact ordered parameter labels, argument modes and result shape.
The two void exports permit only the process channel signatures and use the
existing checked call convention. PHP receiver syntax resolves the selected
nominal identity and supplies the same readonly first argument. The offset
continues to require writable storage. There is no new archive marker, collection
identity or application-side native adapter.

## Focused WSL evidence

Base `f52d10a00784af7572485a78587a1a7536379263`. Library selection was
`fa773eed0d6007d57baff7197629bf021c8b266d8bf907b2dfab9631b6fa1293`, with
archive `176d0c8c7f851d17a4aa99f6716e9433bf6d1e52782d3e120b6a5ccd223311a7`
and collections `15cc22dae34325b3da943ec2353a57093141d1b2a9ea95d121c995400aede5ac`.
The [launcher qualifier](../../../runtime_2/qualification/process_channel/check.py)
runs the same fixture in native preview, installed debug and installed release.
It checks 262,146 binary bytes including NUL and 0xff, fragmented duplex progress,
literal argument and working-directory checks, inherited stderr, alias retirement,
failed constructor replacement, empty write progress and invalid timeout/offset
preservation. Timeout, unrenewed deadline, EOF, startup failures and injected
EINTR/poll/read/write failures match in output and observed cleanup. The probe
checks group kill before wait, one reap, and four acquired and released
descriptors on a normal retirement path. A separate Runtime 2 output allocation
denial preserves the caller's prior output in `finally` and reaps the child.
The preview preserves the same destination and cleanup while reporting
`std::bad_alloc` in place of Runtime 2's `allocation_failed`.

The installed executables use only `libc.so.6`. The new socket symbols
`socketpair`, `poll`, `recv` and `send` resolve at GLIBC 2.2.5. Clock and
signal-mask imports remain at the previously used GLIBC 2.17 and GLIBC 2.32.
The consumer manifest lists one exact process archive with empty native-source,
binding, helper and support-source lists. A detached ordinary archive can be
used through its explicit exports. The previous managed process generation
`b7d2cee423728993979efcba4dc426e996327bff98476e09a20c29f63a179aba`
still runs its managed calls and denies the channel role.

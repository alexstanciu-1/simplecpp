# G4C process inputs and channel delivery

Doc Status: planning

Audited on the module branch at `4f0b3c8e4` with filesystem, datetime and
process enabled. The installed SDK qualifies the two RSS observations. All
other process entries stay unqualified until their complete paths work.

## What crosses the boundary

[Publication](../../../runtime/metadata/process_publication.json) defines two
native vector consumers and three source entries. [Launch](../../../runtime/src/process/process.cpp)
observes `args.size()` and `args.at(i)`, copies the bytes to native-owned
arguments and rejects embedded NUL. The handle never retains the source vector.
The executable and optional working directory retain their path restrictions.
Input and captured output can contain NUL.

| Source forms | Input and output | Reuse and gap |
| --- | --- | --- |
| `process_start` | executable, args, stdin, timeout and optional cwd → `result<process_handle>` | Borrow the compact live prefix synchronously. Preserve four and five argument calls and a distinct failure alternative. |
| `process_channel_open`, `new process_channel` | executable, args, cwd → retained `process_channel` | Share one launch adapter. Failure throws. Preparation and lowering currently resolve the constructor separately. |
| `renew`, `step`, `close` and free aliases | channel, timeout or wire and writable sent offset → void or string | Keep the existing receiver alias and real writable integer. A step can write and return empty. Preserve progress, timeout, failure cleanup and idempotent close. |
| poll, wait, stop, close, result | retained handle → `result<bool>` or `result<process_output>` | Pending false is successful. A snapshot owns both strings and remains valid after handle close. |
| fragment client | internally creates argv and returns a record containing `vector_string` | Separate field projection and delivery proof. No public grants from process activation alone. |

## Minimal sequence

1. Reuse the SDK module activation, physical signature and explicit type grant
   checks. Extend the integer-only type grants to the required generated
   handles, carrier and snapshot definitions using their existing native
   capabilities. Check generated factory and method bindings too. The
   [new-expression branch](../../../compiler/04_analyze/prepare/prepare.php)
   compares native vector identity today. Give it the same prepared collection
   binding as a free call and consume it in
   [runtime call lowering](../../../compiler/05_backend/lowering/runtime_calls.php).
2. Reuse the read boundary from join for the compact string prefix. The
   argument at slot one can be invalidated by stdin, timeout or cwd expressions.
   Snapshot according to actual evaluation order, including named order where
   accepted. The existing first-operand delimiter check is insufficient. Preserve
   earlier string operands as well. Stage captured output only after admission.
3. Share the existing launch loop with a private read-only element view. Keep
   native strings and argument pointer arrays local to the provider. Use the
   scan approach to deliver exactly one success or failure for start, with an
   ordinary retained handle in its success slot. Channel open has a plain
   managed return and a throwing failure path. Do not reinterpret a vector
   header as a native vector or a channel as a result.
4. Use the filtered [resource generator](../../../tools/api_generator/php/resource_modules.php)
   to build the private access and lifecycle headers against this SDK. The
   current aggregate `process_provider.hpp` and `process_values.hpp` include
   the fragment client and extra operations. Split those inputs before
   publication. The generated start and channel-open declarations reference
   `scpp/vectors.hpp`. They cannot serve as compact C ABI declarations.
   Stage the qualified `scpp/process/` headers, including process_handle,
   process_channel, nullable_process_channel where admitted, process_output
   and their result carriers. The shared implementation uses
   `carrier_semantics.hpp`, exception and result_bool_t support, plus
   result_or_false_string only for shell output. The provider has no additional
   native library dependency on Linux. Preserve process ownership and
   confinement from the [contract](../../stream_process_curl_modules.md).

Test both provider and consumer backends. Include success and checked failure,
later argument mutation, omitted and explicit cwd, zero and nonzero timeout,
empty and binary input, setup failure, inherited or closed handles, aliasing,
final release, output after close and constructor parity. Keep the fragment
client independent until its retained parameter field is qualified. Recheck
selection withdrawal, recovery versus a fresh build and sanitizers.

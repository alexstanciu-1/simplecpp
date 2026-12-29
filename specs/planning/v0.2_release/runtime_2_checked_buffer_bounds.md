# Checked buffer failures across installed archive generations

Doc Status: planning

Compiler commit `71dcb26ba4be9eb3fc466873353da75e90bf7e82` makes
owned checked buffer diagnostics catchable by base `Exception` under
the installed canonical text profile. The [buffer contract](../../buffer_storage.md)
requires catchability before invalid access and preserves exact receiver
and operand evaluation. At a base language catch, the existing builtin
owner identity and a verified diagnostic code identify the error. The
catch boundary constructs the existing language root with the same
message, empty file, and line 0. The new owner takes the pending tagged
slot before the previous owner is released. The ordinary catch binding
then retains the new owner. If construction fails, the pending builtin
error remains available to outer cleanup and terminal reporting. No
archive descriptor, status tag or target facts changed. Derived
catches use the established owner identity and do not claim a base
buffer error. Foreign owners and static-tag failures keep their existing
route.

The [focused installed replay](../../../runtime_2/qualification/checked_buffer_bounds/check.py)
checks direct read and replacement with an effectful receiver, index and
replacement value. Runtime 2 and both frozen Preview backends reported
`receiver|index|` for the read and `receiver|index|value|` for
replacement, followed by
`caught|buffer_index_out_of_range||0|finally|7|9|`. The caller's
previous destination 7 and existing row 9 survived. A foreign
`htmlspecialchars` error skipped the language catch, ran finally with
the prior destination, and reported its original terminal diagnostic.
An authored derived error and a buffer base error selected separate
handlers, matching the native backends.

The existing target gives distinct codes 8 for index, 9 for full,
10 for capacity, and 11 for truncate. Matched direct runs caught
them as `buffer_index_out_of_range`, `buffer_full`,
`buffer_capacity_out_of_range`, and `buffer_truncate_out_of_range`.
The counted index probe observed three attempts when no allocation was
denied. Denial of the original builtin owner reports
`allocation_failed`. Denial of the catchable root owner or its message
retains `buffer_index_out_of_range`. All denial traces are
`inner|7|outer|7|9|` and finish with zero live observed allocations in
Debug and Release. Successful materialization reports
`inner|7|caught|outer|7|9|` with zero live allocations. The inner
finally has already run before materialization at the outer catch.

An ordinary published function catches a buffer error inside its own
detached archive and returns a scalar. Its verified interface declares
the canonical-string service, and an ordinary client that has no
provider sources reads `9|-1` in both builds. The client links
the exact detached archives without application C++ or fallback.

The [Dict qualifier](../../../runtime_2/qualification/installed_generic_record_dict.py)
passes source, detached, and metadata recovery in both build modes.
Both checked failures now show
`caught|1|false|finally|1|false|7|` with status zero and empty stderr.
The complete original shell fixture's main, including appended
`composed.inc`, prints
`0changed1alphaabc8xy6alphacaughtrollback9changedchanged86` in
ordinary source and detached package modes, in both installed builds.
The earlier compiler at `c603145db` publishes interface
`421a61f6be4eba56f26f804e17058afe9e253c23bb32e54cca25bdbebe4b7153`
with authored archive
`8b32c198bc8ff6eb501c2324592717784075f8ac4d13c06433fe18ea68362748`.
Its own caller failed after finally. A caller built with the corrected
compiler catches both failures across that same verified archive. A
still earlier `77f60265` receipt also passed under the private candidate
using its original SDK value ABI. The current composed SDK rejected that
receipt for a different canonical value ABI before linking, as required
by the existing compatibility check.

```sh
python3 -B runtime_2/qualification/checked_buffer_bounds/check.py "$SDK" "$WORK/bounds" --previous-dict "$PREVIOUS_DICT_PACKAGE"
python3 -B runtime_2/qualification/installed_generic_record_dict.py "$SDK" "$WORK/dict"
```

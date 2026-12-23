# Compiler capability regression tests

Doc Status: supporting

[Type-family composition](element_eligibility/run.py) runs on demand on dev002 with
`python3 -B compiler/tests/compiler_capabilities/element_eligibility/run.py WORK --sanitize`
using a fresh directory. It publishes both SDKs and cross-checks both clients.
Run `php compiler/tests/compiler_capabilities/element_eligibility/matrix.php SDK_ROOT FRESH_DIR --composition`
with an installed SDK root containing `current`. Add `--access` for traversal.
Omit `--composition` for the wider publication matrix. Keep generated probes outside Git.
Run `bash compiler/tests/compiler_capabilities/element_eligibility/providers.sh FRESH_DIR`
for the checkout's native module profiles and `bash compiler/tests/compiler_capabilities/libraries/nesting.sh`
for failing acquisitions and recursive storage. Build the enabled module archives first.

[Shared generics](shared_generics/run.sh) runs on demand with `bash compiler/tests/compiler_capabilities/shared_generics/run.sh` from the repository root. Set `OPT=-O2` for the optimized sanitizer run. Use Linux Clang, libc++ and the built runtime and LLVM support archives. The driver compares specialization and descriptor sharing, checks implementation counts and incremental publication, and injects copy failures through an over-aligned composed descriptor.

[Generic capabilities](generic_capabilities/run.sh) runs with `bash compiler/tests/compiler_capabilities/generic_capabilities/run.sh` from the root with numeric and JSON published and Linux Clang, libc++ and both support archives available. Set `OPT=-O2` for the optimized sanitizer run. It includes the Element matrix, replacement evidence, incremental edits and grouped native execution. For the expanded provider publication, run `php compiler/tests/compiler_capabilities/generic_capabilities/providers.php "$(mktemp -d)"` to check by-value forwarding through both emitters.

[Operator discovery](operator_discovery/run.sh) runs with `bash compiler/tests/compiler_capabilities/operator_discovery/run.sh` from the root with Linux Clang, libc++ and built runtime and LLVM support archives. Set `OPT=-O2` for the optimized sanitizer run. It compares incremental and fresh output and runs a four-flavor module on both backends. For the independent 37-type preparation table, use `php compiler/tests/compiler_capabilities/operator_discovery/matrix.php "$(mktemp -d)"` with numeric, JSON and filesystem published.

[Scalar writes pilot](scalar_writes/README.md) runs the on-demand PHP coverage table.

[Inactive field lifetimes](inactive_storage/run.sh) runs on demand with Linux Clang, libc++, GNU-compatible linker wrapping and the JSON-enabled runtime archives. Run `bash compiler/tests/compiler_capabilities/inactive_storage/run.sh` from the root. It checks both emitted programs, injects constructor failures and tests an over-aligned native value with a deleted default and a throwing copy.

[Managed provider fields](imported_fields.php) generates one on-demand PHP-flavor
program for the configured publication. Run `php compiler/tests/compiler_capabilities/imported_fields.php /tmp/field-check`
with a new directory, then pass its `module.json` to `compiler/tools/lowered_ir.php`
for both backends. Link the configured module libraries. Expect `done` and exit 0.
The expanded program complements the default incremental storage checks and the
JSON, MySQL and desktop tests that use real resources. Keep generated programs outside Git.

New permanent test units from the [capability audit](../../../specs/planning/compiler_capabilities/README.md)
belong here. The family matrices and shared ledger link the cases they cover.

Group compatible cases in shared source files so one preparation run and native
build can cover multiple capability combinations. Files of 20–50 KB are welcome
when the cases share setup and have identifiable failures. Keep failure modes
independently addressable. For example, several runtime failures can run as
separate invocations of one executable, and several rejected programs can run
through one fixture driver.

Choose representative cases for each distinct rule, including boundaries that
change admission, conversions, representation, or evaluation. Reuse existing
test runners and registrations where they fit. Measure focused tests in
isolation and follow the repository's dev002 and default-suite validation rules.

Run the grouped family fixtures with
`ctest --preset default -R '^compiler_capabilities_'` after configuring and
building the default preset. The driver also accepts an individual fixture
name, for example `python3 -B compiler/tests/compiler_capabilities/run.py integer_control`.

The `carrier_value_arguments` fixture also runs [carrier admission](carrier_admission.php)
in one frontend process alongside the native builds. It checks all three result
protocols in instance and static storage on classes and structs, parameter
binding, forbidden nesting and operations that require explicit extraction.
It also verifies canonical payload and owner identities, presence proofs
across writes, references, aliases, loops, suspension and preparation reset. The `numeric_payloads` program covers
checked numeric and string reads, narrow formatting, a mutating RHS and
suppression of later effects after failed extraction. It compares active
sentinels, zero and false payloads, null peers, explicit casts and success
queries. Both backends verify the exact output before a failed left or right
operand. Admission checks cover overlapping boolean domains, invalid guards
and result coalescing. For eager compounds the frontend check inspects
extraction, promotion and checked write-back separately. The runtime program
covers nullable integer widths, prefix and postfix values, all three result
protocols on the RHS and a failed narrowing that preserves the RHS mutation.
The `scalar_field_writes` group exercises checked nullable field updates,
retained receivers, unique borrows, lazy initialization, checked result
operands and expression-qualified static append. The `value_storage` incremental
check changes and removes the field declaration under an unchanged write.
The field provider and its caller check program-lifetime nullable scalar
storage across units, both parameter modes, presence and lazy effects.
The LLVM check pairs each nullable string constructor with one shutdown
call in reverse order. Incremental tests compare fresh and recovered output
after literal edits, invalid values and declaration removal in PHP, C++ and JS.
The `record_field_reads` trace checks destructor timing around numeric and
string RHS effects for returned shared receivers.
The positive C++ and LLVM programs share the same source and expected output.

[Value storage](value_storage.phs) groups six isolated nullable record
shapes, mixed managed fields, copy independence, shared and weak lifetime,
exception rollback, finalization and optional inline-class method calls.
On Linux x86-64 the [native borrow probe](nullable_string_borrow.cpp) links
into both emitted programs. It forces allocation failure during nullable
string replacement and checks pinned views before the ordinary entry runs.
The [preparation and revision checks](value_storage_incremental.php) cover
implicit storage, immovable subobjects, symbolic and native evidence,
generic copy, composition restrictions, forward collection
arguments and fresh versus incremental recovery in all four syntax flavors.

[Core managed fields](core_fields/main.phs) groups builder snapshots, scoped
mutation, exception identity, carrier delivery and rollback. Run
`bash compiler/tests/compiler_capabilities/core_fields/run.sh` from the root
on Linux with Clang, libc++ and the runtime and LLVM support archives built.
The driver injects a throwing second copy through the linker's wrap option
and runs both targets with sanitizers. Set `OPT=-O2` for the optimized check.

[Nullable results](nullable_results.phs) and its [provider](nullable_results_provider.phs)
exercise PHP `result<?int>` across source units. One executable per backend
checks four states, both signed endpoints, method and function returns,
forwarding, typed reads, `take`, output and cleanup. Twelve separate failure
runs check the exact trace before a failed read. The carrier admission test
covers invalid uses. [Carrier types](../carrier_types.php) checks canonical
identity and publication boundaries. [Carrier values](../carrier_values.php)
edits and deletes the provider and compares incremental recovery with a
fresh compilation.

[Buffer-backed record lifetime](libraries/nesting.sh) runs on demand from the
repository root with Clang, libc++, the LLVM support and runtime archives and
JSON enabled. It checks context-aware range operations, rollback, nested
collection counts and execution through both emitters under sanitizers.
The [library matrix](libraries/records.sh) uses the same provider fixture.

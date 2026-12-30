# RT3.1 — Ordinary authored text binding

Doc Status: planning

Audit at `d2b22b3f3`. See [RT3](rt3_audit.md), [ordinary export rules](../../authored_libraries.md#ordinary-binary-exports)
and [byte semantics](../../string_slice.md#php-scalar-byte-helpers). See [implementation and measurements](rt3_1_results.md).

## Local observations

- A temporary PHS client called urlencode with the named argument `string`,
  rawurlencode, urldecode, rawurldecode, strrev and str_rot13. The existing
  dump and both emitters accepted it. The standalone lowered_ir.php route
  selects native runtime calls. The C++ output calls scpp::php functions and
  the standalone LLVM diagnostic route produced a bindings.cpp companion.
  This tool bypasses installed SDK selection. No conclusion about application
  C++ compilation in installed LLVM follows from that probe.
- Constructed six in-memory managed-v1 rows via library_function::installed
  with one readonly string parameter and a fresh string result. All six matched
  the generated input, result and borrow mode. All six were rejected by
  Collection_IO::aliases with “Incompatible SDK field export”. Its vector
  requirement excludes every one. No compiler edits or remote builds.
- Start with all four URL forms and strrev. Reserve str_rot13 for proving
  another compatible binding only requires source and a role association.
  These are PHP bindings. Test existing cross-flavor peers and imports without
  adding new language spellings.

## Reuse and gaps

1. Keep generated source identities, labels, modes and diagnostics. The
   trusted SDK role association chooses a compatible exported symbol per
   arity. The authored function owns its actual signature. Ordinary named
   calls to that function keep its own labels. Preserve receiver order,
   conversions and checked extraction on the original call.
2. Generalize [alias validation](../../../compiler/04_analyze/prepare/collection_io.php)
   using the existing export vocabulary. Keep validation of role eligibility,
   duplicate and native conflicts, module availability, supplied arity, exact
   types, modes and effects. Removing needs_vector alone could redirect
   unrelated matching builtins. Reject unauthorized mappings, missing pins
   and attempts to supply a migrated alias through an undeclared fallback.
3. [Preparation](../../../compiler/04_analyze/prepare/prepare.php) already
   projects ordinary imports conditionally in project_runtime_call. Share
   that behavior with the currently unconditional vector projection in
   aliases. Bind the target once. Keep stable_reads, library_alias, operand
   order and the existing [managed call path](../../../compiler/05_backend/lowering/calls.php).
   Verify integer-only and integer-result transport too. No additional ABI
   or backend instruction is justified by these text functions.
4. Reuse the schema-3 runtime-fields package for the pilot. Keep its explicit
   namespace and dependency pins. This retains a package dependency on
   collections, even for pure text. Do not require a vector operand. Avoid
   creating a package for every algorithm or altering schema-2 compatibility.
   Keep the private bootstrap below the library. Prevent a migrated function
   from silently calling its original native implementation inside the provider,
   where aliases are disabled. Keep runtime byte access restricted.
5. [LLVM SDK publication](../../../runtime_next/string/independent.php)
   enumerates scalar adapters by installed header. [Scalar text generation](../../../runtime_next/string/scalar_text.php)
   still renders native algorithms. Use the same reviewed ownership decision
   for publication and binding. A shared header may be required by other
   functions. Audit remaining internal calls, particularly query encoding,
   before retiring native definitions. Check the actual SDK symbol set and
   consumer relocations separately from the legacy comparison runtime.

## Checkpoints

- **Binding proof.** Qualify a simple reversal through the ordinary profile,
  with the seven established mappings intact. Reject re-pinned invalid targets,
  wrong modes, arity, effects, duplicate mappings and incompatible packages.
  Verify partial profiles, alias removal, restored edits and diagnostics.
- **Algorithm proof.** Share one encoding loop and one decoding loop behind
  four fixed exports. Use checked byte operations and existing construction.
  Test every byte, empty and embedded NUL, high bytes, plus, tilde, space,
  lowercase input escapes, uppercase output escapes, malformed and overlapping
  escapes, and single-pass decoding of %252F. Reverse bytes, including invalid
  UTF-8. Include effectful inputs, named labels, aliasing and temporary results.
  Use independent expected bytes alongside the old provider.
- **Closeout.** Demonstrate the sixth binding without compiler changes. Run
  scalar_text.py, runtime_export.py, fields.py, partial_profiles.py, installed
  negative checks and LLVM independence on dev002. Cover both producers and
  both consumers, clean/edit/restore parity, sanitizer runs, archive membership,
  allocation counts, execution and build cost. Coordinate timing with O1.
  Report active and retained native bodies and their callers. Discuss any
  ABI extension, new intrinsic or change to language permissions first.

# Expectation provenance

The first expected TSVs were generated and hashed before the first source probes. The initial digests are retained in `expected-before-comparison.sha256`. The stage rules and scalar operand/operation/context decision table stayed the same.

The first probe pass exposed three fixture issues. `take` and `set` are reserved on the tested paths, so the synthetic fixture functions use ordinary names. The prefixed-literal witness now uses octal instead of binary for the admitted case and has a separate binary-prefix rejection, as the frontend contract specifies. The early-entry-return witness uses a selected conditional branch so an unrelated restriction on statements after a terminal return cannot invalidate the witness.

The probe uses the published declaration-diagnostics checkpoint before body preparation, matching the order in `Program_Preparation`. Reports display `bool_t` and `null_t` as compiler implementation identities and compare them to the source canonical spellings `bool` and `null`.

Two indexed-floating witnesses were added as explicitly open policy calls. The language contract covers floating locals and narrow integer indexed writes, while the existing audit asks for a decision on floating indexed writes. These probes are descriptive and have no inferred pass/fail expectation.

The scalar expectation expansion also exposes operand-conversion and compound write-back columns. These are derived from the contract's selected numeric domain, independent shift count, and checked byte write-back rule. The added columns do not change any original admission counts or expected types.

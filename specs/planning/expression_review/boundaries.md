# GC14E inputs, types and infrastructure

Doc Status: planning

E01 at `886faece0` plus the scanner. Relative paths start at compiler/. PHP AST v120 enumerated 108 units including boot.php and main.php, 2,101 named declarations or property hooks and 110 anonymous functions. The token ledger indexes exact candidates by scope and multiplicity. These are review groups and named exceptions to the group disposition. Counts include methods without expression decisions.

| Area | Methods and hooks | Disposition |
|---|---:|---|
| 01_prepare_inputs | 226 | Preserve source flavor for file identity, cache and provider parsing. expression_provider and pipe_provider bind actual provider invocations. Check pipe_provider::destination lexical owner lookup with nested calls in E10. |
| 02_tokenize | 25 | Keep flavor-specific tokenization and ranges in tokens.php. E03 verifies operators through each supported grammar. |
| compiler | 119 | Preserve declaration owners, namespace and symbol links. dependencies.php 338,507–513 uses caller and lambda identity. Verify reference origin propagation and closure edge removal under edits in E11. |
| host | 277 | Keep syntax and compilation projection by producer. Update compilation.php 140–162,221,284–302 and syntax.php together for generalized targets. Check serialized shapes and recovery in E11. |
| metadata and tools | 34 | Publication, inspection and scanning. Check both profiles. No language permission follows from a generated helper name. |
| types | 1,420 | Keep declarations, syntax builders, signature binding and diagnostic spelling. Review conversion, lifetime and use decisions below. |

* E04–E06. definition.php 226–228 infers copy or consume from ownership and producer classes. 272 and 1145–1147 test local identity for shortcuts. 1970,2023,2195 use named storage or return context. Carry transfer, stability and caller use separately. fixed_array.php 198–206 enumerates accepted parents and sources, excluding a for initializer. Preserve explicit storage and extent requirements. generator.php 67–70 accepts call or move. Preserve linear ownership. Test equivalent projections without inventing copies.
* E07–E08. runtime.php 470–471 selects coalescing over a direct index. Preserve absence and lazy delivery. definition.php 675,1195–1219,1857,2250–2257 handles result kinds, literal labels, null and direct operand shortcuts. Check whether each shortcut has a fallback. boxed.php 248–249,295–296,393,420 derives operands from assignment or binary syntax, peels casts and tests keyword null. Preserve kind and effects for equivalent values. carrier.php 213,958 recognizes authored literal words.
* E09–E10. position_index.php 95–104 inspects receiver identity, retention and escape. native_abi.php 39,70 checks THIS fields and named local arguments. Keep alias and lifetime evidence, including revalidation. callback.php 342 recovers a known lambda from its binding. Verify indirect fallback. struct.php 497,615–628,1064 distinguishes initialization forms and explicit generic arguments. Keep grammar-specific default rules separate from ordinary expression admission. resolution.php 54,82–88,143–145,761 uses extent syntax and parameter ownership. Keep binding identity and readonly transport.
* E11–E12. Retest diagnostics and incremental invalidation after changing projections. Include use in a for clause, an expression wrapper around a reference return, a changed callable origin and a discarded effectful constant. The declaration census and token ledger provide navigation. They do not prove semantic equivalence.

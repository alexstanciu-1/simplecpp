# Concrete type dependencies

Doc Status: supporting

Use a type name for display, lookup or emission. Select behavior through a prepared operation and its required capabilities. Reject an unverified external binding even if its layout fits. Apply this rule to metadata, authored source and hybrids, including the authored implementation of the standard vector.

## Focused check

After building the compiler publication, run `php compiler/tools/check_type_dependencies.php`. The scanner tokenizes PHP implementation files under compiler/ and tools/api_generator/, including PHP templates and the selected generated catalog. Tests and examples provide evidence and do not participate in compilation. Set `--generated=/absolute/path/to/generated` to substitute another publication. The command needs PHP 8.5 and uses no compiler bootstrap. Use `--inventory` for line, file, declaration, rule and reference. With `--strict` any outstanding migration dependency fails.

A dependency is counted by relative file, enclosing declaration, rule and normalized reference. Moving a line alone does not affect that identity. New references and increases in multiplicity fail. Retire a decreased count in the same patch. Use `--remaining` to inspect counts before comparing with tools/type_dependency_debt.tsv. That temporary ledger records findings, including candidates for physical review. Do not copy increases into it. Generated catalogs can omit or repeat bindings depending on publication, so only increases beyond the recorded profile envelope fail for generated units. Compare the supported profiles before lowering their limits.

Review an exception individually in tools/type_dependency_policy.json. Each row specifies file, scope, rule, reference, count, category, reason, contract and fixture. When all other fields are identical, a references object may map each exact reference to its individual count in place of reference and count. A sites list groups entries with the same file, category, reason, contract and fixture. Each entry is an exact triple of declaration, rule and reference counts. No pattern matching is performed. Categories cover the declaration's own implementation, registration, a physical recipe or a verified external ABI. Keep consumer decisions outside those exceptions. An unneeded handwritten allowance fails the check. Review generated allowance retirement against all relevant profiles.

## Limits

The checker locates syntactic dependencies. It cannot infer arbitrary dynamic strings, the meaning of renamed helpers, effects of an expression, or semantic restrictions encoded in native code or publication data. Review the underlying declarations and run paired positive and negative checks. Verify the generated output after changing templates. Substitution, grant removal, comparison of delivery contexts and tracing emitted operations back to their permission are independent acceptance gates in the [implementation plan](../../specs/planning/general_operations.md).

## Generic operations

Generic preparation derives requirements from each declared binder.
Compare shared bodies with explicit `#[Specialize]` controls. Check the
emitted owner counts independently of output equality. Exercise a missing
descriptor and its restoration with both retained and fresh projects.
A typed record bridge must call its shared owner.

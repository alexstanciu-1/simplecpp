# Scalar write coverage pilot

Doc Status: supporting

This on-demand PHP 8.5 harness generates PHS in memory and builds under
`/tmp/scpp-writes-*`. Generated sources, expected rows, native products and
results stay outside the checkout. See the [pilot review](../../../../specs/planning/compiler_capabilities/scalar_writes_pilot.md).

From the repository root, use the following focused commands.

```sh
pilot=compiler/tests/compiler_capabilities/scalar_writes/run.php
php "$pilot" self-test
php "$pilot" reconcile
php "$pilot" list
php "$pilot" emit 'mixed.byte.int.+='
php "$pilot" stage 'scalar.int8.ref.**='
```

Run the complete passes on dev002 with the configured Clang build, libc++,
`opt-18` and `build/clang/libscpp_runtime.a`. Each command prints its own
evidence directory. Supply the three directories in order to review.
A single ID can follow any stage or native mode for isolation.

```sh
php "$pilot" stage
php "$pilot" cpp
php "$pilot" llvm
php "$pilot" review "$stage_dir" "$cpp_dir" "$llvm_dir"
```

- [Rules](rules.php) declare the profile, payload, operator and direction tables.
  [Cases](cases.php) apply them to source templates. The legacy checksum fixes
  the ordered ID, tab, original source and newline for each of the 702 rows.
  A suffix observes storage in the native program.
- [Observer](observe.php) inspects a terminal write in main or the declared
  reference helper. It separates collection, publication, preparation and lowering.
  Only cases with explicit fact selectors inspect the AST.
- [Native execution](native.php) groups by profile, isolates names, verifies
  emitted LLVM modules and launches each case separately. An unsuccessful
  build blocks the entire group. Replay one ID to isolate the cause.
- [Validation](validate.php) checks inventory counts and fault controls.
  Reconciliation reads earlier expectations and generated identities only after
  independent expansion. Neither source supplies answers to the generator.
  Review compares expected inputs, compiler PHP content, selected contracts,
  metadata, PHP version and native archive. Retain the toolchain version with
  the run. Review does not fingerprint the operating system or native toolchain.

When extending coverage, cite the source clause, add a disjoint decision or
outcome, update the reviewed partition counts and run the fault controls.
Keep the original baseline frozen. Add separate witnesses for stronger checks.

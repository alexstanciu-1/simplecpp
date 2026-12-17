# Scalar write coverage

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
  build blocks its batch. Replay one ID to isolate the cause.
- [Validation](validate.php) checks inventory counts and fault controls.
  Reconciliation reads earlier expectations and generated identities only after
  independent expansion. Neither source supplies answers to the generator.
  Review compares expected inputs, compiler PHP content, selected contracts,
  metadata, PHP version and native archive. Retain the toolchain version with
  the run. Review does not fingerprint the operating system or native toolchain.

When extending coverage, cite the source clause, add a disjoint decision or
outcome, update the reviewed partition counts and run the fault controls.
Keep the original baseline frozen. Add separate witnesses for stronger checks.

## Complete plain scalar table

Pass `--plain` before the command to select the [9,801-case domain](../../../../specs/planning/compiler_capabilities/plain_scalar_writes.md).
Omitting it keeps the original pilot, including the 702-case baseline.
IDs use destination, left type, right type or `unary`, and spelling.
For example, `php "$pilot" --plain emit 'shared.uint16.byte.**='` prints
one case. Quote IDs in the shell.

```sh
php "$pilot" --plain self-test
php "$pilot" --plain reconcile
# Full passes on dev002
export SCPP_WRITE_JOBS=6
php -d memory_limit=1G "$pilot" --plain stage
php -d memory_limit=1G "$pilot" --plain cpp
php -d memory_limit=1G "$pilot" --plain llvm
php "$pilot" --plain review "$stage_dir" "$cpp_dir" "$llvm_dir"
```

The runner splits each profile into batches of at most 900 programs.
The default is one worker. Selecting 2–8 workers requires PHP pcntl.
Each worker owns a separate module, build directory and process outputs.
The review command checks every required result against the independent
inventory, including failures and blocked batches.

# Compiler capability regression tests

Doc Status: supporting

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

Run the Basic and Special Types fixtures with
`ctest --preset default -R '^compiler_capabilities_'` after configuring and
building the default preset. The driver also accepts an individual fixture
name, for example `python3 -B compiler/tests/compiler_capabilities/run.py integer_control`.

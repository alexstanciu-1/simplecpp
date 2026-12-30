# Fundamental compiler catalog

Run `php compiler/metadata/publish.php /absolute/output/compiler/generated`
in an isolated compiler installation. Publication replaces the PHP and JSON
contents of that dedicated directory. Keep it separate from SDK publications.

The generated registry depends on `compiler/types/sdk_roles.json` as well as
`fundamental.json` and the selected target. The Runtime 2 compiler compares
all three inputs and the generated registry with the publication stamp before
reusing compiled output. Republish after changing role signatures, transport
permissions or result services.

`AUTHORED_AGGREGATE_RESULTS` maps each admitted identity to its target
service. An empty service denotes the scalar text protocol. The publisher
checks prerequisite services and nullable layouts before deriving additional
collection bindings. Lowering uses the selected service, and LLVM 2 advertises
only the services in the active profile.

The Linux x86-64 target supplies the integer and floating facts needed by the
common scalar generator. Value kind order determines the bit positions in
preparation. The compiler owns these inputs and requires no runtime checkout,
native layout probe or prebuilt catalog.

The existing PHP generator also requires symbolic C++ spellings for types,
entry and checked operations, and a string identity for the common parser.
These are inert metadata in this target. They install no native implementation,
do not grant service availability and do not make managed strings executable.
Keep unsupported operations rejected at the target boundary.

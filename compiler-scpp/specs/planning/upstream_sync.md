# PHP compiler sync ledger

Doc Status: planning

## Per-commit review

Review each incoming PHP commit against its parent(s), including merge resolutions. Match handwritten folders and files by relative path, then compare declarations in order, including properties, methods, class constants, parameters and defaults. Review bodies as well. A change to admission, diagnostics, evaluation order or generated output can leave every signature intact.

For each commit, record its SHA, the affected symbols or contract, the disposition and any outstanding work. For a changed declaration, update the native mirror and verify its type and ownership. For an implemented body, port the logical change and run the relevant parity check. For a stub, keep the typed stub and record the behavioral obligation with its upstream regression. Shared generator changes belong at the recipe or template and need verification in the generated surface. Record tests-only and out-of-scope changes explicitly. Adapt changes manually when the branches have different implementations.

Use the [PHP annotation convention](../../../compiler/docs/code_style.md#native-reference-ownership) alongside the PHP signature. The inline hint gives the width or shape, standard PHPDoc supplies IDE types, and the declaration comment explains ownership, key semantics or lifecycle. For example, an import index can be an `array<string,uint32>` of positions into the owning vector; position zero is valid. Review the hint and native mapping together on edits. Keep unresolved choices tagged beside the native declaration.

Advance the **reviewed-through** SHA once every reachable incoming commit has a disposition. Keep open mirror work until its change and verification are recorded. Review future commits with `git log --reverse --topo-order <reviewed-through>..<PHP-tip>`. Check ancestry first if upstream history changes.

## First upstream review

Reviewed through local `v0.2/develop-php@ed0926e1cccebda5b09462f8eb4aa2969f48b049` against `dev/scpp@dbd76de8c`. The range from the original PHP baseline `9ebfaa42c` contains 19 commits including both merge parents. The separate `23c8e751d` declaration comparison remains evidence for that pass. The local remote-tracking ref pointed at sibling `cc5a95896`, a Lowered IR documentation change after the common merge. It is outside this 19-commit range.

| PHP commit | Disposition and outstanding mirror work |
| --- | --- |
| `fd2f9fa7f` | PHP patch already replayed as `9cdbf4118`. Native `types/hash.phs` mirrors the declaration, including its storage, method cache, interfaces and typed method stubs. Carry the live-only lookup/count/traversal, resolution and parser acceptance of member `lock` into the corresponding bodies. Apply the final syntax policy below. |
| `a5cd49f84` | Emitter body work. Qualify imported bases and interfaces consistently in inheritance, inherited constructors, virtual slots and base initializers. Use the imported-base regression when the native emitter runs. |
| `6bd1d870b` | Parser test only. Reuse qualified, grouped and repeated selector path coverage during behavioral parity. |
| `a1f151b61` | Native marker `inserting_index_store_type extends index_write_type` mirrored. Provider grants remain open. Preparation must guard writable foreach aliases by potential insertion. |
| `5d9266ff5` | Native marker `literal_key_interpolation_type extends index_read_type` mirrored. Provider grants remain open. Prepare keyed interpolation by that capability. |
| `9a576526b` | Resolver and generated registry. Use source-family metadata for owned callable elements and storage-family selection. |
| `83bec940b` | Shared generator. Carry source-visible collection methods and signatures from provider recipes into generated bindings. |
| `a8be1591d` | Shared generator. Preserve independent count, emptiness and append publication. |
| `9d4af6039` | Preparation and recipes. Require conditional-store capability for indexed coalescing assignment and preserve independent nested-write admission and diagnostics. |
| `b8831e1f5` | Shared generator. Preserve independent grants for key presence and coalescing lookup. |
| `57da62818` | Preparation and generated registry. Resolve lookup helpers by published operation, retaining capability-specific diagnostics and native member selection. |
| `203178bbf` | Publish `string_byte_find_if` via runtime metadata. Prepare callback arguments against their destination and validate their conversion in runtime calls. |
| `6609c1397` | Generator regression only. Reuse alias-guard coverage for providers without indexed-path grants. |
| `517baedf0` | Launcher example help only. Outside the handwritten compiler mirror. |
| `539f163f9` | Regression only. Reuse inferred mixed closure rejection and typed vector recovery. |
| `dd2bd73a5` | Inspection body work. Find the nearest function or closure return target and use its implicit-entry accessor. The local PHP inspection still climbs to a function body. Verify closure identity conversion versus checked entry conversion. |
| `4319bf314` | Audit documentation and archive changes. No handwritten compiler mirror. |
| `cbae1e007` | Merge resolution in two generator files. Keep the weak-cache switch alongside recipe-driven append, and resolve generic arity through storage families while retaining arity two for weak hashes. Verify both together on generator integration. |
| `ed0926e1c` | PHP patch already replayed as `c1dbcfecf`. Final policy removes the intentional modifier and ordinary weak-valued hash warning. No corresponding native declaration to add. |

After mirroring the three declarations, all 144 files parsed in the staged declaration check. Grouped preparation reported 214 diagnostics, down from 215 after typing the shared concrete recipe argument map. The preparation, parser, resolver, inspection and emitter changes above remain behavioral obligations wherever their native bodies are stubs. The generator work shares upstream inputs and should be integrated and verified together.

## Owner-written property migration on the compatibility branch

Mirror the implementation policy in the root AGENTS.md. When porting the parser
and preparation bodies, preserve protected reads with private setters and require
a valid enum case on every normal exit from a PHS constructor that initializes
an owner-writable enum field without a default. See the regression in
`compiler/tests/private_set_native.py`. Preserve the PHP file-root repeat-publication
guard when implementing `ast_file_node::complete()`.

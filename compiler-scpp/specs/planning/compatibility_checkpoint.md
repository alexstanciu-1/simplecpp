# Compatibility branch declaration checkpoint

Doc Status: planning

Measured the mirror from `dev/scpp@3187016bd` against the handwritten PHP compiler at `codex/php-native-compatibility@23c8e751d`, before integrating bootstrap changes. The donor previously parsed 144 staged declaration files and reported 214 grouped preparation diagnostics.

## File and symbol parity

The [symbol inventory](probes/declarations/parity.tsv) covers 148 PHP files. All 144 donor paths have a PHP counterpart. Four missing mirrors account for 27 classes and 204 named entries including their members.

| Missing mirror | PHP classes |
| --- | ---: |
| 01_prepare_inputs/project_records.phs | 5 |
| 01_prepare_inputs/provider_records.phs | 11 |
| 05_backend/cpp/bundle_records.phs | 5 |
| host/build_records.phs | 6 |

Among the 144 paired files, 32 match the declaration-shape comparison and 112 need review. The inventory finds 286 PHP-only named entries across 45 file pairs, 200 native-only entries across 37 and 674 differing same-name shapes across 104. The file groups overlap. These counts exclude synthetic AST labels for imports, trait uses and similar entries. Constructor promotion counts as declaring a property. A promoted PHP property represented by an explicit native field counts as a shape difference. A typed native collection, explicit override or changed signature can also produce a difference. Inline hints and order have separate columns. A shape match does not establish behavioral parity.

## Local PHP bootstrap

The [first failure per staged file](probes/declarations/bootstrap_parse.tsv) records 82 passes and 62 failures. Counts group the first rejection by the source construct at that location. Later blockers within the same file remain unmeasured.

| First rejected construct | Files |
| --- | ---: |
| Collection field initializer, including static | 21 |
| Field-backed constructor parameter | 11 |
| Readonly class | 9 |
| Typed file call directive | 6 |
| Keyword-named enum case in a declaration or use | 5 |
| Constant table or initializer | 3 |
| Private setter | 2 |
| Static enum method | 2 |
| Qualified constant expression | 2 |
| Static interface method | 1 |

The combined project stops at the readonly class in `01_prepare_inputs/expression_provider.phs`. Preparation and C++ generation were not reached. The local project diagnostic is a parse failure; there is no local preparation count to compare with 214.

## Reproduction and port order

Refresh the branch's generated PHP bindings with `cmake --build build/clang --target scpp_compiler_publication` after switching branches. Stale generated scalar signatures from the donor can prevent the local compiler from starting. Run `php compiler-scpp/specs/planning/probes/declarations/inventory.php compiler compiler-scpp` for the TSV, then `php compiler-scpp/specs/planning/probes/declarations/whole.php /tmp/NEW_DIRECTORY` for individual parses and the combined project. The probe stages typed stub bodies and normalizes namespace wrappers. The location column refers to those staged files.

Start bootstrap integration with collection field initializers, followed by readonly classes and field-backed constructors. The first group accounts for the most visible failures, and the second includes the combined project's first blocker. Retry every affected file after each group. Reconcile the four missing record files and the paired symbol inventory separately. Once all files parse, rerun combined preparation before prioritizing type mappings.

## After field initializers, readonly classes and field-backed constructors

| Bootstrap checkpoint | Previous failures retried | Newly parsing | Total parsing |
| --- | ---: | ---: | ---: |
| Collection instance and static field defaults | 62 | 12 | 94 / 144 |
| Readonly classes and field-backed constructor parameters | 50 | 25 | 119 / 144 |

A full staged run confirmed 119 passes. The combined project now stops at the private setter on `Pipe_Provider::$files` in `01_prepare_inputs/pipe_provider.phs`. Preparation remains unmeasured. The [updated per-file results](probes/declarations/bootstrap_parse_after_fields.tsv) retain the first rejection for each of the 25 remaining files. Private setters and typed file calls each block six files, keyword-named enum cases five, constant tables three, qualified constants and static enum methods two each, and a static interface method one.

The native tests exercised field default storage and cross-file edits, readonly inheritance and construction, and field-derived parameter types and defaults. The bootstrap emitter uses this branch's typed C++ declaration requirements during collection default lowering.

## After public reads with private setters

Ported the PHP bootstrap support from `3e88200dd`. All six files previously blocked by `public private(set)` passed that declaration. Five now parse throughout; `03_parse/cursor.phs` reaches its keyword-named method `Syntax_Cursor::take`. Retrying the 25 prior failures left 20, and a full staged run confirmed **124 of 144 files parsed**. The combined project now stops at the fixed enum table `Tokenizer::PUNCTUATION` before preparation.

The native regression covers owner writes and outside reads, subclass and external rejection of writes and mutable-reference binding, and resident/fresh agreement when a field changes from private-set to public and back.

## After fixed enum constant tables

Ported the bootstrap implementation from `2a03b96a4` using the compatibility branch's typed declaration requirements and layout records. Of 20 prior failures, three files now parse throughout: `02_tokenize/tokens.phs`, `compiler/dependencies.phs` and `host/qualification.phs`. The latter reaches parsing through the shared fixed-array constant syntax; its string table still needs separate preparation verification. The full staged run confirms **127 of 144 files parsed**. The first combined failure is the keyword-named enum case in the default `member_visibility::public` in `Constant_Syntax::read`.

A focused native fixture using the mirror's two table declarations returned all 59 punctuation cases and all four dependency helper cases in PHP order, with identical names and backing values. Both tables lowered to inline constexpr arrays. With optimization disabled, both symbols were visible in read-only sections with no startup initializer. The native regression also checks write rejection and fresh/resident agreement on a cross-file case rename and recovery.

## After keyword-named enum cases

Ported PHP enum case spellings from `d6e98bc88`. The native regression verified all five names through `enum_name`, the omitted `Visibility::public` default, a table initialized with `self::empty`, and `Leaf::class` as a type marker. Renaming a case in another file produced the same diagnostic in resident and fresh builds. Restoring it recovered the original output.

Five of the 17 previously failing files now parse. The full staged run confirms **132 of 144 files parsed**, with no previously passing file regressing. The combined build stops at the declaration of `Syntax_Cursor::take` in `03_parse/cursor.phs` before preparation.

## After batch A

The take method spelling, static enum methods, qualified member constants/defaults and static interface contracts each passed their native regression. The full mirror parses 138 of 144 files. Each remaining file first rejects the typed file signature; the combined build stops in `05_backend/cpp/bundle.phs`.

## After batch B

All 144 staged declaration files parse. The combined build reaches declaration preparation and reports its first error on the 11-element string table `ENVIRONMENT` in `host/qualification.phs`. The current bootstrap accepts the fixed-array declaration syntax and prepares enum elements only. The diagnostic is `Enum table requires a nominal enum element`. Grouped preparation reporting has not been ported, so this is the first visible error and further errors remain unmeasured.

The focused typed file call and module tests verified argument order, retry after a throwing argument or body, skipping arguments after successful initialization, fresh state on repeated application entry, dependency visibility, and void-only once calls. Separate resident/fresh revisions checked misplaced and entry-point file signatures and recovery. The four missing PHP record mirrors remain outside this 144-file count.

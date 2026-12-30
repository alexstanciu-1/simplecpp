# Physical operation audit of auxiliary provider generators

Doc Status: planning

## Coverage

For [P10](physical_operations.md#p10--removal-and-final-qualification) I read these 21 files in `tools/api_generator/php/` in full, including top-level declarations, every function and method, callbacks and embedded output. PHP 8.5 `PhpToken::tokenize` in parse mode counted 116 named declarations and 29 anonymous functions, including 26 arrows. I traced provider selection through publication inputs, compiler generation and the relevant runtime templates. The review found one missing bound in `resource_modules.php`. The other 20 files are unchanged since `b32e85f84`.

The [runtime header contract](../runtime_public_headers.md), [checked conversions](../checked_conversions.md) and [generator ownership map](../../tools/api_generator/README.md) distinguish source capabilities from native provider obligations. M denotes metadata, C semantic capability, P provider, I intrinsic representation and A ABI.

| File | Named | Anonymous | Class | Responsibility and finding |
| --- | ---: | ---: | --- | --- |
| `boxed.php` | 1 | 0 | M P A | Requires measured family layouts, exact key and miss policies and published scalar transports. Mixed copy-on-write and dynamic identity have distinct null-write rules. |
| `boxed_dispatch.php` | 9 | 4 | C P A | Derives reachable scalar pairs, updates, casts and masks from the compiler plans. Widened wrappers must preserve every reachable and missing case. Native bridges replace live boxes and construct fresh strings. |
| `cli_helpers.php` | 5 | 2 | P A | Checks exact arities and exports. Argument snapshots need entry state. Environment-only publication can omit startup. |
| `inline_boxes.php` | 4 | 1 | M I A | Checks the 24-byte, 8-aligned profile, unique byte tags, extraction and flavor policies. Tag-pair labels and source masks project the same scalar decisions. |
| `input.php` | 24 | 0 | M A | Validates native kind order, metadata names, headers and scalar tokens. Duplicate keys fail after decoding. Oversized numbers stay lexical and cannot silently become layout sizes. |
| `json.php` | 3 | 1 | M P A | Matches requested operations against exact scalar, nullable, box and result publications. Batch readers use published integer or string vectors. |
| `json_handles.php` | 5 | 3 | P A | Document and pull-reader groups own separate exports. The parse error uses a writable argument. Reader methods share native signatures and decoder access depends on decode publication. |
| `module_functions.php` | 8 | 4 | M P A | Resolves type exports, arity, reference masks and overload selectors for filesystem and regex. Callback rows, ordered rules and optional outputs keep their physical parameter order. |
| `query_builder.php` | 3 | 0 | C P A | Intersects requested key and value sets with published collections. One overload plan covers the mixed fallback, exact typed writers and one through four arguments. |
| `regex_captures.php` | 2 | 0 | P A | Uses published string-vector storage and falseable carrier prototypes. Input-only rows need no result carrier. |
| `regex_modes.php` | 7 | 0 | M P A | Validates flags, cell shape, key type and order. Emits inner types first and preserves writable capture output and callback count placement. |
| `render.php` | 15 | 3 | M I P A | Resolves scalar aliases, checked helper declarations, exact allocation pairs and visitor methods. Transform grants control helper headers. Task result extraction follows the selected value convention. |
| `render_boxed.php` | 1 | 1 | P A | Emits family storage, same-family reads and writes, key normalization, literal guards, record visitors and native conversion fences. Unpublished visitor leaves reject the operation. |
| `render_conversions.php` | 1 | 0 | P A | Uses each prepared conversion's symbol, native identities and fallibility. Deleted overloads fence unintended scalar inputs. |
| `render_json.php` | 3 | 0 | P A | Emits selected signatures and explicit byte, scalar or boxed transport. Tests nullable presence before reading and moves successful decoded payloads into their result carrier. |
| `render_modules.php` | 6 | 2 | P A | Hash slots, stable writes and coalescing come from the concrete recipe. Ownership templates separate transfer, retention and weak locking. External records require nonthrowing destruction. |
| `resource_modules.php` | 4 | 3 | M P A | Validates handle retention, UI affinity, fresh results, borrowed inputs, mutable slots and ordered value tails. Native and compiler declarations share parameter masks. See the arity limit below. |
| `scalar_abi.php` | 4 | 2 | I P A | Compares exact native identities when excluding overloads. A fallible concrete conversion requires a named checked binding. The native int fallback widens first. |
| `stringable.php` | 2 | 0 | C P | Selects explicit scalar formatters, decimal integers, identity and published builders with a read-only string result. |
| `text_builders.php` | 3 | 2 | M P A | Propagates create, read and write modes, receiver effects and published native extent. Current string inputs occupy the first explicit argument. |
| `text_helpers.php` | 6 | 1 | C P A | Synchronous readers require ordinary text and integer inputs. The callback search takes its own string value. Hash join consumes string values in traversal order. |

## Cross-checks and correction

- `positionIndexKeys()` reads the first available vector recipe. `families.php::vectorConcreteRecipe()` accepts only shared-buffer storage and always returns `collections/vector`. Its three key widths are filtered by active integer exports. The configure-time header check in `submodules.php` also requires a vector, hashes and nullable int64.
- `compiler/metadata/publish.php` makes every owned-text, materialized and packed-history box profile imply table support. These profiles therefore have the base interfaces required by `renderInlineBoxTypes()`. The optional integer helpers in `render.php` supply private implementations for widths below 64 other than uint8. The arithmetic declaration template already covers uint8 and int64.
- Before the correction, `resource_modules.php::prepareResourceModules()` bounded mutable indices but built the const-reference mask without checking parameter count. In an in-memory probe a 33-handle operation produced 8,589,934,591, wider than the uint32 mask in `compiler/types/runtime.php`. The 157 checked-in resource operations, including filesystem resources and boxed PHP operations, have at most six arguments. Resource publication now applies the same 32-input bound as `module_functions.php` before shifting. The generator contract test checks disjoint mutable and const-reference masks including the top bit at 32 parameters, then rejects 33.

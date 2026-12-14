# Integer scalar family conformance audit

Doc Status: planning

[Integer scalar correction progress](integer_scalar_progress.md) · [Program progress](progress.md)

Audited `v0.2/develop-php` at `3f648f945`. The current global-storage decision is
recorded in the [namespace contract](../../namespaces_v0_2.md#explicit-globals)
and the [correction tracker](integer_scalar_progress.md). This report covers the PHP bootstrap, its generated
compiler handlers, shared lowering, C++ and LLVM backend boundaries, published runtime
algorithms, and the PHS descriptor projection. It inventories each major consumer of
integer capabilities and records focused evidence. [Conformance baseline](baseline.md)

## Result

Integer type identity, conversion permissions and most operator admission are substantially
metadata-driven. Source evaluation consumes generated code. The generator expands family
rules into concrete promotion tests, and shared lowering maintains another set of concrete
type classifications for storage, call transport and expression dispatch. In two verified
cases, a generated admission succeeded and the backend rejected the resulting prepared
program. The first correction should align those admissions with storage support, then
give integer values a shared representation contract that ordinary lowering can consume.

## Family boundary

| Identities | Source availability and role | Consequence |
|---|---|---|
| `int64` and `uint8` | Always active. `int` aliases `int64`, and `byte` aliases `uint8`. | Aliases share identity, including assignment and reference binding. Untyped integer literals and ordinary inferred integer literals start as `int64`. A byte value has ordinary unsigned integer semantics in admitted operations. |
| `int8`, `int16`, `int32`, `uint16`, `uint32` | Published compiler identities gated by the application selecting `runtime-numeric`. | They reuse family conversions and operation groups. Representation descriptors are generated and can also serve compiler-owned storage decisions such as compact enum layout. Source naming still requires the module. |
| `uint64` | Published unsigned transport when the runtime publishes the type, with a numeric-module source requirement. The generator adds it after ordinary family planning. | It can cross supported declarations and native call boundaries. It does not enter the compiler's ordinary arithmetic, cast, or host constant-evaluation family. Runtime publication of an operation does not grant source admission. |
| `bool`, floats, enums, carriers, boxed values | Separate semantic identities or wrappers. | Conversion, projected payloads and shared ABI representations do not grant independent integer arithmetic, equality, or reference semantics. |

[Scalar family and optional widths](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14) · [Numeric publication](../../numeric_module.md) · [Transport generation](../../../tools/api_generator/php/render_compiler.php#L359)

## Integer consumers

| Consumer | Current ownership and path | Audit result |
|---|---|---|
| Registration, aliases, and availability | `types`, `core_integers`, `integer_aliases`, `source_types`, `compiler.modules`, `compiler.value_types`, provider exports and native target facts feed `compilerTypePlan()`. Generated registration supplies aliases, kinds, capabilities and module requirements. `type_availability` enforces project selection. | Alias and availability decisions are generated. Bootstrap imports and CMake byproducts still enumerate integer filenames. The fixed eight native identities, spelling-to-representation validation and long-long literal ABI guard describe the current supported target and strategy. [Type plan](../../../tools/api_generator/php/compiler_plans.php#L48) · [Bootstrap imports](../../../compiler/boot.php#L91) · [Build byproducts](../../../CMakeLists.txt#L211) |
| Literals, inference, and constant expressions | The parser owns token and sign syntax. Generated int64 literal preparation owns exact magnitude limits, radix and native spelling. Typed boundaries apply their conversion rules. Declaration preparation separately evaluates its bounded int64 constant-expression grammar and tracks dependencies. | Canonical literal identity is intentional. Some consumers directly name int64 to find the literal decoder even though a generated literal-family access path exists. Host arithmetic for the constant subset needs explicit checked semantics, with shared tests for agreement with execution where both apply. [Literal planning](../../../tools/api_generator/php/compiler_plans.php#L121) · [Extent syntax](../../../compiler/03_parse/structures/types.php#L120) · [Constant preparation](../../../compiler/04_analyze/prepare/literals.php#L122) |
| Casts, typed destinations, assignment, and references | `compiler.conversion_families` expands directed family pairs. Complete domains select widening or checked narrowing. Constant facts can prove a conversion or produce a diagnostic. Unknown operands use canonical named runtime helpers. Context and source identity travel with the prepared conversion. | Family admission and runtime range algorithms are shared. Lowering still has separate word, byte, narrow, carrier and uint64 routes, with explicit classes at several boundaries. Ordinary assignment and references retain exact identity, subject to the contracts for conversions from special source families. The writable reference rule remains exact even when two types share a transport. [Family expansion](../../../tools/api_generator/php/compiler_families.php#L44) · [Conversion planning](../../../tools/api_generator/php/compiler_plans.php#L264) · [Checked cast contract](../../checked_conversions.md) · [Word conversion](../../../compiler/05_backend/lowering/numeric.php#L35) |
| Cross-family text, output, and boxed boundaries | Published formatters, echo bindings and boxed rules own several source and native permissions. PHP typed decimal text conversion to int64 has its own contextual path. The boxed integer tag and typed hash/sequence operations have a bounded native ABI. | A text formatter, optional decimal parse, echo, or boxed tag is an independent capability. C++ and JS direct echo rejected optional widths in the probes, while PHP has generated echo bindings. Distinguish an intentional text or box contract from duplicate dispatch within an admitted path. [Text conversion](../../../compiler/types/definition.php#L1051) · [Output metadata](../../../runtime/metadata/runtime.json#L1854) · [Boxed type](../../../compiler/types/boxed.php#L89) |
| Eager arithmetic, bitwise, comparisons, and shifts | `compiler.integer_operators` expands semantic operator groups. Integer domains select execution and conversions. Runtime publication shares the integer-domain resolver for arithmetic and has its own exact comparison adapter. Compiler comparisons and spaceship require an available compiler execution route. Shifts preserve the left type and check the independent count against its declared width. | Authored groups conform. Concrete generated preparation conditions and handwritten numeric IR dispatch still scale with type combinations. Runtime arithmetic and comparisons need not have identical source admission. Family validation and true exceptions belong with the generated rule. [Family operations](../../../tools/api_generator/php/compiler_families.php#L74) · [Runtime domain resolver](../../../tools/api_generator/php/scalars.php#L396) · [Numeric lowering](../../../compiler/05_backend/lowering/numeric.php#L365) |
| Mixed float, power, and flavor division | Mixed numeric arithmetic converts the integer operand to the floating execution type. Exact int64 power uses its checked binding. Python selects true division, floor division and divisor-sign remainder as distinct operations. | The ordinary mixed group is metadata-driven. The generator still spells the special true-division int64/float64 pair. Python optional-width addition works. Python true division on two optional widths rejects under the current bounded contract. Preserve distinct overflow, rounding, result and exception behavior. [Mixed generation](../../../tools/api_generator/php/compiler_families.php#L6) · [Power contract](../../integer_power.md) · [Python division contract](../python_flavor.md#python-division-floor-division-and-modulo) |
| Unary signs, complement, updates, and compounds | Generated capabilities prepare signs, bitwise not, truthiness and updates. Ordinary compounds select execution and separate write-back. Lowering snapshots the old destination, evaluates the RHS, applies the operation and checks before the final store. | Local optional widths work. A validated int16 field compound fails in lowering. Per-operator/width runtime symbols are ABI details. The repeated optional-width and byte routing and the concrete list granting integer compound participation deserve separate review. Preserve modulo-width unsigned operations, checked promoted write-back and the distinct semantics of updates. [Integer operators](../../../runtime/metadata/runtime.json#L2160) · [Compound lowering](../../../compiler/05_backend/lowering/numeric.php#L255) · [Field dispatch](../../../compiler/05_backend/lowering/function.php#L665) |
| Conditions, switch/match, loop control, and process entry | Family truthiness is generated. Python logical operators use the flavor's bool-only rule where applicable. Constant dispatch has a generated `integer_switch` capability. Entry prepares native status range separately. Structured loop emission has a narrow int64 fast path with syntax/effect guards. | Separate genuine language and target contracts from backend optimization cases. A shared descriptor should preserve short-circuiting, exact case identity, native entry range, and conservative fallback. It must not turn a fast-path restriction into source admission. [Conditions spec](../../compiler_scalars_v0_2.md#integer-family-signs-updates-and-truthiness--2026-11-06) · [Short-circuit lowering](../../../compiler/05_backend/lowering/selection.php#L118) · [Structured loop route](../../../compiler/05_backend/lowering/structured.php#L97) · [Entry preparation](../../../compiler/04_analyze/prepare/prepare.php#L7) |
| Locals, fields, globals, and nominal enum layout | Type metadata supplies declaration capabilities. Preparation uses type and context to settle values and layout. Enum preparation chooses compact storage from case extrema and uses canonical backing limits. | Confirmed global capability/backend mismatch. Inline field creation and plain writes work for a probed optional width. Enum extrema analysis is declaration-specific. Its handwritten lists of signed and unsigned candidate widths and reflective bounds checks can consume a generated representation inventory. Compact internal storage and source-visible backing are distinct. [Global preparation](../../../compiler/04_analyze/prepare/literals.php#L50) · [Global lowering](../../../compiler/05_backend/lowering/declarations.php#L876) · [Enum layout](../../../compiler/04_analyze/prepare/enums.php#L14) |
| Calls, defaults, returns, and ABI | Declarations, runtime overloads and prepared call sites own parameter modes and conversions. Native publication validates exact type identities. Lowered call signatures and argument staging use word, narrow and native transport routes. | A tested int16 mutable reference, defaulted int8 argument and int16 result work. Private IR word representation, real C++ type/ABI, required checks and writable-reference identity are distinct. Several signature and argument paths separately classify widths and uint64. [Signature lowering](../../../compiler/05_backend/lowering/scalars.php#L17) · [Argument lowering](../../../compiler/05_backend/lowering/calls.php#L798) · [Native scalar ABI](../../native_scalar_aliases.md) |
| Sequences, keyed collections, fixed extents, and generic uses | Provider recipes own enabled specializations, index/key types, traversal and mutation. Generic uses consume the operations available to their resolved types. Fixed array and segment roles have explicit element/index rules. | Integer identity does not publish `vector<int16>` or `hash<int,int16>` automatically. Both were rejected by the current default publication. Narrow and transport keys still have concrete classification in shared hash/selector lowering. Use the provider's key and value capabilities here, preserving exact key identity and positional/index bounds. [Collection traversal](../../collection_traversal.md) · [Type resolution](../../../compiler/types/resolution.php#L28) · [Hash-key lowering](../../../compiler/05_backend/lowering/declarations.php#L858) · [Segment indexing](../../../compiler/types/segment.php#L52) |
| Suspension, joined segments, serialization, and selectors | Generator frames, async results, segment worker arguments and structural writers have separate storage and ABI contracts. Selection recipes and runtime catalogs publish the native surfaces. | Handwritten choices include int64-only and finite type/storage lists. Treat these as separate backend surfaces when evaluating a shared integer descriptor. The exact segment control inputs or canonical signed index can remain explicit where required by contract. Selector width routing and emitted adapter ABI need parity checks when changing transport. [Generator word lowering](../../../compiler/05_backend/lowering/generator_words.php) · [MT provisioning](../../../compiler/04_analyze/prepare/mt_provisioning.php) · [Native segment lowering](../../../compiler/05_backend/lowering/parallel.php#L109) · [Selector width routing](../../../compiler/05_backend/lowering/selectors.php#L142) |
| Incremental, C++/LLVM, and PHS projection | Shared preparation attaches facts and tracks declaration dependencies. Shared IR lowers into C++ or LLVM, with generated native helpers where applicable. The PHS descriptor renderer consumes the type plan for an explicitly bounded descriptor set. | The optional-width fixture covers changed callee types, removal, repeated errors, module disable/restore, no-op reuse and fresh equivalence in cpp/php/js. The PHS generated integer surface is currently int64; it is not the complete PHP arithmetic/cast projection. Treat native mirror parity as its own porting deliverable. [Incremental fixture](../../../compiler/tests/optional_integers.php) · [C++ emission](../../../compiler/05_backend/emit_cpp/program.php#L15) · [LLVM adapter calls](../../../compiler/05_backend/emit_llvm/function.php#L289) · [PHS renderer](../../../tools/api_generator/php/render_compiler_phs.php#L6) |

## Reproducible findings

1. **Global storage admission disagrees with lowering.** With the numeric module selected,
   `global $value int16 = 10; echo (int)$value;` prepares an int16 global and
   `supports_global_storage()` returns true. Project emission reports
   `Unsupported scalar lowering: scpp\compiler\ast_global_declaration`, including
   when the global is unused. The same occurs for a public static int16 field.
   Int64 and byte controls emitted and ran. The namespace contract limits the existing
   global slice to its named core types, so this is a capability declaration/phase mismatch.
   First reconcile the capability and source diagnostic with that contract. Supporting
   additional global storage requires an explicit extension covering native representation.
   [Namespace global contract](../../namespaces_v0_2.md#explicit-globals) · [Static member contract](../../static_members_v0_2.md) · [Storage implementation](../../../compiler/05_backend/lowering/declarations.php#L913)
2. **Field compounds lose an admitted capability.** With a numeric-module project,
   `struct Meter { public int16 $level = 7; } $m = new Meter(); $m->level += 5;`
   prepares int64 execution with checked int16 write-back. Shared lowering rejects
   `ast_property_compound`. A shared-class field also rejects. The same int16 local
   compound, plain int16 field assignment, and int64 field compound emitted and
   ran. Determine the intended width coverage of each writable place in preparation.
   For supported places, route using the prepared storage and write-back with
   the existing receiver retention and old-value snapshot rules.
   [Property preparation](../../../compiler/04_analyze/prepare/prepare.php#L303) · [Field lowering](../../../compiler/05_backend/lowering/function.php#L665) · [Evaluation contract](../../expression_evaluation.md)
3. **Authored groups control real behavior, but generated promotion still enumerates pairs.**
   In a temporary compiler publication, adding `audit_short` to int16 aliases worked
   in a project. Removing int16's compound membership rejected its mixed int16/int64
   `+=`, and removing integer `bit_xor` rejected `1 ^ 2` in preparation. The unmodified
   publication emits 152 specialized `settle_binary` branches and 43
   `settle_compound` branches across seven active arithmetic integer definitions and
   float64. Counts are calls inside generated promotion overrides, excluding same-type
   fallback. The count measures generated structure, not execution cost.
   [Promotion rendering](../../../tools/api_generator/php/render_compiler.php#L1560) · [Compound selection](../../../tools/api_generator/php/compiler_plans.php#L589)
4. **Internal integer storage and transport lack a common capability.**
   `narrow_integer()` explicitly lists the five optional arithmetic widths,
   `word_scalar()` adds byte/bool/float, `integer()` covers int64 and several enum
   representations, and `word_hash_key()` also covers uint64. These are different
   questions. Where their consumers need the same representation rule, replace the
   repeated membership with a descriptor or typed query. Where a caller needs numeric
   ordering, an exact native key, an ABI type, or a particular stored bit pattern,
   keep that property explicit. `uint64` and float64 bits cannot be treated as signed
   numeric values merely because each uses 64 bits.
   [Type predicates](../../../compiler/05_backend/lowering/declarations.php#L851) · [Word transport](../../../compiler/05_backend/lowering/numeric.php#L9) · [Lowered IR](../../../compiler/05_backend/lowering/scalar_ir.php)
5. **Bootstrap and native projection still have concrete registration points.**
   The PHP bootstrap and CMake byproducts enumerate width files. The PHS renderer
   selects int64 explicitly from the shared descriptor plan and emits a bounded
   registry. Re-emitting PHS with the local runtime publication reproduced the
   tracked int64 descriptor. The inventory and registry differed by the extra
   enabled JSON reader descriptor. This is projection evidence, not native
   compiler behavioral parity.
   [PHP bootstrap](../../../compiler/boot.php#L91) · [PHS generation](../../../tools/api_generator/php/render_compiler_phs.php#L15) · [Tracked PHS registry](../../../compiler-scpp/generated/types/descriptor_registry.phs)

## Contract boundaries to keep

- Same-type arithmetic preserves identity. Different signed widths and signed/unsigned
  widths below 64 bits select the current int64 domain. Different unsigned widths
  require the still-inactive uint64 execution domain for ordinary compiler arithmetic
  and comparisons. Explicit checked casts, strict identity and left-domain shifts
  have separate rules. In focused probes uint16 + uint32 rejected, while uint16 >>
  uint32 executed successfully. Transport-only uint64 passed through a typed function
  and echo, and uint64 arithmetic was rejected. [Optional widths contract](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14)
- Division/remainder check zero, shifts check the left width, and power retains
  its checked overflow and negative exponent rules. Do not assign new values to
  the native signed-overflow domain. Unsigned multiplication uses a safe calculation
  representation before narrowing to the declared result. Ordinary C++/PHP/JS
  quotient truncation differs from Python floor division and remainder. Conversion
  rules also preserve rounding to floating point and checked truncation from it.
  [Arithmetic limits](../../../compiler/docs/arithmetic.md) · [Native helpers](../../../runtime/src/numeric/scalar_semantics.hpp) · [Python contract](../python_flavor.md#python-division-floor-division-and-modulo)
- The evaluation order and lifetime contract applies across binary and compound paths.
  The selected arithmetic strategy alone cannot establish that operand evaluation
  may be reordered. Preserve single evaluation, conditional RHS execution where
  required, storage selection and receiver lifetime, and write only after successful
  operation and checked conversion. [Evaluation contract](../../expression_evaluation.md)

## Proposed correction order

1. **Reconcile declaration and writable-place admission.** Agree the supported global,
   static and instance field coverage. Use one preparation-facing declaration or
   writable-place capability with known backend support. Test supported and rejected
   forms, read/write native representation, reference and alias effects, and recovery
   after a resident type edit. Keep a focused regression for each reproduced mismatch.
2. **Centralize integer representation and transport.** Generate the domain facts
   already known by type planning and expose the smallest queries required by numeric
   lowering and typed signatures. Reuse shared traits or handlers for implementation.
   Start with ordinary locals, casts, value calls and returns, then migrate collection
   or selector boundaries with ABI tests. Keep exact source identity on the prepared
   type and a separate representation choice in the backend.
3. **Use one eager arithmetic rule across eligible domains.** Retain the current
   grouped admission and named strategies. Replace duplicated generated pair tests
   where a shared generated capability rule can settle execution, result, conversions
   and write-back. Have shared lowering consume those facts and the backend representation
   capability. Preserve distinct power, shifting, checked division and short-circuit
   mechanisms. Compare generated branch count and edit/compile cost before generalizing.
4. **Align secondary consumers.** Draw enum storage candidates from a generated domain
   inventory, review bootstrap registration and fixed binding lists, and propagate the
   chosen descriptor contract to PHS as the corresponding native paths are ported.
   Keep exact named runtime symbols and explicit source-specialization boundaries.

The acceptance test for each correction is an existing width or supported alias
reusing the same semantic rule and backend path without introducing another concrete
operand-pair case. Include one valid and one rejected case, checked failures,
affected edit/deletion/recovery and fresh equivalence, and compare the C++, PHP,
JS and Python flavors wherever the language operation exists.

## Validation evidence

- **24 distinct focused CTest checks passed.** The 17-check compiler/generator run
  covered entry binding, frontend, literals, arithmetic, mixed numeric families,
  bitwise, unary and updates, promotion, compounds, optional widths, casts, text
  casts, stable-local narrowing, and the compiler and native numeric generator
  contracts. The seven boundary checks covered Python frontend, comparisons, globals,
  fixed-array storage, iterator and hash providers, and boxed integer operators.
  The boxed test initially failed to link against the stale local runtime archive.
  Rebuilding the `scpp_runtime` target with the default preset resolved it, and
  the isolated boxed test passed in 2.07 seconds. Its test driver exercises C++
  and LLVM output. The quick hash-provider check passed in 6.08 seconds.
- **Four-flavor execution.** A PHP entry passed int8 to a C++ function, then passed
  the int16 result to a JS function, and the int32 result to a Python function
  returning int16. The emitted C++ compiled with Clang 18, libc++ and `-O0`, and
  printed `20`. Additional focused executable probes checked optional-width
  reference/default/return handling, signed division/remainder in PHP and Python,
  checked-count shift admission across two unsigned widths, and narrow field/local
  storage boundaries. Full native matrices and the full default suite belong on
  dev002 and were outside this focused run.
- **Generated publication and mutations.** The production PHP compiler freshness
  check verified 39 artifacts. The alias, compound and bitwise ownership probes
  used scratch metadata and a scratch compiler. Publication and the source outcomes
  are detailed under findings 3 and 5. The existing generator fixture passed and
  reproduced 18 optional uint64 text-helper lookup warnings. This remains a
  fixture/publication audit item. [Generator fixture](../../../tools/api_generator/tests/compiler.php) · [Text-helper lookup](../../../tools/api_generator/php/text_helpers.php)

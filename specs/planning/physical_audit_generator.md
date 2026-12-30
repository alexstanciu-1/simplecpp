# Physical operation audit of generator dependencies

Doc Status: planning

## Coverage

[Phase P10](physical_operations.md#p10--removal-and-final-qualification) began at `ddd203ee8`. This review covers the seven files below in [tools/api_generator/php](../../tools/api_generator/php/), including the bodies they emit. PHP 8.5 tokenization in parse mode identified 105 named functions and 57 anonymous functions including arrows. Each anonymous function is covered with its enclosing function. Counts exclude PHP source embedded in strings. Line numbers refer to the reviewed worktree.

S denotes syntax, C semantic capability, M metadata, I intrinsic representation, P provider and A ABI.

## Findings and checks

- `prepareVectors` already verifies that the source specialization exists, checks the explicit conversion and records `element_source`. The native vector renderer now uses that field directly. The source class name remains part of the constructor signature.
- `compilerBinaryPlan` validates the operation and its lowering. The signed 64-bit execution branch in `compilerBinary` now consumes the arithmetic and bitwise categories from `compilerIntegerStrategy` in `compiler_families.php`. Predicate, ordering and floating cases take precedence. Checked division, shifts, powers and narrower operands keep their previous execution paths.
- A local before-and-after byte comparison passed for 86 samples totaling 3,765,314 serialized bytes. It covered all signed binary rows individually (19 each for int8, int16 and int32, 23 for int64), fundamental-only compiler generation, default compiler and runtime generation, a reduced catalog without floating arithmetic or its dependent promotions, and compiler and runtime generation with all 12 available vector cast pairs enabled. Default publication requests no vector casts.
- The focused `tools/api_generator/tests/compiler.php` check passed using `build/clang/native-layout/facts.json` and `context.json`. These checks establish generator output equivalence for the tested catalogs. They do not execute the generated native casts.

## Dependency boundaries

`renderCompiler` resolves provider metadata on a private copy and validates the ordinary scalar, conversion, operator and promotion plans before deriving Integer permissions. It retains the scalar registry for transport filtering while constructing function signatures. Transport-only types and optional module publications have separate entry points. The registry combines the SDK roles, collection transport, runtime adapters and compiler services. Type declarations, lookup, source permission and native copy evidence remain separate.

`prepareRuntime` resolves the selected specializations before finalizing dependencies. The configure-time header inventory predicts files, while the final provider graph checks dependencies and the assembler checks the emitted set. A header in the inventory alone grants no compiler capability. Names of C++ namespace members, const-reference arguments and JSON operation groups remain provider conventions. The PHS mirror has its own reduced descriptor surface.

## [families.php](../../tools/api_generator/php/families.php)

26 named functions and 9 anonymous functions.

| Line | Function | Class | Responsibility and finding |
| ---: | --- | --- | --- |
| 17 | `collectionTraversalPlan` | A P | Defines a live borrowed traversal with limit and next operations that reload the wrapper after mutation. |
| 23 | `checkHeader` | P | Rejects header collisions across scalar, native, structural and library providers. |
| 45 | `familyMetadata` | M | Distinguishes disabled publication from requested but absent family metadata. |
| 53 | `prepareRuntime` | M P | Orders preparation by dependency, resolves cross-family links before publication, then derives copy and native storage evidence independently. |
| 133 | `structuralEncoderInputs` | C A | Limits structural writer inputs to supported leaves and distinguishes numeric values from borrowed managed inputs. |
| 153 | `privateValueTransfer` | C | Grants private transfer only for the reviewed nonthrowing policy. |
| 160 | `coreExceptionBinding` | P A | Validates the required exception provider, symbols and native contract. |
| 174 | `prepareString` | M C P A | Validates byte storage, indexing, search, replacement, adapter argument order, PHP references and optional view dependencies. |
| 519 | `mtJoinResultRecipe` | P | Reads the selected empty and append recipe for a join result. |
| 528 | `mtJoinResultBinding` | C A | Checks the actual join element and append signature before publishing that recipe. |
| 537 | `vectorConcreteRecipe` | P | Selects the supported shared-buffer recipe for a prepared vector. |
| 543 | `collectionFillBorrows` | A | Checks the resize fill signature and distinguishes a borrowed fill from a value. |
| 556 | `listInitializationPlan` | M A | Separates ordered read-only and consuming factories and validates inline and stack limits. |
| 572 | `prepareVectors` | M C P A | Checks index width, capacity, equality, live traversal and casts. Records both source and target elements and partial-construction failure policy. |
| 724 | `carrierPayload` | C P | Resolves only published scalar, vector, text or boxed payloads. |
| 740 | `prepareCarriers` | M C I P | Checks initial state, extraction, coalescing, error identity, sentinel states, payload placement and dependencies. |
| 846 | `hashConcreteRecipe` | P | Restricts concrete hash storage to the supported ordered Swiss recipe. |
| 851 | `hashInputFactoryArguments` | A | Pairs key and value transport for consuming and read-only input factories. |
| 861 | `hashConcreteArguments` | C A | Validates the key protocol and append arguments required by a concrete hash. |
| 871 | `prepareHashes` | M C P A | Checks key effects, guarded initialization, aliases, nullable lookup, integer append and key-based traversal. |
| 969 | `prepareDatetime` | M P A | Checks calendar operation arity, provider placement, units and header claims. |
| 1043 | `prepareOwnership` | M C A | Checks constructors, unique copy deletion, weak dependencies, const additions and ownership type collisions. |
| 1157 | `stringAdapterConstReferenceMask` | A | Maps supported adapter inputs to const-reference positions, including nullable and vector inputs. |
| 1165 | `stringAdapterOrder` | S A | Applies the requested PHP argument permutation for split and join adapters. |
| 1173 | `prepareCopyable` | C | Publishes reviewed builder, field and retained-handle copy support separately from storage. |
| 1196 | `prepareNativeStorage` | M I A | Validates size, alignment, fallback and default effects. Rejects incomplete or duplicate profiles and projects the active subset. |

## [compiler_plans.php](../../tools/api_generator/php/compiler_plans.php)

20 named functions and 0 anonymous functions.

| Line | Function | Class | Responsibility and finding |
| ---: | --- | --- | --- |
| 6 | `decimalPowerOfTwo` | I | Builds exact power-of-two bounds in decimal without overflowing host integers. |
| 22 | `decimalPredecessor` | I | Computes an exact predecessor for published upper bounds. |
| 34 | `compilerTypeBinding` | P A | Checks canonical type identity and resolves header, symbol and requested extraction. |
| 48 | `compilerTypePlan` | M C I P | Checks scalar owners, aliases, bounds, literal and constant permissions, value storage and host floating assumptions. |
| 204 | `compilerOutputBinding` | P A | Verifies the writer binding against its declared operand and strategy. |
| 216 | `compilerOutputPlan` | C P | Resolves the enabled integer, byte and string writers with a consistent header. |
| 235 | `compilerFromStringPlan` | S C | Checks the signed decimal parser, flavor grants and bounds. |
| 259 | `compilerConversionKind` | M | Classifies a conversion independently of its admission. |
| 266 | `compilerCheckedConversionBindings` | P A | Indexes prepared checked helper bindings by source and destination. |
| 291 | `compilerConversionPlan` | M C I | Validates distinct pairs, contexts, widths, precision, checked helpers, explicit formatting and promotion permissions. |
| 354 | `compilerConditionPlan` | C | Validates truth strategies for supported scalar and text operands. |
| 373 | `compilerArithmeticBinding` | P A | Checks arithmetic helper operands, result, strategy and count transport. |
| 386 | `validateCompilerLoweringSafety` | M C | Restricts reordering to declared safe strategies, including native unary plus. |
| 405 | `compilerComparisonStrategy` | C I | Distinguishes direct and byte comparisons with supported operand domains. |
| 426 | `compilerComparisonPlan` | M C | Validates ordinary comparison rows separately from strict identity. |
| 440 | `compilerBinaryPlan` | M C A | Checks arithmetic, concatenation flavors, checked division, shifts, powers, three-way order and strict peers before classification. |
| 568 | `compilerUpdatePlan` | C | Validates numeric increment and decrement grants separately from arithmetic. |
| 584 | `compilerUnaryPlan` | C | Restricts signs to numeric operands and bitwise complement to integers. |
| 600 | `compilerPromotionPlan` | C | Checks distinct pair and operator grants, execution and result types, compound subsets and write-back conversion. |
| 650 | `compilerPromotionConversion` | C | Accepts identity or an explicitly admitted promotion conversion. |

## [render_compiler.php](../../tools/api_generator/php/render_compiler.php)

27 named functions and 40 anonymous functions.

| Line | Function | Class | Responsibility and finding |
| ---: | --- | --- | --- |
| 16 | `compilerSubsetResult` | C | Retains the source or specializes the declared subset family with associated iteration types. |
| 31 | `compilerSegmentBindings` | C P | Binds segment read and write operations independently with the associated key. |
| 56 | `compilerCollectionBuilders` | C A | Separates subset and map builders and chooses the prepared keyed or append insertion. |
| 77 | `compilerIndexedRead` | C A | Preserves checked positional copying and the keyed miss policy. |
| 103 | `compilerCollectionMethods` | C A | Checks canonical signatures, mutation, adapters, reference masks and arity. |
| 146 | `compilerIndexedStoreInterfaces` | C | Exposes nested and conditional slot capabilities separately from insertion. |
| 161 | `compilerIndexedStore` | C A | Checks exact key and value overloads, missing-key semantics and optional stable member. |
| 188 | `compilerCheckedSlot` | A | Selects the declared checked slot template. |
| 194 | `compilerEntryPresence` | C | Validates and interns the entry presence protocol. |
| 208 | `compilerWritableIteration` | C A | Emits a marker for the supported dense or keyed writable cursor. |
| 223 | `compilerCardinalityMethods` | C | Checks zero-argument read-only size and emptiness methods. |
| 249 | `compilerAppendValue` | C | Selects only the approved append overload. |
| 255 | `compilerPhpAdmission` | S C | Projects PHP labels, exact inputs, writable positions and valid arity prefixes. |
| 276 | `compilerDefaultResetInterface` | C | Requires the explicit default reset grant. |
| 281 | `renderCompiler` | M C P A | Combines validated plans, active providers, generated roles and optional transport. See the dependency notes below. |
| 1155 | `compilerEntryBinding` | A | Verifies checked conversion of the entry result to native int. |
| 1171 | `compilerLiteralMethods` | S C | Emits permitted boolean and null literal methods. |
| 1209 | `compilerLiteralFamilies` | S M | Checks uniqueness of keyword and structural literal families. |
| 1247 | `compilerPrivateCopyEffect` | C | Requires copy evidence from every participating component. |
| 1261 | `compilerCollectionDeclarations` | C | Emits collection declaration permissions from prepared grants. |
| 1269 | `compilerDeclarations` | C | Generates declaration permissions for admitted scalar and value types. |
| 1285 | `compilerOutput` | P A | Emits writer argument transport and the resolved provider header. |
| 1316 | `compilerConversions` | C I A | Groups conversion contexts and emits checked helpers, truncation bounds, formatter and parser paths. |
| 1497 | `compilerConditions` | C I | Renders the selected zero and text truth tests. |
| 1532 | `compilerBinary` | C I A | Renders ordinary and compound permissions, operand snapshots, checked calls and result restoration. Signed word execution now reuses the Integer strategy. |
| 1744 | `compilerUpdates` | C | Emits only published update permissions. |
| 1756 | `compilerUnary` | C | Emits only published unary permissions. |

## [render_compiler_carriers.php](../../tools/api_generator/php/render_compiler_carriers.php)

3 named functions and 1 anonymous function.

| Line | Function | Class | Responsibility and finding |
| ---: | --- | --- | --- |
| 6 | `compilerCarrierTypes` | C I P | Uses published payloads, optional collection adapters and state-specific presence, write, extraction and coalescing grants. |
| 114 | `compilerPeerEquality` | C A | Keeps operand snapshots ordered while comparing payload, alternate state or null according to the requested relation. |
| 178 | `compilerMixedPeerBindings` | C | Derives mixed peers from strict identity or the actual promotion and Boolean result rows. |

## [render_compiler_phs.php](../../tools/api_generator/php/render_compiler_phs.php)

1 named function and 0 anonymous functions.

| Line | Function | Class | Responsibility and finding |
| ---: | --- | --- | --- |
| 6 | `renderCompilerPhs` | M P A | Builds the smaller mirror descriptor set from value-kind order, scalar bounds and published collection, carrier and reader providers. |

## [render_sequences.php](../../tools/api_generator/php/render_sequences.php)

9 named functions and 2 anonymous functions.

| Line | Function | Class | Responsibility and finding |
| ---: | --- | --- | --- |
| 4 | `lifecycle` | A | Pairs the native lifecycle declaration and definition templates. |
| 8 | `stringAdapterOverload` | S A | Forwards adapter operands or instantiates the selected result handling body. |
| 16 | `renderSequences` | P | Routes enabled families to provider groups and installs text adapters and the decimal parser where available. |
| 46 | `renderStringAdapters` | S A | Emits overloads, aliases, defaults, reference masks and argument order using the shared adapter plan. |
| 195 | `renderString` | I A P | Emits byte ownership, explicit conversions, lvalue-only views, input fences and provider declarations. |
| 265 | `renderStringOperations` | I A P | Selects byte implementations and emits shared search, comparison, replacement and trim support once per required symbol. |
| 480 | `renderVectors` | P A | Uses prepared traversal, bulk factories, fill transport and input fences. Casts now use the prepared element identity. |
| 596 | `renderCarriers` | P A | Places declarations by provider and emits cross-type comparisons after private definitions are complete. |
| 627 | `renderCarrier` | I A | Implements state-specific defaults, extraction, checked references, reset and error identity on native storage. |

## [submodules.php](../../tools/api_generator/php/submodules.php)

19 named functions and 5 anonymous functions.

| Line | Function | Class | Responsibility and finding |
| ---: | --- | --- | --- |
| 10 | `declarationGroups` | M P | Builds group requirements and scalar membership before optional family placement. |
| 55 | `typeExports` | M P | Validates unique declaration owners, public aliases and provider identities. |
| 84 | `publishTypeExports` | P | Adds concrete identities from selected specializations with any declared placement overrides. |
| 95 | `typeExport` | P | Requires the canonical export lookup to succeed. |
| 104 | `nativeStringAbi` | I A | Validates inline capacity, dimensions, lifecycle and drop symbol before computing a stable ABI fingerprint. |
| 124 | `submodulePlan` | M P | Checks catalog paths, ownership, required exports, independent scalar providers and the native string profile. |
| 184 | `providerClosures` | P | Computes transitive dependencies with cycle and missing-node detection. |
| 208 | `exportProviders` | P | Returns distinct sorted providers for a signature. |
| 217 | `requireExportDependencies` | P | Checks that each required export is local or reachable. |
| 226 | `providerHeader` | P | Resolves a header from a validated provider identity. |
| 232 | `compilerProviderMetadata` | M P | Resolves type and declaration bindings on a private copy and rejects competing header owners. |
| 280 | `stringAdapterHeader` | P | Separates text adapters from adapters requiring vector declarations. |
| 288 | `needsStructuralEncoder` | P | Enables the structural encoder for explicit requests or selected JSON encoding operations. |
| 294 | `needsStructuralDecoder` | P | Enables the structural decoder for explicit requests or JSON decode. |
| 301 | `generalTransforms` | M C | Validates transform domains, selectors and permitted operations. |
| 318 | `publishedTransforms` | C P | Intersects requested helpers with active providers and their general collection forms. |
| 335 | `publicationProviderHeaders` | P | Previews managed headers from configured demand including module, adapter and error support. |
| 499 | `finalizePublicationProviders` | P | Adds signature dependencies, rechecks closures and rejects unpublished dependencies. |
| 545 | `assembleSubmodules` | P A | Checks rendered group equality against publication and emits deterministic headers without path collisions. |

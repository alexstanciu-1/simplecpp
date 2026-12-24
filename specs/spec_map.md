# Specification map

Doc Status: normative

See [runtime implementation and authority](authored_libraries.md#runtime-implementation-and-authority) for the source of each interface and [internal native C ABI declarations](native_abi.md) for SDK visibility, physical mappings and qualification.
Language contracts under this directory own source meaning. The [frontend contract](compiler_frontends.md) describes source flavors. The [registered expression provider contract](expression_providers.md) describes module-selected braced expressions. Read the contract for the operation being changed, including the [evaluation rules](expression_evaluation.md), [type-use modifiers](type_use_modifiers.md), [async calls](async_await.md) [collection traversal](collection_traversal.md) and [intrinsic buffer storage](buffer_storage.md).

[Carrier capability responsibilities](type_use_modifiers.md#carrier-capability-responsibilities) define owned, delegated, derived and restricted decisions. [Carrier composition](type_use_modifiers.md#carrier-composition) defines permitted wrapper shapes. [Source result use](carrier_slice.md#source-result-use) defines local use, state observation and implicit checked payload access.

The [runtime API summary](runtime_api_summary.md) and its family specifications, including the [filesystem](filesystem_module.md), [JSON](json_module.md), [regex](regex_module.md), [mysqli, UI and Webview](database_desktop_modules.md) and [Stream I/O, Process and curl](stream_process_curl_modules.md), and [FastCGI](fastcgi_module.md) modules, define the published native surfaces. The [compiler documentation](../compiler/README.md) explains preparation, lowering and implementation coverage. A source rule may have a smaller implemented surface in a particular frontend.

[Native selector writers](selector_writers.md) defines selector catalogs for JSON output and ORM row binding.

Normative documents define contracts in their stated scope. Supporting documents explain their use and implementation. Derived documents report generated information. Planning and historical documents record proposals and prior evidence. Active decisions supersede dated checkpoints where they explicitly revise the same behavior.

[Authored libraries](authored_libraries.md) defines module exports, [compiler knowledge and type descriptions](authored_libraries.md#compiler-knowledge-and-type-descriptions), the [canonical library interface](authored_libraries.md#canonical-library-interface), [generic publication](authored_libraries.md#generic-publication-strategies), [package integrity](authored_libraries.md#package-integrity-and-dependency-pins) and [foreign export boundaries](authored_libraries.md#export-boundaries-and-v02-scope). See also [generated runtime bindings](runtime_public_headers.md#generated-runtime-bindings) and [failure boundaries](native_abi.md#failure-boundaries).

The [developer command contract](developer_workflow.md) owns project selection, public builds, checking, execution and test commands.

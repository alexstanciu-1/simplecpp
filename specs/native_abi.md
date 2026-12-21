# Internal native C ABI declarations

Doc Status: normative

The SDK owns native metadata under runtime_next/metadata. A native declaration describes a link symbol, target C signature, typed source arguments and result, physical projections and effects. The compiler validates declarations before use. Native declarations and compiler service roles are private. Selecting a package, choosing a namespace or module name, copying a manifest, importing an alias or qualifying a name never grants access. Only SDK-authorized runtime source units can bind internal native operations. Application code sees ordinary safe library declarations. Ordinary functions outside the reserved namespace retain their existing meaning. Raw pointers are never application values.

Allocation and release belong to the same provider. A compiler service has no callable source spelling. An allocation must respect requested size, alignment and the provider's failure and release rules. The first provider can be fixed. Generic provider selection and a public unsafe language are out of scope.

The initial source boundary covers fixed C signatures with integer scalars, call-borrowed bytes, opaque handles and pointers to target-qualified records. A source operand can supply multiple physical arguments. Evaluate it exactly once in ordinary source order. Keep the captured value live through the call and release it on all exits. Byte lengths exclude any extra terminator and include embedded zeros. A C string requiring a terminator must have a proven terminator and an explicit embedded-zero policy. Do not retain call-borrowed bytes. Reject unsupported conversions and unqualified signatures before emission. Use existing checked conversions where required.

A native record can expose only selected fields. Its storage still uses the complete target size and alignment. Validate these, member offsets, member types and constants against the selected headers. Respect the published initialization, write and lifetime policy. Unlisted fields are inaccessible. A native pointer does not grant dereference, retention, copying or destruction permissions. Initial mappings exclude arbitrary pointer arithmetic, bitfields, variadic calls and by-value aggregate ABI classification.

Preparation resolves visibility, signature, permissions and projections. Lowering consumes prepared facts. Both emitters use the same physical arguments and symbol. A direct C call must agree with the qualified target ABI. A custom provider supplies its own implementation behind a validated declaration. No runtime JSON interpretation or dynamic symbol lookup is required. Native link dependencies follow the selected SDK package. A change to a declaration, its qualification or the selected provider must invalidate dependent compilation or linking as appropriate.

These rules add no application syntax. Authored library export, binary interface import and generic export remain separate work.

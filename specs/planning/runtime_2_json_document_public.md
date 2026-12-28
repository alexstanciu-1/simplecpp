# Runtime 2 installed JSON documents and nodes

Doc Status: planning

The [document and node contract](../json_module.md#document-and-node-publication)
is available under normal `runtime::json` selection when the staged SDK has
both the scalar JSON archive and the document companion. Run
`php8.5 publish_json_document.php` in the stage after `publish_json.php`.
The companion keeps the earlier scalar and boxed JSON generations independent.

The provider reuses the authored UTF-8, number, string and structural
reader. Lowering lays out a document as one retained owner pointer and a
node as the same owner pointer plus an inline signed 64-bit index. Access
moves or retains the existing arena, without a separate node allocation.
A failed parse replaces the nullable diagnostic with the syntax category,
offset and detail and returns the checked exception. A successful parse
clears the diagnostic. Only the two installed parse exports take the
writable diagnostic carrier. The carrier keeps two canonical string
fields and an integer offset. The ordinary interface admits the exact
field order and indexed owner shape.

The [two-unit witness](../../runtime_2/qualification/json_document/check_public.py)
matched the native preview and passed through detached installed Debug
and Release builds. It covers retained nodes after the producing document
goes out of scope, source key order, exact number token spelling, signed
integer limits, embedded NUL, checked node access, duplicate names after
escape decoding, malformed UTF-8, depth limits and diagnostic reset.
Failed extraction preserves the prior document. The application links
only the scalar and document archives and libc. Corrupting the document
archive rejects a warm build, and the same bytes restore it.

The allocation fixture instruments the emitted application and document
provider with ASan, LSan and UBSan. All 114 injected failures retired every
allocation. The 68 denials reached during the replacement preserved the
prior document through `finally`.

| Artifact | SHA-256 |
| --- | --- |
| Document publication | `b70c781ae42382ddfda5b82a3483a26fc1f2d28794b95350e725324ca284fade` |
| Document archive | `42c3a4943c1a2c607def9a2a40fa8762f2ce6967ed0d85a0f81d474dad234f2c` |
| Scalar JSON publication | `e599b98cc82cd46ac10cecdc6d448e0f267b5860593f43edd6aa5f5be01c214c` |

The [standalone pull reader](runtime_2_json_pull_reader.md) also has an
installed witness. Generated record decoding from a started cursor, shared
structural traversal, and the typed document consumer matrix, including
nominal casts and generic element providers, remain open.

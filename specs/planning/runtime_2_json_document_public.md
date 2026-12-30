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

## Shared structural traversal

The document builder now consumes the authored pull reader's selected
values and publishes an arena only after the root completes. A private
cursor diagnostic supplies the category, byte offset and detail without
interpreting the exception message. The cursor derives paths from
retained frame positions only when formatting a failure. The earlier
document and reader generations still execute the detached combined
fixture through the current installed compiler.

The relocated document allocation fixture issued 128 requests, up from
114 at the earlier pin. All 128 injected failures retired every
allocation. The 76 denials during replacement preserved the prior
document through `finally`. The detail output is published after the
cursor's checked error is complete, so allocation denial during error
construction leaves the cleared diagnostic empty. The later performance
review will compare this implementation on the frozen candidate.

| Artifact | SHA-256 |
| --- | --- |
| Shared-traversal document publication | `56b7e9603ce29a5e94a9059c69cc38f63217dd0cb7bc80f7531046f826b7900b` |
| Shared-traversal document archive | `ea3e511bcc707f0cffc63c99037cfefd773cbd195a304954c6945cd7cd2fe067` |

The installed cursor also supports generated decoding of flat scalar and
vector data structs. The remaining typed document consumer matrix
includes nominal casts and generic element providers.

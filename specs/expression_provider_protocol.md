# Compiler expression provider protocol v1

Doc Status: normative

## Register and launch

The application entry module selects the introducer and the provider ID. List schema, mapping and other auxiliary files used to generate code under `inputs`. Paths there are relative to the application module. The compiler also tracks the selected executable and application sources.

```json
{"expression_providers":{"query":{"provider":"openm3.orm","inputs":["model/schema.json"]}}}
```

The build host installs the provider by supplying the following JSON object in `SCPP_EXPRESSION_PROVIDERS`. The command is an absolute executable path, invoked directly with the application module root as its working directory. An installed PHP provider script may still use the original string-valued registration.

```json
{"openm3.orm":{"executable":"/absolute/path/openm3-query-provider"}}
```

Read UTF-8 JSON lines from stdin and write one UTF-8 JSON line to stdout per request. Flush each reply. Send logs to stderr. Requests and replies are ordered, numbered from 1, and carry integer `version: 1`. Every response echoes the same integer version and ID. EOF on stdin ends the session. The compiler allows 60 seconds for the next ordered reply. The tool may retain source text and parsed query handles in memory for the session. Process handles are distinct from persistent site identities.

## Messages

The following example uses the complete source `return query { Invoices.{Id WHERE Id=$id} };`. Offsets are **zero-based bytes in the original UTF-8 source**. They also apply when the source has comments, CRLF or multibyte characters.

### source

```json
{"version":1,"id":1,"op":"source","source":"billing/main.phs","flavor":"php","text":"return query { Invoices.{Id WHERE Id=$id} };"}
{"version":1,"id":1}
```

Store the text by logical source path. Supported host flavors are `php` and `js`. The compiler uploads a file before its first parse request in this session.

### parse

```json
{"version":1,"id":2,"op":"parse","source":"billing/main.phs","opening":13}
{"version":1,"id":2,"handle":"invoice-0","end":43,"captures":[37],"root_type":"App","result_property":"Invoices"}
```

The provider owns the grammar starting at the outer opening brace. Return the exclusive byte offset immediately after its closing brace and the start offsets of captured locals in source order. PHP captures start at the dollar sign. JS captures start at the identifier. Return a string handle that your process can resolve later. The provider determines the fully qualified root model name in the global naming context (e.g. `Billing\\App` in JSON). The return type in v1 is a named model. For a single-root projection, return its property name. Use JSON null for the whole root. Supply this decision at parse time so the host can construct an ordinary field-access AST before inferring the types of expressions that consume the result.

### generate

```json
{"version":1,"id":3,"op":"generate","source":"billing/main.phs","owner":"findInvoices","site":"<opaque site id>","companion":"billing/main.phs#generated.phs","function":"<assigned function name>","handle":"invoice-0","body_flavor":"php","return_type":"App","result_property":"Invoices","parameters":[{"name":"arg0","type":"int64","capture":"id"}]}
{"version":1,"id":3,"body":"return orm_read_invoices($arg0);"}
```

Treat `site` as an opaque cross-build hint. It depends on logical source, enclosing function, provider, introducer and occurrence within the declaration. Source movement or inserting a sibling site may change it. Revalidate cached work when query semantics, signature, schema or generator change. The process-local `handle` links this request to a parsed query. The compiler chooses parameter names and types from the caller's resolved locals, including inferred locals. `capture` is the compiler's local name without the PHP variable sigil. Use the assigned parameter names and PHP-flavor syntax in the generated body. Types are the compiler's type spellings, including concrete integer width where applicable. A boolean capture has protocol type `bool_t`. The compiler writes `bool` for that parameter in the PHP companion declaration.

Return only the statements for the assigned function. The compiler creates the declaration, groups the functions for each authored file into the logical companion, checks the generated bodies in the application, and publishes native units and headers through the normal bundle. Return values must satisfy the assigned signature. Runtime helpers called by a body must be available to the project. OpenM3 owns query planning, binding to storage and database execution. Keep provider logs and caches outside discovered application inputs. The build rechecks its inputs before publication.

### diagnostic

```json
{"version":1,"id":2,"error":{"offset":25,"message":"Unknown invoice property"}}
```

Return an error instead of success fields. The optional byte offset refers to the source of the request. Without an offset the compiler reports the query site or opening brace. A failed parse, generation, type check or IPC exchange aborts the candidate build before native bundle publication.

## Compiler behavior

An unchanged disk build can reuse the complete bundle without starting the provider. Changed builds reuse a successful site's parse metadata when the logical source, flavor and file bytes match and the introducer, provider executable and declared provider inputs are unchanged. During ordinary host discovery the compiler checks the assigned destination, capture names and types, return type and projection against the saved generation request. A match reuses the generated function text without uploading the source or requesting a handle for that site. A signature change reparses just that site for a fresh process-local handle before generation. With the explicit file cache, a changed source invalidates that file’s sites; a changed provider executable or declared schema invalidates the sites of that registration. Providers must declare all external generation inputs and return deterministic metadata and bodies for the same inputs.

The disk compiler publishes handle-free records atomically with the successful bundle. The resident compiler retains records from its last successful publication. Failed candidates do not replace those records. Host discovery and ordinary checking of the companion still run on changed disk builds. During typed discovery the compiler publishes each assigned function signature as soon as its capture types are known. Later expressions can use its result in that pass. After discovery finishes, the compiler sends each executable provider its queued `generate` frames, reading ordered replies concurrently with writing further frames. Each site keeps its own request ID, source and diagnostics. A provider can continue reading one line and immediately writing one reply. Ordinary preparation checks the authored files and the assembled companion sources together. The retained frontend reuses unchanged companion ASTs. Identical emitted text keeps its artifact timestamp. Withdrawing the last site in a source withdraws its companion from the published bundle.

The [emulator](../compiler/examples/query_companion/emulator.py) and [native regression](../compiler/tests/query_companion.py) exercise the provider side and compiler side independently of an OpenM3 installation.

## Reusing blocks within an edited source

Executable providers use block-local reuse by default. An ordinary registration enables it:

```json
{"expression_providers":{"query":{"provider":"openm3.orm","inputs":["model/schema.json"]}}}
```

This is a compiler cache contract for protocol v1. The provider promises that a complete
self-delimiting braced expression has the same parse result for the same bytes,
source identity, flavor, executable and declared inputs. Capture positions are relative
to that expression. The generated body can also depend on its typed generation request.
A provider that inspects surrounding host text, or embeds absolute source offsets in
its generated body, must set `"site_cache":"file"`.

When the lexer reaches a registered introducer, the compiler compares the full
block's byte digest against the last successful publication for that logical file.
A match restores the exclusive end and capture offsets relative to the **current**
opening brace. The host resolves the actual locals in the current lexical scope.
Generation reuse requires the current destination, names, types, return type and
projection to match. A type change obtains a fresh process-local parse handle and
requests one new body. A syntax or preparation failure leaves the successful cache
available for recovery. Changing the executable or a declared provider input
invalidates both parse and generation records.

Block mode assigns distinct function identities to repeated identical blocks by
occurrence within the containing declaration and introducer. Inserting a different
block between them preserves both destinations. Changing the bytes inside a block
changes its identity and can rebuild both the caller and companion objects.
Switching cache modes starts with a cold provider cache.

## Native object reuse

An executable expression provider can select `"native_units": "site"` in its
module manifest entry. Each site then has its own generated source and native
object, keyed by the existing function identity. The protocol's logical
companion and assigned function names stay the same. The default `"file"`
groups each host file's generated functions together. With the explicit file cache, editing one query invalidates that host's saved syntax
and generation requests. Block-local reuse works with either native layout.
Ninja can still reuse unchanged emitted units. The [dev002 comparison](../experiments/query_companions/README.md)
measures these two effects separately.

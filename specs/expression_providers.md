# Registered expression providers

Doc Status: normative

A project can give an installed compiler extension control over a braced expression in PHP and JS sources. The entry module opts in through its module.json.

```json
{
    "expression_providers": {
        "query": {"provider": "example.invoice", "inputs": ["schema.version"]}
    }
}
```

The build host supplies a JSON object in `SCPP_EXPRESSION_PROVIDERS` mapping each installed provider ID to an absolute PHP script path. These scripts execute with compiler process privileges. Each evaluation of a script must return an instance of `scpp\compiler\expression_provider`. Use a reloadable entry script for long-lived compiler sessions. The optional module-relative `inputs` list declares additional files whose contents affect the plan.

For a native executable registration and compiler-generated functions, see the [pipe and JSON-lines protocol](expression_provider_protocol.md). The following lifecycle describes the PHP script adapter.

## Expression lifetime

1. A registered identifier followed by a brace in expression position starts a block. Host comments may separate the identifier and brace. Other uses of the same identifier follow the ordinary host grammar.
2. The compiler calls `parse(source, opening_brace)` with the original file and a byte offset. The extension parses its own nesting, strings and comments and returns a `provider_syntax` with the exclusive end offset just after the closing brace, and ordered byte offsets for simple local captures. A provider with additional parse facts declares a subclass with typed fields and checks its subtype in `bind()`. Diagnostics use offsets in the original file.
3. During semantic preparation, `bind(syntax, scope, site)` resolves model facts and returns the fully qualified name of a source-declared factory. This symbol identifies the prepared plan. The factory declaration supplies its parameter and result types. Distinct plans with distinct behavior must resolve to distinct factories. The application or its generator supplies those declarations before compilation.
4. Captures become ordinary value arguments in source order. The compiler checks local availability and call compatibility. Lowering emits the usual typed call. The constructed value can be stored, returned or passed to the ORM. Database execution is a consumer operation.

The compiler includes the selected provider scripts, declared input files and entry module sources in the project build identity. Changes to these inputs cause preparation to run again. Programs without a registration use the normal tokenizer.

## Invoice example

```php
function lookup(int $id): BoundInvoiceNumber {
    return query { Invoices.{Number WHERE Id=$id} };
}
```

The [example provider](../compiler/examples/query_provider/invoice_provider.php) verifies that Invoice.Number is a string and Invoice.Id is an integer. It selects the source factory `bind_invoice_Number_by_id(int)`. PHP captures `$id` and JS captures `id`. Run the sample from the repository root with a configured build.

```sh
export SCPP_EXPRESSION_PROVIDERS="{\"example.invoice\":\"$PWD/compiler/examples/query_provider/invoice_provider.php\"}"
php compiler/main.php project compiler/examples/query_provider build/clang/native-layout/facts.json /tmp/invoice-query
```

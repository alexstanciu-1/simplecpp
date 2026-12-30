# Runtime 2 associative mysqli row fetch

Doc Status: planning

An explicitly selected materialized v5 SDK adds
`db_fetch_assoc(mysqli_result): dynamic` and PHP
`mysqli_result::fetch_assoc()` through the ordinary mysqli publisher. Both
use the retained snapshot and position shared with `fetch_row`. The boxed
row owns its keys and values. Exhaustion returns boxed null.

The direct result snapshot copies name bytes using Connector/C's
`MYSQL_FIELD::name_length`. Prepared results use the same counted name
accessor. The mysqli publisher's private insertion binding passes the raw
canonical string to the existing checked boxed table setter. The text-key
allocation, row growth, retained value and duplicate replacement follow the
ordinary boxed owner rules. Existing box and owner layouts and the canonical
materialized v5 ABI suffice. Source bracket normalization follows its usual
rules. In the native and installed probes, the raw string key `"0"` is visible
through iteration while both normal `row[0]` and `row["0"]` return boxed null.
Repeated names keep the position of the first column and the value of the
last matching column.

## Focused WSL evidence

Base `568854510fa075aef86afe31185b2c75186a187b`. The associative package
`7f973ca18f1db76f60198b3604f3296d223a6a4d6584586c69fae96975915681` selects archive
`bbee7060d3b1997898d522f9c416ccd501a9b4dcfdeb36c28c59fc22d567a357` and the existing
materialized v5 value ABI and collections pin. The
[qualifier](../../../runtime_2/qualification/mysqli/boxed_assoc/check.py)
compares native preview to installed and detached Debug and Release over a
private MariaDB Unix socket. It covers numeric-looking names `0`, `01` and
`4294967295`, duplicate names, counted binary and NULL cells, shared position
across packed and associative calls, statement reexecution and close.

Denials on allocations 1, 4 and 5 preserve the prior destination, advance
one row through either alias and release every successful allocation in the
counted scope. The native and installed runs both print `prior|38`. Their
allocation diagnostics are `std::bad_alloc` and `allocation_failed`
respectively. The detached application reads a raw key through an earlier
v5 reader archive at
`9e695fb8b0c74bf4a93acb67a70378c23670e282edb72658b7fa7e4d17573d6d`.
Application links use the selected authored archives and the installed LLVM
pipeline with Connector/C and libc.

The previous packed generation
`e10760ddc8cd7699b156fdecea7872b893ed7387aed4a56771bb30a2b04ad153` runs its
packed fixture. The earlier typed v5 generation
`67a91c09a7c2a96d8cd44cf991caf13983e8aff86b442b34fc3e3c10083cdbca` and current
stock generation
`1b81dfca4db0a9f86f28f9c7b660605ab5e0dd6b7eddf22088ae809aebee1fb9`
run the typed prepared witness. Each earlier selection gates associative
fetch. Re-selecting the qualified package recovers the warm application.

## Joined packed-history SDK

The joined raw-key insertion supplies the current boxed setter's explicit
append flag. The first integration build omitted this argument and crashed
when copying a column name. The corrected installed and detached builds
pass in Debug and Release, including all three allocation denials. The
qualifier verifies the exact catalog-selected `fields` archives alongside
its explicit link inputs.

The joined associative publication is
`3ffbf802095887610913b78e2a012058ca61819f88dc54f58da8c4926bfe0a38`
with archive
`c4bdbf1d7daf1e534a0bdb068704c41fc1038a12d603889c244a6707d66fe8b6`.
The same SDK replayed the packed predecessor
`6c4f85611991526b557cea428f021f26b9bb1797a654183efc02fdb0feb76e59`
and the typed predecessor
`7f6855d7f43f505e11fff10302a5b29b4596ac2c39d1893c0667c3a77fb3656d`,
then restored the associative pin. The detached prior reader is
`d6da2cd98918ef573244a0328526df45f561e1ce2a0e57a8e2f10d9867105fec`.
The separate stock SDK ran the typed prepared witness and denied associative
fetch. Buffered snapshots now copy each column name once. The effect on
buffered-query cost remains unmeasured.

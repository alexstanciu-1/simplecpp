# Runtime 2 packed mysqli row fetch

Doc Status: planning

An explicitly selected materialized v5 SDK can publish
`db_fetch_row(mysqli_result): dynamic` and PHP `mysqli_result::fetch_row()`
through the ordinary mysqli activation. The archive uses the existing
readonly opaque result argument, direct boxed output and pinned nominal
record identities. It produces sequential integer keys in projection
order. SQL NULL is a value in the row, and exhaustion returns boxed null.

The opt-in query path copies Connector/C's buffered result into authored
cell storage while the query owns it. Prepared captures use the same owned
cell data with their existing exact double-bit values. The host classifier
uses signed integer parsing, a single unsigned byte for one-byte BIT, and
ambient `strtod` for decimal and text-protocol floating values. Other values
and conversion failures retain their counted bytes. This includes unsigned
overflow, multi-byte BIT, binary strings and empty text. Numeric classification
runs before query or prepared-result delivery. Floating values captured
through a prepared double slot retain their bits.

An alias claims the next row from the retained snapshot before allocating
the boxed row. Denied delivery therefore preserves the caller's prior value
and consumes the same row as preview. Each delivered row owns its contents
independently of alias fetches, prepared reexecution and close. The stock
query continues to retain its Connector/C result. The opt-in boxed provider
shares the typed cursor, statement and batch roles.

## Focused WSL evidence

Base `e0e20ceac8913f7738bd8b27e2eff6b73c7186e4`. The boxed package interface
`e10760ddc8cd7699b156fdecea7872b893ed7387aed4a56771bb30a2b04ad153` selects
archive `10681be1a7e479925d31f80de81d0697abe003180fc3f9a9510e1cd20f11a86d`,
collections `aec8fe32ecfcc8c1c80b48c1dc7e506c390c65cebb0f52eff281e69476a6a3bc`
and scalar ABI
`runtime_2-8f94d91841846e0ced8f5b9d975a754535918ea89d2042def370cc23d1144b36`.
The [qualifier](../../../runtime_2/qualification/mysqli/boxed_row/check.py)
compares native preview to installed Debug and Release over a disposable
MariaDB Unix socket. It also checks a detached archive consumer with only
Connector/C and libc as dynamic dependencies. The capture interposer
counts eight numeric parses before close in each full run. Denying the
first row allocation preserves `prior` and makes the alias read row 18 in
both preview and installed modes. Native reports `std::bad_alloc`; Runtime 2
reports `allocation_failed` through its existing error transport.

The previous matching-profile package at
`67a91c09a7c2a96d8cd44cf991caf13983e8aff86b442b34fc3e3c10083cdbca` and the
stock package at
`1d5e5e89304c22b638d8ba530aac21c76bcee09d93b09f4484cdecada625beab`
run the typed prepared snapshot witness and gate the boxed fetch. Re-selecting
the qualified package recovers the warm application after both an earlier
pin and a missing archive.

The existing typed cursor and bulk Connector/C fixtures also match their
native traces under both current SDKs.

The associative operation is separate. Preview inserts each column name
through its raw string-key setter, including numeric-looking aliases, and
uses last value for duplicate column names. That operation still needs
an exact named-key witness. Packed statement execution, mixed retained
slots and boxed cursor `next` remain separate slices.

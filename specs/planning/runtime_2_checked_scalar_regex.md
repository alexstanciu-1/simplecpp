# Runtime 2 checked and numbered regex qualification

Doc Status: planning

The Wide regex slice verifies `regex_test` as `result<bool>` and
`regex_find_span` as `result<int>` through a disposable installed launcher.
The project explicitly requests the installed regex module and selects the
general names. No default activation is involved. The next installed slice
adds both arities of the general `regex_match` as
`result_or_false<vector<string>>`.

The Simple C++ provider owns delimiter pairing, escape and modifier parsing,
offset validation and checked result publication. A hit commits the
exclusive end byte. A miss returns −1 and preserves it. A failure retains the
preview distinction between invalid pattern, invalid offset and engine
failure. The LLVM bridge uses the verified `pcre2_*_8` entry points with
explicit byte lengths, borrowed canonical strings and one PCRE2 match pair.
It releases the match data and compiled pattern on all their exit paths.
A zero PCRE2 return still counts as a hit when named or positional captures
exceed that output pair.

For `regex_match`, the bridge uses match data sized from the compiled pattern
and copies only the reported offset pairs. The authored provider normalizes
negative offsets, forms owned strings from the subject, and publishes the
managed vector. A miss remains distinct from false and from a successful
empty full match. An interior unset pair becomes an empty string. Trailing
unmatched groups are omitted according to the reported capture count.

The publisher checks the target C headers, modifier values, linked engine
version and match-pair behavior. The C probe runs only at installation time.
Ordinary module publication seals the authored and PCRE2-8 archives,
canonical value ABI and typed exports separately. The application links
the two archives without re-reading provider sources. The focused launcher
check verifies hit, miss, zero-length match, binary pattern and subject,
UTF failure, aliased offset and end, and recovery after an engine archive is
damaged. The same operations were checked independently against the existing
preview scalar implementation and managed types. The numbered fixture
agrees with the independent native preview `match_row` implementation on
these capture cases and byte offsets. The loader still accepts the earlier
two-export scalar package.

## Remaining preview rows

| Area | Remaining work |
| --- | --- |
| Capture returns | `regex_match_named`, `regex_match_all`, `regex_match_all_named` and `regex_match_all_pattern_order`. Preserve the false alternative, successful empty collection, participating empty capture and trailing unmatched distinction. |
| PHP capture delivery | `preg_match`, `preg_match_all` and the fixed-order helpers. Qualify numeric order, named aliases and duplicate names, row and column modes, nullable and offset cells, boxed output and clearing only according to the preview failure contract. |
| Quoting and capabilities | `regex_quote`, `preg_quote`, `regex_jit_available`, `preg_jit_available` and the pinned grapheme provider. |
| Collections | General and PHP split, grep and filter, including split offsets and the exact keyed, packed, boxed and scalar result forms. |
| Replacement | Text expansion, PHP collection and count overloads, and typed or boxed callback rows and callback tables. Preserve count and failure ordering. |

The source-flavor matrix and the composed Wide replay are separate gates.
See the [preview contract](../regex_module.md) for all return forms.

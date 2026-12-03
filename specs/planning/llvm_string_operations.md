# LLVM string operation inventory

Doc Status: planning

The default runtime publication selects the bindings below. The C++ backend consumes their resolved signatures, including flavor-specific aliases, optional arguments, overloads, and writable parameters. Use the same prepared contracts for LLVM. [Publication](../../runtime/metadata/publication.json) · [Runtime metadata](../../runtime/metadata/runtime.json)

## Language operations

- Decode string literals including empty, binary and UTF-8 bytes. Construct, copy, assign, self-assign, and destroy owning locals.
- Concatenate two values and append to an existing value, including aliases. Compare equality, strict equality and ordering with the prepared operand semantics.
- Read and write byte indexes, including bounds checks. Apply truthiness, explicit conversions, interpolation and ordered echo. Preserve embedded NUL on every path.

## Published library bindings

| Family | Canonical operations |
| --- | --- |
| Encoding and escaping | `htmlspecialchars`, `urlencode`, `rawurlencode`, `urldecode`, `rawurldecode`, `quoted_printable_encode`, `quoted_printable_decode`, `addslashes`, `stripslashes`, `bin2hex`, `hex2bin`, `str_rot13`, `ord`, `chr`, `string_byte_from_int` |
| Search and comparison | `str_starts_with`, `str_ends_with`, `str_contains`, `strpos`, `strrpos`, `stripos`, `strripos`, `substr_count`, `strstr`, `stristr`, `strrchr`, `strpbrk`, `strspn`, `strcspn`, `strcmp`, `strcasecmp`, `strncmp`, `strncasecmp`, `strnatcmp`, `strnatcasecmp`, `substr_compare` |
| Transformation and formatting | `str_increment`, `str_decrement`, `strtr`, `str_ireplace`, `chunk_split`, `wordwrap`, `ucwords`, `nl2br`, `strrev`, `chop`, `strtolower`, `strtoupper`, `ucfirst`, `lcfirst`, `str_repeat`, `trim`, `ltrim`, `rtrim`, `substr`, `substr_replace`, `number_format`, `str_replace_first`, `str_replace`, `str_pad`, `pad_start`, `pad_end` |
| Length, splitting and joining | `strlen`, `str_getcsv`, `explode`, `implode` |
| Byte, UTF-8 and hashing helpers | `content_sha256`, `hash_string`, `stable_hash_string_u64`, `string_byte_len`, `string_byte_at`, `string_byte_slice`, `string_byte_slice_equals`, `string_byte_find`, `string_utf8_is_valid`, `string_utf8_codepoint_count`, `string_utf8_codepoint_at`, `string_utf8_slice_codepoints` |
| `string_parts_builder` | `append_bool`, `append_int`, `append_string`, `byte_len`, `capacity`, `clear`, `count`, `create`, `reserve`, `to_string` |
| `text_builder` | `append_bool`, `append_int`, `append_string`, `byte_len`, `capacity_bytes`, `clear`, `create`, `reserve_bytes`, `take_string`, `to_string` |

PHP exposes `strchr` as an alias of `strstr`. The two directional padding operations are available through C++-flavor `pad_start` and `pad_end` and JS-flavor `padStart` and `padEnd`. Cross-family PHP string operations include `parse_str` (writes a mixed output) and `http_build_query` (serializes a boxed value, vector or hash). Stringable objects, nullable/result values, builders, and collection specializations may participate in formatting or as arguments/results. Source-level project and module admission still applies.

## Verification

The `compiler_llvm_string_library` test reads the active publication and checks its operation names against two source fixtures. It compiles each fixture to LLVM and C++, links both against the runtime archive, and compares stdout bytes, stderr and exit status. It covers both builders' reported capacities, an embedded NUL, by-reference replacement counts, false search results, hash/vector joins, and a checked conversion failure after a partial echo. It repeats a helper program with a changed initializer in one preparation session and checks that a subsequent whitespace edit preserves the IR timestamp.

The `compiler_llvm_entry` test also counts application object compilations and links with Ninja. An initializer edit in the library fixture prepares one body, renders one module, compiles one object and links once. An unchanged request does none of those steps. A whitespace edit prepares and renders, then reuses the object and executable.

Coverage is at the published operation-name level, with selected arities, argument types and spellings tested at runtime. The string-library checks use one entry source. Cross-file scalar calls have a separate fixture. User-defined Stringable methods and interpolation of application-defined object fields depend on future class lowering. The project reserves application method dispatch and the optional regex module, including regex replacement callbacks and grapheme helpers, for separate increments. A rejected helper edit retains the last published IR and the repaired resident result matches a fresh compilation.

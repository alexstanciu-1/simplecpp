# String interpolation

Doc Status: normative

## Active v0.2 flavors

| Flavor | Example | Literal markers |
| --- | --- | --- |
| PHP | `"Hi $name, count={$n}"` | `\$` is a literal dollar; single quotes preserve markers. |
| JS | `` `Hi ${name}, count=${n}` `` | Backticks activate interpolation. A backslash escapes a dollar or backtick. |
| C++ | `f"Hi {name}, count={n}"` | `{{` and `}}` insert literal braces. The prefix is adjacent to the opening quote. |

Ordinary JS and C++ quoted strings keep markers as text. The C++ flavor implements
the f-literal spelling in the Simple C++ frontend. Native builds consume ordinary
runtime string operations. C++ and JS insertions and PHP's unbraced `$name`
shorthand admit local and parameter names using the existing ASCII name characters.

In a PHP double-quoted string, unescaped `{$` starts a braced value expression.
Other opening braces remain text. The expression begins with a variable and uses
the ordinary PHP expression grammar and surrounding scope until the matching
`}`, including its usual rules for quoted strings and nested braces. For example,
`"total={$qty * $price}"` formats the product, and
`"name={$data['name'] ?? '(unknown)'}"` uses the ordinary keyed coalescing rule.
Ordinary type, visibility and receiver checks apply. The final value must support
interpolation formatting.

String, bool, byte/uint8, int/int64 and float/float64 insertions use the
[explicit scalar cast](compiler_scalars_v0_2.md#explicit-scalar-to-string-casts-in-v02).
PHP also formats published integer widths, both string builders, and class or
interface values implementing the core Stringable contract. Each insertion
captures its text before the next user formatter can modify its source.
PHP accepts `mixed` insertions using the explicit boxed-to-string cast.
For example, a boxed false formats as `false` in both a stored string and an
echoed string. Boxed null and containers raise `boxed_scalar_kind`.
PHP shorthand and braced insertions also admit a published `result<T>` with
implicit extraction for `T` equal to string, bool, int64, float64 or mixed. Read
the payload once and use its ordinary interpolation conversion. A stored
failure raises `carrier_no_value` before emitting any part of that interpolated
echo operand.
Other boxed types, statically null values, other carriers and collections
require separate handling by the caller.

The provider grant `literal_key_interpolation` admits a bare literal-string-key
insertion such as `"{$row['name']}"`. The receiver validates the key and the result must support formatting.
A missing entry in a typed hash raises its ordinary missing-key error.
A missing entry in a mixed row raises `boxed_missing_key`. A stored null
is present and fails during formatting with `boxed_scalar_kind`.
An enclosing `??` applies the normal keyed coalescing rule before formatting.
Each insertion is evaluated once in source order. When echoing an interpolated
operand, all its insertions must succeed before the first byte of that operand
is printed. Earlier, separate echo operands retain their usual effects.

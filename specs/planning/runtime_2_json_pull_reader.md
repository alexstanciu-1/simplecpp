# Runtime 2 installed JSON pull reader

Doc Status: planning

`php8.5 publish_json_document.php --pull-reader` adds the authored pull
reader companion to a stage with scalar JSON installed. The application's
ordinary `runtime::json` request selects it. The reader and document
companions can be installed independently.

One opaque owner pointer represents each reader handle. Copies share the
same authored cursor and frame stack. A successful start retains the counted
input and filename. Operations use the same UTF-8, numeric and quoted
string scanners as document parsing. Container entry, selected value
state, key membership, advancement, and failure are authored Simple C++.
A completed read publishes the owned scalar or checked error through
the ordinary tagged return. A grammar or protocol failure terminates
the shared cursor. A new read requires a fresh handle.

The [installed witness](../../runtime_2/qualification/json_reader/check.py)
runs the constructor and all fourteen methods from a relocated SDK. PHP,
C++, JS, and Python source calls verify the expected receiver spellings.
The same source passes native preview. Debug and Release match on aliased
advancement, exact number spelling, embedded NUL, uninitialized and failed
reads, rejection, UTF-8 validation before syntax, escaped duplicate keys,
and error byte position before and after the cursor becomes terminal.
The detached CLI fixture links the reader and scalar archives with libc.
A separate application uses the document and reader APIs together in both
build profiles.

The joined sanitizer replay instrumented the emitted reader and its
consumer. All 140 injected allocation failures left zero live blocks.

| Artifact | SHA-256 |
| --- | --- |
| Reader publication | `e3ba47f53b94ae3096cb80c9a874658095f46a69c73c13dfb23021baa4a8679d` |
| Reader archive | `311a478d9878d38df2cb5aa447c3ababed617cb8417e19b74ef5d635e83c9ec8` |
| Document publication | `b70c781ae42382ddfda5b82a3483a26fc1f2d28794b95350e725324ca284fade` |

The document and reader share lexical validation. Document traversal still
uses its own recursive walker. Consolidating the structural traversal and
attaching the installed cursor to generated `Record::decode(reader)` are
open, along with the frozen preview matrix.

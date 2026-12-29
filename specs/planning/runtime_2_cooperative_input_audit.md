# Runtime 2 cooperative by-value input audit

Doc Status: planning

The WSL audit used joined compiler pin
`55ebbb7445f7e78ce35e7b86252895a4d0d315db` and the installed cooperative
profile. The mixed and dynamic controls additionally used the explicitly
packed boxed profile. Native references used the installed preview C++
catalog `ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
and LLVM 1 catalog
`d49180b53847fa421af059c8258e143721850823b96cb21890d44a08e82a1924`.
Each positive reference in the table reached a real 1 ms host wait and
returned the observed value with exit 0. Sources, reference executables
and the exact installed diagnostics are under
`/tmp/scpp-r2-optional-authored-vector.cIBkzBEW/cooperative-weak-55e/`.

| Native-positive input witness | Native outcome | First installed gate at the audited pin |
| --- | --- | --- |
| `weak<Captured>` | Live snapshot observes 3. Dropping the last strong owner in a later argument destroys the payload before resume and yields 0. | Cooperative parameter whitelist |
| `byte` | Present 251 survives the wait. | Cooperative parameter whitelist |
| `?int16` with the numeric module selected | Present zero reaches the present branch and returns 9. | Cooperative parameter whitelist |
| String-backed nominal enum | The captured case maps to counted text `test`, producing 7. | Cooperative parameter whitelist |
| Inline record with one signed word field | Field value 31 survives the wait. | General async parameter admission |
| Payload enum with one active signed word field | Active case payload 31 survives the wait. | General async parameter admission |
| `vector<int>` | Captured vector has two elements. | General async parameter admission for the installed nominal vector |
| `hash<string,int>` | Captured hash has two elements. | General async parameter admission for the installed nominal hash |
| `mixed` | Captured boxed integer projects 31. | General async parameter admission under packed boxed selection |
| `dynamic` | Captured boxed integer projects 31. | General async parameter admission under packed boxed selection |

The nullable class handle control `?Item` returned 31 through a positive
wait in both previews and the joined installed cooperative SDK. The
nullable enum, `result<int>` parameter, and `buffer<int>` probes were
denied in both native references. These observations apply to the exact
witnesses. The previously checked managed inline record containing text
also reached a native lowering denial. The scalar inline record witness
above has an independently verified native result.

The weak input candidate moves the existing guarded caller snapshot into
a private pointer field after the frame is allocated. The caller's
ordinary snapshot acquired a weak count before later operand effects.
Transfer clears that staging slot. Frame input and relay-local cleanup
clear their slot before releasing the weak count. The payload's strong
count remains governed by the ordinary reference and lock operations.
A later operand throw and frame allocation denial therefore retire the
still-caller-owned stage. Host wait failure walks the existing suspended
chain and retires its initialized weak storage. The existing cooperative
header and archive serve all of these paths.

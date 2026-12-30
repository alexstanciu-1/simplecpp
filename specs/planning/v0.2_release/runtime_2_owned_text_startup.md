# Runtime 2 application-owned text startup

Doc Status: planning

On `e2f792270`, installed LLVM 2 rejected both modes of the original
H01 `owned_strings` fixture before linking. A two-source reducer using
one namespace global and a separate reader reached the same error.
The failing fixture preserved a counted NUL and non-ASCII bytes in a
27-byte initial string. Frozen Preview C++ and LLVM both observed the
same initial bytes through direct and helper reads. A retained string
copy survived a cross-source replacement. The 22-byte control worked
in all routes, and the 23-byte control failed during startup lowering
in both old installed modes. An unused long declaration also failed.

`41c90895857799da2e332651536000c1aec63ecf` composes the fix on published
`299851bb43f100f0c4755e377f49fe54d3471de4`. Each defining unit still owns
its stable global slots. The unit initializes short present literals
and null with static representation and provides a hidden tagged
initializer for each owned text slot. A long literal is constructed
with the admitted canonical text operations. Its initializer retires
the current acquisition if the append fails. The application entry arms
each guard after successful initialization and before source execution.
It retires current values in reverse activation order after lexical
cleanup. Managed static slots in the same unit share that sequence.
The single entry reporter receives the original tagged failure after
cleanup. The authored archive contract already excludes global
initialization.

The entry's retained startup shape tracks ordered storage identities
and types. Changing only literal bytes, including moving from 22
to 23 bytes, rebuilds only the defining unit. Adding or removing a
startup declaration re-emits entry and provider. Removing a whole
unused provider recompiles only entry among the remaining sources.
The independent reader is reused. Both retained build modes preserve
the executable and exact manifest on an invalid initializer, then
restore byte-identical fresh and retained artifacts.

The focused installed probes matched the original `owned_strings`
success and four failure outcomes in each mode. The mixed-static
probe also matched both frozen Preview backends on normal exit
and an escaping source error. Its destructor observes the mutated
earlier global after entry's finally. In the relinked allocation probe,
denying the second startup acquisition retires the first. Denying the
third retires the second and then the first. No source entry effect is
observed under any of the three denials. ASan and UBSan were enabled
for the injected path. The allocation observer confirms no live
allocations at shutdown, with LeakSanitizer disabled under the sandbox.
The ordinary launcher receipts select exact staged archives and report no
application C++ or fallback.

The combined H01 replay ran all 22 observations on the candidate
installed stage. There were zero failures. Four silent-success
fixtures in both modes retain the runner's baseline `empty-oracle`
classification, so the row remains `partial`. Both previously failing
`owned_strings` observations are now `observed`. The two stages
retain 342 compiler inputs at
`9f1bf2091ddbd919a16cf27d15ad86bddb70b9239febfd46f74af9dd1c778d18`
with their original catalogs.

```sh
python3 -B runtime_2/qualification/owned_text_startup/check.py "$WIDE" "$WORK/startup"
php8.5 runtime_2/qualification/owned_text_startup/retained.php "$WIDE" "$WORK/retained-debug" debug
php8.5 runtime_2/qualification/owned_text_startup/retained.php "$WIDE" "$WORK/retained-release" release
python3 -B runtime_2/qualification/support_replay.py "$WORK/h01" \
  --core "$CORE" --wide "$WIDE" --revision "$REVISION" --row H01
```

[Exact H01 replay](/tmp/scpp-r2-h01-owned-global.LLxX5cuB/final/h01/report.json)
· [Installed startup probes](/tmp/scpp-r2-h01-owned-global.LLxX5cuB/final/qualified)
· [Frozen native comparisons](/tmp/scpp-r2-h01-owned-global.LLxX5cuB)

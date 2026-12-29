# Detached generic record inline storage audit

Doc Status: planning

The [ordinary library contract](../../authored_libraries.md#shared-collection-record-profile)
specifies zero-inline compact fields for published generic records. The
[buffer contract](../../buffer_storage.md) separately supports inline
storage and allows a client-defined record with a complete physical
provider to be an Element. These can compose without making the
client record part of a library's declaration interface.

At exact joined `c603145db452eed79b271034fca167ef12386d8b`, the installed
Core launcher and both frozen Preview backends reported the following
outcomes. The native SDK hashes were
`ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
for C++ and
`d49180b53847fa421af059c8258e143721850823b96cb21890d44a08e82a1924`
for independent LLVM. Positive archive cases ran first with a source
dependency, then with only the package selected after removing the
provider source path.

| Witness | Matched outcome |
| --- | --- |
| Local `InlineBox<T>` with private `buffer<T,4>` and List and Appendable roles | `1\|73`. |
| Export of the same InlineBox | `Invalid storage policy: items` in publication and a source-library build. |
| Export with a fixed private `buffer<int,4>` sidecar and a zero-inline `buffer<T>` | `Invalid storage policy: numbers`. |
| Open `echo_inline<T>(T):T` using a local `buffer<T,4>` | Private function returns 73. Direct export and exported relay each report `Unsupported generic export`. An exported open function with a concrete `buffer<int,4>` local also rejects. |
| Ordinary concrete scalar export using a private record with inline int storage | Detached result 73 at installed interface `063d936a398fd1b3af8ebd8836359f7234d7831a6e36731dfe3016644e340e87`. |
| Detached `preserve<T>` with a caller record containing `buffer<int,4>` or heap-backed `buffer<string,4>` | Independent copy survives source mutation, including embedded NUL. Both clients use interface `5f47da304c2f65c0efbb7ba153e7dcf1a7ece99ce43a04f616bf5701e772bf4e`. |
| Published zero-inline Box with a caller Element containing `buffer<int,4>` or `buffer<?string,4>` | The copied payload survives clearing the caller's original buffer. Nullable text keeps absence and counted NUL bytes. Both clients use interface `570b7b9285c0129a9f1cea4b3e2aa7c98e387581a65e1d790b37b887d25ced01`. |

Installed detached Debug and Release passed the positive archive cases.
Selected provider archives appear in the compiler's link manifest, with
no application C++ or fallback. Re-pinning the existing generic v2
interface after adding `inline_buffer` and `inline_codec` was rejected
before link, preserving warm executable and manifest bytes and mtimes.
Selecting the original package recovered.

The existing [private Holder](../../../runtime_2/qualification/nullable_text_buffer/projected_record.phs)
is a genuine shared-body comparison. Its Runtime 2 read, store and relay
use `inline_layout0` and `inline_codec0`. The caller binds the compact
cell layout and codec for inline nullable text and a separate nullable
text descriptor for heap storage. Integer uses the direct layout with
no codec. The original observation passed on installed Runtime 2 and
frozen C++. The frozen LLVM client's unrelated string byte-length
operation was unavailable. Substituting direct counted-string output
for that observation matched all three backends, including the NUL.
The equivalent exported Holder with private fields failed at
`Invalid storage policy: items` on all three. No native-positive
publication denial was reproduced for this boundary.

## Optional future contract

A first feature could publish one fixed-element inline field alongside
an existing zero-inline binder field. Use a distinct versioned record
storage descriptor. Give it ordered field identity, exact scalar element
identity, inline count and counter width. Re-derive aligned size,
stride, offsets, tag and lifetime operations from the selected target
and verified child providers before linking. Keep archive identity and
ordered method places and physical demands verified. The current tagged
v4 reader must continue to reject the new field shape, and current
archives must retain their exact meaning.

An inline field over a binder or a local inline buffer in an open
export needs additional constraints. The abstract element size and
lifetime are not a physical slot. Public admission must prove how
all permitted Element bindings satisfy local owner extent, alignment,
temporary budget and checked scratch acquisition, or define the
explicitly bounded capability. A future interface that carries shared
inline demands must encode both layout and codec projections in
canonical order, tie each to its operand or field and binder, re-derive
them at use, and verify transitive forwarding. A caller binds the
trusted compact-text codec only for its verified nullable text
provider. The codec and physical layout pointers remain call-scoped.
The existing sealed compact text service receipt for concrete archive
consumers is independent of this proposed publication contract.

# Runtime 2 Webview implementation

Doc Status: planning

The published contract is [Webview](../../database_desktop_modules.md#webview).
The GTK and WebKit host boundary owns native widget construction, context and
content-manager creation, URI delivery and widget cleanup. The authored
provider will govern window aliases, view replacement, page mode, app
privileges, request tickets and event delivery. Website contexts begin
without a command handler or injected app script. Application pages will
require the reviewed app-only scheme, asset and navigation checks, and scoped
command transport before that mode is published.

## Isolated WSL evidence

The WebKitGTK and JavaScriptCore 4.1 packages were staged at Ubuntu version
`2.52.6-0ubuntu0.24.04.2` with their runtime dependencies. The website adapter
compiled as C17 with warnings treated as errors using the real WebKitGTK and
GTK headers and linked to their versioned system libraries. A disposable
mount namespace supplied the packaged WebKit helper path. No system packages
were installed and no renderer protections were changed.

In a private Xvfb display, two windows hosted views with distinct ephemeral
contexts and content managers. Creating a second view in an occupied window
failed. Dropping each view released its window slot and allowed another view
to attach. A loopback-only HTML fixture confirmed that the website view did
not expose the Simple C++ command bridge or the native message handler.

The authored Webview owner and events, app-owned pages and ordinary SDK
publication remain open. This isolated proof is a dependency and website host
check for the published module.

## Website owner and callback transport

The authored website owner retains its window, validates the requested URI and
stages a fresh view before retiring the previous one. Failure to acquire a
replacement leaves the previous view active. An alias observes closure, and
a delivered event retains the same authored owner. The host captures only
copied URI, message and event kind values from WebKit signals. The authored
code turns them into observations and retires each transport token with a
finally edge. Closing drains observed callbacks before detaching the widget.

A staged LLVM 2 application tested the owner in debug and release with a
deterministic toolkit substitute. It verified failed staging, alias close,
ordered observations from the old and new view, a retained delivered event,
and exact retirement of two views and four transport events. A separate real
WebKitGTK callback replay under Xvfb observed navigation started and finished
in order with the same loopback URL and continued to verify the absent website
command bridge. The replay waits for the title notification separately from
the finished signal because they can arrive in either order.

The pending integration must merge website observations with UI window events,
qualify one installed shared owner path and preserve the existing public
application-page and message contracts. The private website owner does not
publish those APIs.

## App-owned inline HTML

A real WebKitGTK fixture under Xvfb received an inline page's command and
verified the typed JSON reply. App-owned HTML uses a fresh ephemeral context,
fixed app origin and document policy. A loopback control saw no request when
app-owned HTML attempted to navigate to its ordinary website. JSON-GLib
retains the preview distinction between raw bridge messages and normalized
payloads when escaped text contains an embedded NUL.

The authored owner issues monotonic tickets, consumes each ticket on one
reply, clears pending tickets on navigation, replacement or close, and gates
evaluation on the current app page. A deterministic LLVM 2 debug and release
fixture checked retry after invalid JSON, success and error replies, duplicate
reply rejection, and invalidation on a transition to a website. It checked the
exact retirement of four page handles and eleven captured observations.

The real toolkit checks and authored-state checks are separate. UI event
handoff, app directory and asset serving, and installed publication are open.

## App directory assets

App directory mode pins the selected directory with an open descriptor and
checks for a regular `index.html` before replacing the current page. Asset
lookup resolves in-directory symlinks, then walks the canonical path from the
pinned descriptor and checks the final file type. Reopening refuses symlinks
at every component. Each successful request hands WebKit a descriptor-owned
stream. Inline HTML still has the same private origin without an asset root.

With real WebKitGTK under Xvfb, the directory fixture loaded `index.html`
and a script through an in-root symlink. Requests for the linked file outside
the root and a parent-relative path did not load it. An empty directory failed
before view attachment. The authored debug and release test substitute also
checked rejection of an invalid root followed by a successful folder page,
with the existing replacement and ticket checks. UI event handoff and
ordinary publication remain open.

## Combined LLVM 2 executable

A private GTK archive compiled both authored owners and their GTK and
WebKitGTK adapters. Its one proof export was exercised through the staged
launcher using the extracted Ubuntu libraries and a private display. The
private archive generation was
`5b75c585fefdca3450559fb3276572f45ff746ad6b1c492551ebdcd325a5274d`,
with archive
`ca5181923bee37a3cc89af9ada65d7ebc2260c77cca05fa3392c88be830cc300`.
The debug and release executables each linked one archive, the qualified
desktop libraries and ordinary startup, with no application C++ or fallback.

The executable received a real HTML command, sent a data-only JSON reply,
observed the renderer's follow-up command, and rejected a second reply to
the consumed ticket. It replaced the page with a directory app, received a
command from its loaded script, then loaded an ordinary loopback site.
Replacing either app page invalidated its outstanding ticket. The website
disallowed evaluation. View aliases observed close and a delivered event
retained its view across replacement. The fixture obtains events from the
private Webview owner and uses the GTK app to pump native work. The ordinary
shared application event queue and public publication remain open.

## Ordinary installed selection

`publish_ui.php --activate-webview` publishes a cumulative `runtime-ui`
generation and grants `runtime::webview`. Either `webview` alone or
`ui, webview` selects that generation once. The existing `--activate`
installs GTK-only UI independently. Dependencies pinned to the GTK-only
generation require rebuilding to use the cumulative generation.

The authored app queue orders toolkit events by a shared owner-thread
sequence. A delivered event retains its window and, when present, its view.
The installed two-unit fixture checks ready before an unrelated window
close, a real HTML command and success reply, error reply, trusted eval,
directory assets, navigation to a loopback website, reply ticket
invalidation and handle alias behavior across close.

The focused Linux x86-64 runs used GTK 3 and WebKitGTK 2.52.6 in a disposable
Xvfb display. Both selections passed detached Debug and Release builds
through the installed launcher. Each linked a single desktop archive with
no application C++ or fallback. The GTK-only fixture also replayed with
its unchanged preview application and linked GTK without WebKit.

| Selection | Publication | Archive SHA-256 |
| --- | --- | --- |
| UI only | `fb3297956ea9cf79cc748f9ed9aecc6cf952b2f8cc373062797d3f6ac4eae862` | `4792f52093be45743ae1896cb052982333cc7fdaf8cb8f0d00b2d45d79889d0b` |
| Webview, including UI | `1b766846f4f1468eb392cd2d98096e0d250d5c2dd490846545dca98520d09484` | `eeeeb5456f17f14618498604455b53763faaa19983585aab1c1ce57723c2600f` |

## Ready-event and close allocation rollback

The focused installed fixture finishes an inline WebKit page while its
`webview_ready` event is still queued. It then injects a single failure at
each application or provider allocation reached during `ui_app_next_event`
or `webview_close`. A failed delivery preserves the caller's previous
`window_close` event. Both operations preserve the queued ready event and
its view handle on failure. Close leaves the original view closed and
permits a replacement on the same window. Repeated close through aliases
retires each native view exactly once. The fixture also accounts for
outstanding allocations made by the executable and its authored archive.

The installed stage used publication
`917c325ae1334477b93e6185d9c97fe70c6efedf434584de52c53403909de5b1`
and archive
`3f4860e4243247384f4461f055bf202353222c8bdbfbbd04939fdfb5b8f7480d`.
Debug and Release each passed 12 delivery denials and 12 close denials.
Every run ended with zero tracked allocations.

Run on Linux with a disposable staged SDK that has Webview activated,
Clang, and a real GTK 3 and WebKitGTK display. The optional qualifier
checks the detached archive in Debug and Release.

```sh
xvfb-run -a python3 -B runtime_2/qualification/webview/check.py "$stage" "$work" --event-rollback
```

Wrong-thread final release and the frozen Wide replay remain open.

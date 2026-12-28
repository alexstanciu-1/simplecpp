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

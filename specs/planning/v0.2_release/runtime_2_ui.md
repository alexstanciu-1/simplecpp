# Runtime 2 GTK UI implementation

Doc Status: planning

The published UI contract is in [mysqli, UI and Webview](../../database_desktop_modules.md#ui).
The GTK adapter wraps native window operations, signals, the nonblocking main
context step and UI thread affinity. The authored provider will own handle
state, the application event queue and the managed window retained by a
delivered event. Retiring a window disconnects its GTK signal before native
destruction. The callback records native destruction order for subsequent
ordered delivery by the authored provider.

## Isolated WSL evidence

The adapter compiled as C17 with warnings treated as errors against Ubuntu's
GTK development headers for `3.24.41-4ubuntu1.3` and the installed GTK 3,
GObject and GLib libraries. Only the header dependencies were extracted into
an isolated directory. No system packages were installed.

A private Xvfb fixture verified failed initial display discovery followed by
successful retry, GTK ownership restricted to the initializing thread,
UTF-8 and embedded NUL checks, two real windows, close callback order and
idempotent close. The fixture dropped both widgets on the owner thread.
Authored queue ownership, wrong-thread final release through managed aliases,
ordinary SDK publication and all installed UI roles remain to be qualified.

# Runtime 2 GTK UI implementation

Doc Status: planning

The published UI contract is in [mysqli, UI and Webview](../../database_desktop_modules.md#ui).
The GTK adapter wraps native window operations, signals, the nonblocking main
context step and UI thread affinity. The authored provider owns handle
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
A private staged LLVM 2 application exercised the authored owner and queue
logic with a deterministic test substitute for the native calls. Debug and
release matched. It verified reverse enrollment versus observed close order,
closed aliases, duplicate-close suppression, prior window survival held by a
delivered event alone, and destruction when its last event alias is released.
Application exit retired a pending event and stopped future polling and window
creation through an alias. Each of three native window tokens was dropped once.

The queue preallocates each window's close event when creating the window.
Live window registrations and the window's link to its application are weak.
Delivery moves the preallocated event into the application queue and gives it
one strong window reference. Removing a delivered event detaches its queue
link. Exit clears queue and registration links iteratively. The current poll
scans registered windows to collect native callbacks in order. Window
registration size and the poll cost are part of the future performance replay.

The private phase left wrong-thread final release through managed aliases
and the ordinary public archive to later qualification.

## Private archive with real GTK windows

A private archive built the authored queue and GTK adapter together. Its
single scalar proof export exercised the internal UI roles through the
installed launcher. Both debug and release returned the expected failed
creation with no display. Under a private Xvfb display, both created and
closed two windows, reported the close events in order, and rejected showing
closed windows and opening a window after exit. The executable selected GTK,
GObject and GLib and contained no application C++ or fallback artifacts.

Private publication `dd617381926fa4ddf3c9223e749e3622482bf8758eea63d9e31c7bb608ed96f1`
uses archive `b37c80c5f796abaf8f528a65affe12e724810f8ba8d7398d8808b90109b4ac6a`.

## Ordinary staged UI publication

`publish_ui.php --activate` installs the twelve UI operations under the
ordinary general `runtime::ui` selection. The two nullable return roles and
the checked application and window constructors use lowering's existing
carrier layouts. The caller links its verified GTK archive and the qualified
GTK 3, GObject and GLib system libraries. A client with no UI dependency
links without GTK. The compiler denies direct access to private adapter calls.

The publication is `269de4c41a784cc0b4f1e8890fb49f7e6f82a80bd4c05ba963a723a762a5571b`,
with archive `c6c3f8bb9e90b658432bf1be6a99a14c56ffb77027798ee0b7588b00c15c2b17`.
The [installed gate](../../../runtime_2/qualification/ui/check.py) passed a
cross-source client and the unchanged preview window source in debug and
release using Xvfb with provider sources detached. The cross-source client
checks all twelve operations, the headless diagnostic, invalid-title rollback,
window retention by a delivered event, acceptance of preview nullable handle
operands, and exit through an alias. It also checks denial without the general
API, wrong optional record metadata and restoration of the valid archive.
## Managed final release

The ordinary installed guideposts are the authored GTK state and the
owner-thread contract. An installed source attempt to send a delivered
`ui_event` through a read segment is rejected with
`Segment requires isolated inline elements`. The focused host observer
takes the identified sole strong owner from an ordinary app at its cleanup
boundary and invokes the executable's emitted release on a joined POSIX
worker. This tests each of `ui_app`, `ui_window`, and `ui_event` with
the same detached GTK archive in Debug and Release. Each wrong-thread
release terminates with `SIGABRT` after consuming the last strong count,
with the remaining managed allocation bytes intact and before any
toolkit retirement.

The owner-thread controls destroy, disconnect, and unref the window once.
A delivered event retains its window after the original window local
expires. The same event is readable after final release of its app.
The focused stage used publication
`69ec6e32e590ee3aa175c0685daf7564d03a5d92ede400d2302c368e34ce192c`.

With GTK 3 and an active local display, run the focused qualifier against a
disposable staged SDK. It accepts a stage with UI already activated.

```sh
xvfb-run -a python3 -B runtime_2/qualification/ui/check.py "$stage" "$work" --final-release
```

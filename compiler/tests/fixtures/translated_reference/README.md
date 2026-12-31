# Translated compiler reference output

Doc Status: supporting

The fixtures were captured with the legacy C++ emitter at `75444e1a0` before
the translated tests switched to fixed references. The recovery output is
identical for PHP, C++, and JavaScript syntax. The call-target fixture contains
the two static specializations and the two lexical return statements.
The constructor fixture records the explicit, implicit, and repaired calls.
The blocking-wait fixture preserves both producer arguments. The runtime
descriptor fixtures preserve the builtin and application shadow call bodies,
which the test compiles and executes.

The translated vector renderer must publish `scpp_vector_Record.hpp` while a
prepared source demands it. The vector reference omits the obsolete destination
friend removed from the concrete recipe during the physical operations audit.
The fixed record and vector-support headers let
the native consumer compile against the renderer's copy. The production
application is built separately from the IR → C++ bundle for the same edits.

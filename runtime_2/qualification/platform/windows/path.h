#ifndef SCPP_PROBE_WINDOWS_PATH_H
#define SCPP_PROBE_WINDOWS_PATH_H

#include <windows.h>
#include <stdint.h>

// Borrow both buffers for the call. A zero capacity queries the required
// units including the terminator. Return zero or the original Win32 error.
DWORD win_path_in(const char *source, uint64_t bytes, WCHAR *out, uint64_t capacity, uint64_t *needed);
DWORD win_path_out(const WCHAR *source, uint64_t units, char *out, uint64_t capacity, uint64_t *needed);

#endif

#ifndef SCPP_EMBEDDED_SMOKE_H
#define SCPP_EMBEDDED_SMOKE_H

#include <stddef.h>
#include <stdint.h>

#ifdef __cplusplus
extern "C" {
#endif

typedef struct {
    uint32_t version;
    void *context;
    /* 0 is unattached, 1 is ready, and any other value is unavailable. */
    int32_t (*webview_host_ready)(void *context);
} scpp_embedded_smoke_host_v1;

/* The descriptor is borrowed for this call. On success, written is the number
   of JSON bytes excluding any terminator. On failure both outputs are preserved. */
int32_t scpp_embedded_smoke_v1(const scpp_embedded_smoke_host_v1 *host,
                             uint8_t *destination, size_t capacity, size_t *written);

#ifdef __cplusplus
}
#endif

#endif

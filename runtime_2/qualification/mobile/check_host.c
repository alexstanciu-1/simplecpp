#include "embedded_smoke.h"

#include <assert.h>
#include <stdio.h>
#include <string.h>

static int32_t check_host(void *context)
{
    return *(int32_t *)context;
}

int main(void)
{
    uint8_t bytes[256], original[256];
    const char *statuses[] = {"NeedsHost", "Available", "Unavailable"};
    int32_t readiness = 0;
    scpp_embedded_smoke_host_v1 host = {1, &readiness, check_host};
    size_t written = 91;
    memset(original, 0xA7, sizeof original);
    memcpy(bytes, original, sizeof bytes);
    assert(scpp_embedded_smoke_v1(NULL, bytes, sizeof bytes, &written) != 0);
    host.version = 2;
    assert(scpp_embedded_smoke_v1(&host, bytes, sizeof bytes, &written) != 0);
    host.version = 1;
    assert(scpp_embedded_smoke_v1(&host, NULL, sizeof bytes, &written) != 0);
    assert(scpp_embedded_smoke_v1(&host, bytes, sizeof bytes, NULL) != 0);
    assert(scpp_embedded_smoke_v1(&host, bytes, 10, &written) != 0);
    assert(written == 91 && memcmp(original, bytes, sizeof bytes) == 0);

    const unsigned cases[] = {0, 1, 0, 2, 2};
    for (unsigned index = 0; index < sizeof cases / sizeof *cases; index++) {
        readiness = (int32_t)cases[index];
        if (index == 4) host.webview_host_ready = NULL;
        assert(scpp_embedded_smoke_v1(&host, bytes, sizeof bytes, &written) == 0);
        char expected[256];
        const size_t length = (size_t)snprintf(expected, sizeof expected,
            "{\"platform_info\":{\"os\":\"Linux\",\"architecture\":\"X86_64\",\"os_version\":null},"
            "\"webview_status\":\"%s\",\"text_ok\":true,\"vector_ok\":true,"
            "\"checked_failure_preserved\":true,\"retry_ok\":true,\"cleaned\":1}", statuses[cases[index]]);
        assert(written == length && memcmp(expected, bytes, length) == 0);
        assert(bytes[length] == original[length]);
        printf("%.*s\n", (int)written, bytes);
        memcpy(bytes, original, sizeof bytes);
    }
}

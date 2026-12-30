#include "embedded_smoke.h"

extern int64_t scpp_embedded_authored_observe(int64_t os, int64_t architecture, int64_t readiness);

static int64_t observed_os(void)
{
#if defined(__ANDROID__)
    return 5;
#elif defined(__ENVIRONMENT_IPHONE_OS_VERSION_MIN_REQUIRED__)
    return 4;
#elif defined(__APPLE__)
    return 3;
#elif defined(_WIN32)
    return 2;
#elif defined(__linux__)
    return 1;
#else
    return 0;
#endif
}

static int64_t observed_architecture(void)
{
#if defined(__aarch64__) || defined(_M_ARM64)
    return 2;
#elif defined(__x86_64__) || defined(_M_X64)
    return 1;
#else
    return 0;
#endif
}

static char *append(char *destination, const char *text)
{
    while (*text) *destination++ = *text++;
    return destination;
}

int32_t scpp_embedded_smoke_v1(const scpp_embedded_smoke_host_v1 *host,
                             uint8_t *destination, size_t capacity, size_t *written)
{
    static const char *const os_names[] = {"Unknown", "Linux", "Windows", "MacOS", "IOS", "Android"};
    static const char *const architecture_names[] = {"Unknown", "X86_64", "Arm64"};
    static const char *const statuses[] = {"Unavailable", "NeedsHost", "Available", "NotInSdk"};
    if (!host || host->version != 1 || !destination || !written) return 1;

    const int64_t readiness = host->webview_host_ready ? host->webview_host_ready(host->context) : -1;
    const int64_t observation = scpp_embedded_authored_observe(observed_os(), observed_architecture(), readiness);
    if (observation < 0) return 2;
    const size_t os = (size_t)(observation >> 2) & 7;
    const size_t architecture = (size_t)(observation >> 5) & 3;
    if (os >= sizeof os_names / sizeof *os_names || architecture >= sizeof architecture_names / sizeof *architecture_names
        || observation >> 11 != 1) return 2;

    char report[256];
    char *end = append(report, "{\"platform_info\":{\"os\":\"");
    end = append(end, os_names[os]);
    end = append(end, "\",\"architecture\":\"");
    end = append(end, architecture_names[architecture]);
    end = append(end, "\",\"os_version\":null},\"webview_status\":\"");
    end = append(end, statuses[(size_t)observation & 3]);
    end = append(end, "\",\"text_ok\":");
    end = append(end, observation & 128 ? "true" : "false");
    end = append(end, ",\"vector_ok\":");
    end = append(end, observation & 256 ? "true" : "false");
    end = append(end, ",\"checked_failure_preserved\":");
    end = append(end, observation & 512 ? "true" : "false");
    end = append(end, ",\"retry_ok\":");
    end = append(end, observation & 1024 ? "true" : "false");
    end = append(end, ",\"cleaned\":1}");

    const size_t length = (size_t)(end - report);
    if (length > capacity) return 3;
    for (size_t index = 0; index < length; ++index) destination[index] = (uint8_t)report[index];
    *written = length;
    return 0;
}

#include "capture.h"
#include <curl/curl.h>
#include <string.h>

int scpp_curl_lifecycle_global_init(void);

int main(void) {
    if (scpp_curl_lifecycle_global_init() != CURLE_OK || curl_easy_strerror(CURLE_FAILED_INIT) == NULL) return 1;
#ifdef _WIN32
    const curl_version_info_data *version = curl_version_info(CURLVERSION_NOW);
    if (!version || version->version_num != LIBCURL_VERSION_NUM || !version->ssl_version
        || !strstr(version->ssl_version, "Schannel")) return 3;
    for (int i = 0; i < 2; ++i) {
        struct scpp_curl_capture *range = scpp_curl_capture_run("", "", "", "", 0, "", 0,
            0, i == 0 ? INT64_MAX : 0, i == 1 ? INT64_MAX : 0, 0, 1, 2);
        if (!range) return 4;
        const int rejected = scpp_curl_capture_word(range, 0) == CURLE_BAD_FUNCTION_ARGUMENT;
        scpp_curl_capture_drop(range);
        if (!rejected) return 5;
    }
#endif
    const char headers[] = "X-Probe: yes";
    struct scpp_curl_capture *snapshot = scpp_curl_capture_run("", "", "", "", 0, headers, sizeof(headers), 0, 0, 0, 0, 1, 2);
    if (!snapshot) return 2;
    size_t bytes = 0;
    (void)scpp_curl_capture_text(snapshot, 0, &bytes);
    const int error = scpp_curl_capture_word(snapshot, 0) != CURLE_URL_MALFORMAT || bytes == 0;
    scpp_curl_capture_drop(snapshot);
    return error;
}

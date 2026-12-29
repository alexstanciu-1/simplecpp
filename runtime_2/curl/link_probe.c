#include "capture.h"
#include <curl/curl.h>

int scpp_curl_lifecycle_global_init(void);

int main(void) {
    if (scpp_curl_lifecycle_global_init() != CURLE_OK || curl_easy_strerror(CURLE_FAILED_INIT) == NULL) return 1;
    const char headers[] = "X-Probe: yes";
    struct scpp_curl_capture *snapshot = scpp_curl_capture_run("", "", "", "", 0, headers, sizeof(headers), 0, 0, 0, 0, 1, 2);
    if (!snapshot) return 2;
    size_t bytes = 0;
    (void)scpp_curl_capture_text(snapshot, 0, &bytes);
    const int error = scpp_curl_capture_word(snapshot, 0) != CURLE_URL_MALFORMAT || bytes == 0;
    scpp_curl_capture_drop(snapshot);
    return error;
}

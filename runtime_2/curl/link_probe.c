#include <curl/curl.h>

int scpp_curl_lifecycle_global_init(void);

int main(void) {
    return scpp_curl_lifecycle_global_init() != CURLE_OK ||
        curl_easy_strerror(CURLE_FAILED_INIT) == 0;
}

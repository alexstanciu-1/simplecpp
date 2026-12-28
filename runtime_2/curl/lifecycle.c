#include <curl/curl.h>
#include <pthread.h>

_Static_assert(sizeof(long) == 8 && CURLE_BAD_FUNCTION_ARGUMENT == 43, "curl scalar options");
_Static_assert(sizeof(CURLcode) == 4 && _Alignof(CURLcode) == 4, "CURLcode ABI");
_Static_assert(CURL_GLOBAL_DEFAULT == 3 && CURLE_OK == 0, "curl init constants");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_global_init), CURLcode (*)(long)),
               "curl_global_init ABI");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_easy_strerror), const char *(*)(CURLcode)),
               "curl_easy_strerror ABI");

static pthread_once_t curl_init_once = PTHREAD_ONCE_INIT;
static CURLcode curl_init_status = CURLE_FAILED_INIT;

static void initialize_curl(void) {
    curl_init_status = curl_global_init(CURL_GLOBAL_DEFAULT);
}

int scpp_curl_lifecycle_global_init(void) {
    pthread_once(&curl_init_once, initialize_curl);
    return curl_init_status;
}

int scpp_curl_lifecycle_code_limit(void) {
    return CURL_LAST;
}

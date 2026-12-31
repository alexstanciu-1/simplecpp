#include <curl/curl.h>
#ifdef _WIN32
#include <windows.h>
_Static_assert(sizeof(long) == 4, "LLP64 curl options");
#else
#include <pthread.h>
_Static_assert(sizeof(long) == 8, "LP64 curl options");
#endif

_Static_assert(CURLE_BAD_FUNCTION_ARGUMENT == 43, "curl scalar options");
_Static_assert(sizeof(CURLcode) == 4 && _Alignof(CURLcode) == 4, "CURLcode ABI");
_Static_assert(CURL_GLOBAL_DEFAULT == 3 && CURLE_OK == 0, "curl init constants");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_global_init), CURLcode (*)(long)),
               "curl_global_init ABI");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_easy_strerror), const char *(*)(CURLcode)),
               "curl_easy_strerror ABI");

static CURLcode curl_init_status = CURLE_FAILED_INIT;

#ifdef _WIN32
static INIT_ONCE curl_init_once = INIT_ONCE_STATIC_INIT;

static BOOL CALLBACK initialize_curl(PINIT_ONCE once, PVOID parameter, PVOID *context) {
    (void)once;
    (void)parameter;
    (void)context;
    curl_init_status = curl_global_init(CURL_GLOBAL_DEFAULT);
    return TRUE;  /* Save even a failed initialization as the one observed outcome. */
}
#else
static pthread_once_t curl_init_once = PTHREAD_ONCE_INIT;

static void initialize_curl(void) {
    curl_init_status = curl_global_init(CURL_GLOBAL_DEFAULT);
}
#endif

int scpp_curl_lifecycle_global_init(void) {
#ifdef _WIN32
    if (!InitOnceExecuteOnce(&curl_init_once, initialize_curl, NULL, NULL)) return CURLE_FAILED_INIT;
#else
    pthread_once(&curl_init_once, initialize_curl);
#endif
    return curl_init_status;
}

int scpp_curl_lifecycle_code_limit(void) {
    return CURL_LAST;
}

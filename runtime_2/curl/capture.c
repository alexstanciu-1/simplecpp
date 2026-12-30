#include "capture.h"
#include <curl/curl.h>
#include <limits.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>

_Static_assert(sizeof(void *) == 8 && sizeof(size_t) == 8, "64-bit curl capture");
_Static_assert(sizeof(curl_off_t) == 8 && (curl_off_t)-1 < 0 && sizeof(double) == 8, "curl scalar projection");
_Static_assert(CURL_ERROR_SIZE == 256 && CURLE_OK == 0 && CURLE_FAILED_INIT == 2, "curl error contract");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_easy_init), CURL *(*)(void)), "curl_easy_init");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_easy_cleanup), void (*)(CURL *)), "curl_easy_cleanup");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_easy_perform), CURLcode (*)(CURL *)), "curl_easy_perform");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_easy_setopt), CURLcode (*)(CURL *, CURLoption, ...)), "curl_easy_setopt");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_easy_getinfo), CURLcode (*)(CURL *, CURLINFO, ...)), "curl_easy_getinfo");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_slist_append), struct curl_slist *(*)(struct curl_slist *, const char *)), "curl_slist_append");
_Static_assert(__builtin_types_compatible_p(__typeof__(&curl_slist_free_all), void (*)(struct curl_slist *)), "curl_slist_free_all");

struct curl_bytes {
    char *data;
    size_t size;
    size_t capacity;
};

struct scpp_curl_capture {
    struct curl_bytes body, headers, url, type;
    char diagnostic[CURL_ERROR_SIZE];
    const char *error;
    int64_t status, total_ms, header_size, request_size, redirects;
    int64_t result;
};

static int append(struct curl_bytes *dst, const char *bytes, size_t count) {
    if (count == 0) return 1;
    if (count > (size_t)INT64_MAX - 1 - dst->size) return 0;
    const size_t wanted = dst->size + count + 1;
    if (dst->capacity < wanted) {
        size_t capacity = dst->capacity;
        if (capacity > 0 && capacity <= (size_t)INT64_MAX / 2) capacity *= 2;
        if (capacity < wanted) capacity = wanted;
        char *data = realloc(dst->data, capacity);
        if (!data) return 0;
        dst->data = data;
        dst->capacity = capacity;
    }
    memcpy(dst->data + dst->size, bytes, count);
    dst->size += count;
    dst->data[dst->size] = 0;
    return 1;
}

static size_t receive_body(char *data, size_t size, size_t count, void *owner) {
    struct scpp_curl_capture *capture = owner;
    if (size && count > SIZE_MAX / size) return 0;
    const size_t bytes = size * count;
    return append(&capture->body, data, bytes) ? bytes : 0;
}

static size_t receive_header(char *data, size_t size, size_t count, void *owner) {
    struct scpp_curl_capture *capture = owner;
    if (size && count > SIZE_MAX / size) return 0;
    const size_t bytes = size * count;
    size_t end = bytes;
    while (end && (data[end - 1] == '\r' || data[end - 1] == '\n')) --end;
    if (!end) return bytes;
    unsigned char frame[8];
    for (unsigned i = 0; i < sizeof(frame); ++i) frame[i] = (unsigned char)(end >> (i * 8));
    return append(&capture->headers, (const char *)frame, sizeof(frame))
        && append(&capture->headers, data, end) ? bytes : 0;
}

_Static_assert(__builtin_types_compatible_p(__typeof__(&receive_body), curl_write_callback), "curl body callback");
_Static_assert(__builtin_types_compatible_p(__typeof__(&receive_header), curl_write_callback), "curl header callback");

struct scpp_curl_capture *scpp_curl_capture_run(const char *url, const char *method, const char *agent,
    const char *postfields, int64_t body_bytes, const char *header_lines, int64_t header_bytes,
    int64_t post, int64_t timeout, int64_t connect_timeout, int64_t follow, int64_t verify_peer, int64_t verify_host) {
    struct scpp_curl_capture *capture = calloc(1, sizeof(*capture));
    if (!capture) return NULL;
#if LONG_MAX < INT64_MAX
    if (timeout > LONG_MAX || connect_timeout > LONG_MAX || timeout < 0 || connect_timeout < 0
        || follow < 0 || follow > LONG_MAX || verify_peer < 0 || verify_peer > LONG_MAX
        || verify_host < 0 || verify_host > LONG_MAX) {
        capture->result = CURLE_BAD_FUNCTION_ARGUMENT;
        capture->error = "curl option exceeds native long range";
        return capture;
    }
#endif
    CURL *easy = curl_easy_init();
    if (!easy) {
        capture->result = CURLE_FAILED_INIT;
        capture->error = "curl easy initialization failed";
        return capture;
    }

    CURLcode code = CURLE_OK;
    struct curl_slist *request_headers = NULL;
#define SET(option, value) do { if (code == CURLE_OK) code = curl_easy_setopt(easy, option, value); } while (0)
    SET(CURLOPT_URL, url);
    SET(CURLOPT_ERRORBUFFER, capture->diagnostic);
    SET(CURLOPT_NOSIGNAL, 1L);
    SET(CURLOPT_FOLLOWLOCATION, (long)follow);
    SET(CURLOPT_SSL_VERIFYPEER, (long)verify_peer);
    SET(CURLOPT_SSL_VERIFYHOST, (long)verify_host);
    SET(CURLOPT_TIMEOUT, (long)timeout);
    SET(CURLOPT_CONNECTTIMEOUT, (long)connect_timeout);
    if (*agent) SET(CURLOPT_USERAGENT, agent);
    if (post) {
        SET(CURLOPT_POST, 1L);
        SET(CURLOPT_POSTFIELDSIZE_LARGE, (curl_off_t)body_bytes);
        SET(CURLOPT_POSTFIELDS, postfields);
    }
    if (*method) SET(CURLOPT_CUSTOMREQUEST, method);
    for (int64_t offset = 0; offset < header_bytes;) {
        const char *line = header_lines + offset;
        const char *end = memchr(line, 0, (size_t)(header_bytes - offset));
        if (!end) {
            capture->result = CURLE_BAD_FUNCTION_ARGUMENT;
            capture->error = "invalid framed curl headers";
            goto cleanup;
        }
        struct curl_slist *next = curl_slist_append(request_headers, line);
        if (!next) {
            capture->result = CURLE_OUT_OF_MEMORY;
            capture->error = "curl header allocation failed";
            goto cleanup;
        }
        request_headers = next;
        offset += end - line + 1;
    }
    if (request_headers) SET(CURLOPT_HTTPHEADER, request_headers);
    SET(CURLOPT_WRITEFUNCTION, receive_body);
    SET(CURLOPT_WRITEDATA, capture);
    SET(CURLOPT_HEADERFUNCTION, receive_header);
    SET(CURLOPT_HEADERDATA, capture);
#undef SET

    if (code == CURLE_OK) code = curl_easy_perform(easy);
    long status = 0, header_size = 0, request_size = 0, redirects = 0;
    char *effective = NULL, *type = NULL;
    double seconds = 0;
#define GET(info, dest) do { if (code == CURLE_OK) code = curl_easy_getinfo(easy, info, dest); } while (0)
    GET(CURLINFO_RESPONSE_CODE, &status);
    GET(CURLINFO_HEADER_SIZE, &header_size);
    GET(CURLINFO_REQUEST_SIZE, &request_size);
    GET(CURLINFO_REDIRECT_COUNT, &redirects);
    GET(CURLINFO_EFFECTIVE_URL, &effective);
    GET(CURLINFO_CONTENT_TYPE, &type);
    GET(CURLINFO_TOTAL_TIME, &seconds);
#undef GET

    capture->result = code;
    if (code != CURLE_OK) {
        capture->error = capture->diagnostic[0] ? capture->diagnostic : curl_easy_strerror(code);
    } else if ((effective && !append(&capture->url, effective, strlen(effective)))
        || (type && !append(&capture->type, type, strlen(type)))) {
        capture->result = -1;
    } else if (!(seconds >= 0 && seconds * 1000 < 0x1p63)) {
        capture->result = CURLE_BAD_FUNCTION_ARGUMENT;
        capture->error = "curl response time out of range";
    } else {
        capture->status = status;
        capture->header_size = header_size;
        capture->request_size = request_size;
        capture->redirects = redirects;
        capture->total_ms = (int64_t)(seconds * 1000);
    }
cleanup:
    curl_easy_cleanup(easy);
    curl_slist_free_all(request_headers);
    return capture;
}

int64_t scpp_curl_capture_word(const struct scpp_curl_capture *capture, int64_t selector) {
    switch (selector) {
    case 0: return capture->result;
    case 1: return capture->status;
    case 2: return capture->header_size;
    case 3: return capture->request_size;
    case 4: return capture->redirects;
    case 5: return capture->total_ms;
    default: return 0;
    }
}

const char *scpp_curl_capture_text(const struct scpp_curl_capture *capture, int64_t selector, size_t *bytes) {
    const struct curl_bytes *text;
    switch (selector) {
    case 1: text = &capture->body; break;
    case 2: text = &capture->headers; break;
    case 3: text = &capture->url; break;
    case 4: text = &capture->type; break;
    default:
        *bytes = capture->error ? strlen(capture->error) : 0;
        return capture->error ? capture->error : "";
    }
    *bytes = text->size;
    return text->data ? text->data : "";
}

void scpp_curl_capture_drop(struct scpp_curl_capture *capture) {
    free(capture->body.data);
    free(capture->headers.data);
    free(capture->url.data);
    free(capture->type.data);
    free(capture);
}

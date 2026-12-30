#ifndef SCPP_CURL_CAPTURE_H
#define SCPP_CURL_CAPTURE_H

#include <stddef.h>
#include <stdint.h>

struct scpp_curl_capture;

struct scpp_curl_capture *scpp_curl_capture_run(const char *url, const char *method, const char *agent,
    const char *postfields, int64_t body_bytes, const char *header_lines, int64_t header_bytes,
    int64_t post, int64_t timeout, int64_t connect_timeout, int64_t follow, int64_t verify_peer, int64_t verify_host);
int64_t scpp_curl_capture_word(const struct scpp_curl_capture *capture, int64_t selector);
const char *scpp_curl_capture_text(const struct scpp_curl_capture *capture, int64_t selector, size_t *bytes);
void scpp_curl_capture_drop(struct scpp_curl_capture *capture);

#endif

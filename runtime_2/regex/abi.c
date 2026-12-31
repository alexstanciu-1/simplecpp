#define PCRE2_CODE_UNIT_WIDTH 8
#include <pcre2.h>
#include <stdio.h>
#include <string.h>

typedef pcre2_code *(*compile_fn)(PCRE2_SPTR, PCRE2_SIZE, uint32_t, int *, PCRE2_SIZE *, pcre2_compile_context *);
typedef pcre2_match_data *(*new_data_fn)(uint32_t, pcre2_general_context *);
typedef pcre2_match_data *(*new_capture_data_fn)(const pcre2_code *, pcre2_general_context *);
typedef int (*match_fn)(const pcre2_code *, PCRE2_SPTR, PCRE2_SIZE, PCRE2_SIZE, uint32_t, pcre2_match_data *, pcre2_match_context *);
typedef PCRE2_SIZE *(*bounds_fn)(pcre2_match_data *);
typedef uint32_t (*count_fn)(pcre2_match_data *);
typedef int (*config_fn)(uint32_t, void *);
typedef int (*jit_compile_fn)(pcre2_code *, uint32_t);
typedef int (*info_fn)(const pcre2_code *, uint32_t, void *);
typedef void (*free_data_fn)(pcre2_match_data *);
typedef void (*free_code_fn)(pcre2_code *);

#define REQUIRE(symbol, type) _Static_assert(_Generic(&(symbol), type: 1, default: 0), #symbol)
REQUIRE(pcre2_compile, compile_fn);
REQUIRE(pcre2_match_data_create, new_data_fn);
REQUIRE(pcre2_match_data_create_from_pattern, new_capture_data_fn);
REQUIRE(pcre2_match, match_fn);
REQUIRE(pcre2_get_ovector_pointer, bounds_fn);
REQUIRE(pcre2_get_ovector_count, count_fn);
REQUIRE(pcre2_pattern_info, info_fn);
REQUIRE(pcre2_config, config_fn);
REQUIRE(pcre2_jit_compile, jit_compile_fn);
REQUIRE(pcre2_match_data_free, free_data_fn);
REQUIRE(pcre2_code_free, free_code_fn);

_Static_assert(PCRE2_INFO_NAMECOUNT == 17 && PCRE2_INFO_NAMEENTRYSIZE == 18 && PCRE2_INFO_NAMETABLE == 19, "PCRE2 name table selectors");
_Static_assert(sizeof(PCRE2_UCHAR) == 1 && sizeof(PCRE2_SIZE) == 8 && _Alignof(PCRE2_SIZE) == 8, "PCRE2 bytes and offsets");
_Static_assert(PCRE2_UNSET == SIZE_MAX && __BYTE_ORDER__ == __ORDER_LITTLE_ENDIAN__, "PCRE2 capture-pair representation");
_Static_assert(sizeof(int) == 4 && sizeof(uint32_t) == 4 && PCRE2_ERROR_NOMATCH == -1, "PCRE2 status words");
_Static_assert(PCRE2_CASELESS == 8 && PCRE2_MULTILINE == 1024 && PCRE2_DOTALL == 32, "PCRE2 modifiers i, m, s");
_Static_assert((PCRE2_UTF | PCRE2_UCP) == 655360 && PCRE2_EXTENDED == 128, "PCRE2 modifiers u, x");
_Static_assert(PCRE2_ANCHORED == 2147483648u && PCRE2_DOLLAR_ENDONLY == 16 && PCRE2_UNGREEDY == 262144, "PCRE2 modifiers A, D, U");

_Static_assert(PCRE2_CONFIG_JIT == 1 && PCRE2_JIT_COMPLETE == 1, "PCRE2 JIT selectors");
_Static_assert(sizeof(uintptr_t) == 8, "Private PCRE2 handles use pointer-sized words");
_Static_assert(PCRE2_NO_UTF_CHECK == 1073741824u, "PCRE2 flags after authored UTF-8 validation");
_Static_assert(PCRE2_INFO_ALLOPTIONS == 0 && PCRE2_INFO_CAPTURECOUNT == 4 && PCRE2_UTF == 524288 && PCRE2_NOTEMPTY_ATSTART == 8, "PCRE2 repeat options");

static int check_repeat(void) {
    const PCRE2_UCHAR pattern[] = "(*UTF)(?=a)|a";
    const PCRE2_UCHAR subject[] = "a";
    int error;
    PCRE2_SIZE error_offset;
    pcre2_code *code = pcre2_compile(pattern, sizeof(pattern) - 1, 0, &error, &error_offset, NULL);
    if (!code) return 0;
    pcre2_match_data *data = pcre2_match_data_create_from_pattern(code, NULL);
    if (!data) {
        pcre2_code_free(code);
        return 0;
    }
    uint32_t options;
    int ok = pcre2_pattern_info(code, PCRE2_INFO_ALLOPTIONS, &options) == 0 && (options & PCRE2_UTF) != 0;
    int rc = pcre2_match(code, subject, 1, 0, 0, data, NULL);
    const PCRE2_SIZE *pair = pcre2_get_ovector_pointer(data);
    ok = ok && rc == 1 && pair[0] == 0 && pair[1] == 0;
    rc = pcre2_match(code, subject, 1, 0, PCRE2_ANCHORED | PCRE2_NOTEMPTY_ATSTART, data, NULL);
    ok = ok && rc == 1 && pair[0] == 0 && pair[1] == 1;
    pcre2_match_data_free(data);
    pcre2_code_free(code);
    return ok;
}

static int read_version(const char *text, int *major, int *minor) {
#ifdef _WIN32
    return sscanf_s(text, "%d.%d", major, minor);
#else
    return sscanf(text, "%d.%d", major, minor);
#endif
}

int main(void) {
    char version[64];
    int major, minor;
    int size = pcre2_config(PCRE2_CONFIG_VERSION, NULL);
    if (size <= 0 || size > (int)sizeof version
        || pcre2_config(PCRE2_CONFIG_VERSION, version) < 0
        || read_version(version, &major, &minor) != 2 || major != PCRE2_MAJOR || minor != PCRE2_MINOR) return 1;
    int error;
    PCRE2_SIZE error_offset;
    const PCRE2_UCHAR pattern[] = "(?<z>a)(?<beta>b)";
    const PCRE2_UCHAR hit[] = {'_', 'a', 'b', 0};
    pcre2_code *code = pcre2_compile(pattern, sizeof(pattern) - 1, 0, &error, &error_offset, NULL);
    if (!code) return 2;
    pcre2_match_data *data = pcre2_match_data_create(1, NULL);
    if (!data) {
        pcre2_code_free(code);
        return 3;
    }
    int rc = pcre2_match(code, hit, sizeof hit, 1, 0, data, NULL);
    const PCRE2_SIZE *pair = pcre2_get_ovector_pointer(data);
    int matches = rc == 0 && pair[0] == 1 && pair[1] == 3;
    rc = pcre2_match(code, hit, sizeof hit, 2, 0, data, NULL);
    pcre2_match_data_free(data);
    if (!matches || rc != PCRE2_ERROR_NOMATCH) {
        pcre2_code_free(code);
        return 4;
    }
    data = pcre2_match_data_create_from_pattern(code, NULL);
    if (!data) {
        pcre2_code_free(code);
        return 5;
    }
    rc = pcre2_match(code, hit, sizeof hit, 1, 0, data, NULL);
    pair = pcre2_get_ovector_pointer(data);
    matches = rc == 3 && pcre2_get_ovector_count(data) == 3
        && pair[0] == 1 && pair[1] == 3 && pair[2] == 1 && pair[3] == 2 && pair[4] == 2 && pair[5] == 3;
    pcre2_match_data_free(data);
    uint32_t names, stride;
    PCRE2_SPTR table;
    const PCRE2_UCHAR expected[] = {0, 2, 'b', 'e', 't', 'a', 0, 0, 1, 'z', 0};
    uint32_t groups;
    int table_ok = pcre2_pattern_info(code, PCRE2_INFO_CAPTURECOUNT, &groups) == 0 && groups == 2
        && pcre2_pattern_info(code, PCRE2_INFO_NAMECOUNT, &names) == 0 && names == 2
        && pcre2_pattern_info(code, PCRE2_INFO_NAMEENTRYSIZE, &stride) == 0 && stride == 7
        && pcre2_pattern_info(code, PCRE2_INFO_NAMETABLE, &table) == 0 && table != NULL
        && memcmp(table, expected, sizeof expected) == 0;
    pcre2_code_free(code);
    if (!matches || !table_ok) return 6;
    if (!check_repeat()) return 7;
    uint32_t jit;
    return pcre2_config(PCRE2_CONFIG_JIT, &jit) == 0 && jit <= 1 ? 0 : 8;
}

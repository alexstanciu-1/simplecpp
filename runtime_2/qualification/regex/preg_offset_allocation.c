/* Inject allocation failure during capture staging after the second PCRE2 hit. */
#define PCRE2_CODE_UNIT_WIDTH 8
#include <pcre2.h>
#include <assert.h>
#include <stdlib.h>

int __real_pcre2_match_8(const pcre2_code *, PCRE2_SPTR, PCRE2_SIZE, PCRE2_SIZE, uint32_t,
                        pcre2_match_data *, pcre2_match_context *);
void __real_pcre2_code_free_8(pcre2_code *);
void __real_pcre2_match_data_free_8(pcre2_match_data *);
void *__real_malloc(size_t);
void __real_free(void *);

struct allocation {
    void *address;
    int live;
};

static struct allocation owners[512];
static unsigned count;
static unsigned matches;
static unsigned code_drops;
static unsigned data_drops;
static unsigned allocation_index;
static unsigned fail_at;
static unsigned selection_drops;
static int inside_archive;
static int inside_match;
static int repeated;

void scpp_regex_allocation_window(int active) {
    inside_archive = active;
}


__attribute__((constructor)) static void configure(void) {
    const char *value = getenv("SCPP_REGEX_FAIL_ALLOCATION");
    if (value) fail_at = (unsigned)strtoul(value, NULL, 10);
    repeated = getenv("SCPP_REGEX_REPEAT_ALLOCATION") != NULL;
    const char *selected = getenv("SCPP_REGEX_SELECTION_DROPS");
    if (selected) selection_drops = (unsigned)strtoul(selected, NULL, 10);
}

int __wrap_pcre2_match_8(const pcre2_code *code, PCRE2_SPTR subject, PCRE2_SIZE size, PCRE2_SIZE offset,
                        uint32_t flags, pcre2_match_data *data, pcre2_match_context *context) {
    inside_match = 1;
    const int result = __real_pcre2_match_8(code, subject, size, offset, flags, data, context);
    inside_match = 0;
    if (result > 0) ++matches;
    return result;
}

void __wrap_pcre2_code_free_8(pcre2_code *code) {
    if (code) ++code_drops;
    __real_pcre2_code_free_8(code);
}

void __wrap_pcre2_match_data_free_8(pcre2_match_data *data) {
    if (data) ++data_drops;
    __real_pcre2_match_data_free_8(data);
}

void *__wrap_malloc(size_t bytes) {
    if (inside_archive && !inside_match && matches >= 2 && ++allocation_index == fail_at) return NULL;
    void *address = __real_malloc(bytes);
    if (address) {
        assert(count < sizeof owners / sizeof owners[0]);
        owners[count++] = (struct allocation){address, 1};
    }
    return address;
}

void __wrap_free(void *address) {
    for (unsigned i = count; i > 0; --i) {
        if (owners[i - 1].address == address && owners[i - 1].live) {
            owners[i - 1].live = 0;
            break;
        }
    }
    __real_free(address);
}

__attribute__((destructor)) static void verify_cleanup(void) {
    if (selection_drops) {
        assert(matches >= 2);
        assert(code_drops == selection_drops && data_drops == selection_drops);
    } else {
        assert(matches == 2 || (repeated && matches == 3));
        assert(code_drops == 2 && data_drops == 2);
    }
    assert(count > 0);
    for (unsigned i = 0; i < count; ++i) assert(!owners[i].live);
}

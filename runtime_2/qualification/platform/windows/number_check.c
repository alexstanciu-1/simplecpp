#include <locale.h>
#include <errno.h>
#include <math.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

int convert(const char *, uint64_t, uint64_t *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); return __LINE__; } } while (0)

int main(void)
{
    // Change only this fixture thread's ambient numeric locale.
    CHECK(_configthreadlocale(_ENABLE_PER_THREAD_LOCALE) != -1);
    CHECK(setlocale(LC_NUMERIC, "de-DE") && !strcmp(localeconv()->decimal_point, ","));
    char *end;
    CHECK(strtod("1,25", &end) == 1.25 && !*end);
    _locale_t numeric = _create_locale(LC_NUMERIC, "C");
    CHECK(numeric);
    const char *token = "-0.0";
    double value = _strtod_l(token, &end, numeric);
    CHECK(value == 0 && signbit(value) && end == token + 4);
    token = "nan";
    value = _strtod_l(token, &end, numeric);
    CHECK(isnan(value) && end == token + 3);
    token = "-1e309";
    errno = 0;
    value = _strtod_l(token, &end, numeric);
    CHECK(errno == ERANGE && isinf(value) && signbit(value) && end == token + 6);
    token = "1.25e-";
    CHECK(_strtod_l(token, &end, numeric) == 1.25 && end == token + 4);
    token = "1,25";
    CHECK(_strtod_l(token, &end, numeric) == 1 && end == token + 1);
    token = "-";
    CHECK(_strtod_l(token, &end, numeric) == 0 && end == token);
    _free_locale(numeric);
    static const struct { const char *text; uint64_t bits; } cases[] = {
        {"1.25", UINT64_C(0x3ff4000000000000)},
        {"0.0", 0}, {"-0.0", UINT64_C(0x8000000000000000)},
        {"1e-9999", 0}, {"-1e-9999", UINT64_C(0x8000000000000000)},
        {"5e-324", 1}, {"2.2250738585072014e-308", UINT64_C(0x0010000000000000)},
        {"1.7976931348623157e308", UINT64_C(0x7fefffffffffffff)},
        {"9223372036854775808", UINT64_C(0x43e0000000000000)},
        {"-9223372036854775809", UINT64_C(0xc3e0000000000000)},
        {"1.00000000000000011102230246251565404236316680908203125", UINT64_C(0x3ff0000000000000)},
        {"1.0000000000000001110223024625156541", UINT64_C(0x3ff0000000000001)}
    };
    for (size_t i = 0; i < sizeof cases / sizeof *cases; ++i) {
        uint64_t bits = 73;
        CHECK(convert(cases[i].text, strlen(cases[i].text), &bits) == 1);
        if (bits != cases[i].bits) fprintf(stderr, "mismatch %s: %llx\n", cases[i].text, (unsigned long long)bits);
        CHECK(bits == cases[i].bits);
    }
    const char *invalid[] = {"", "1,25", "1.5x", "1e-", "1e309", "-1e309", "nan", "inf"};
    uint64_t bits = 73;
    for (size_t i = 0; i < sizeof invalid / sizeof *invalid; ++i)
        CHECK(!convert(invalid[i], strlen(invalid[i]), &bits) && bits == 73);
    CHECK(!convert("1.0\0x", 5, &bits) && bits == 73);
    CHECK(!strcmp(localeconv()->decimal_point, ",") && strtod("1,25", &end) == 1.25 && !*end);
    puts("PASS private JSON decimal locale, binary64 rounding, signed zero, finite range and end pointers");
    return 0;
}

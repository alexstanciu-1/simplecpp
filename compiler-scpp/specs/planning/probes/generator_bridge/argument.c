#include "concrete_type.h"
#include <sapi/embed/php_embed.h>
#include <stdio.h>
#include <string.h>

#define TEXT(literal) {literal, sizeof(literal) - 1}

static int render(void)
{
    char spelling[] = "Packet";
    scpp_generator_text headers[] = {TEXT("records/packet.hpp")};
    scpp_generator_capability requirements[] = {{TEXT("copy_constructible"), false}};
    scpp_generator_type facts = {
        TEXT("app:Packet"), TEXT("App"), {spelling, strlen(spelling)},
        headers, 1, requirements, 1, {NULL, 0}, {NULL, 0}
    };

    zval args[4], name, result;
    size_t initialized = 0;
    int status = 1;
    if (scpp_generator_type_argument(&args[initialized], &facts) != SUCCESS) goto done;
    ++initialized;
    spelling[0] = 'X';  /* The descriptor owns the bytes supplied by the caller. */

    facts.identity = (scpp_generator_text)TEXT("app:Key");
    facts.spelling = (scpp_generator_text)TEXT("Key");
    facts.header_count = 0;
    requirements[0].supported = true;
    facts.hash_expression = (scpp_generator_text)TEXT("@key@.hash()");
    facts.equality_expression = (scpp_generator_text)TEXT("@left@.same(@right@)");
    if (scpp_generator_type_argument(&args[initialized], &facts) != SUCCESS) goto done;
    ++initialized;

    facts.hash_expression = (scpp_generator_text){NULL, 0};
    facts.equality_expression = (scpp_generator_text)TEXT("");
    if (scpp_generator_type_argument(&args[initialized], &facts) != SUCCESS) goto done;
    ++initialized;
    facts.hash_expression = (scpp_generator_text)TEXT("");
    facts.equality_expression = (scpp_generator_text){NULL, 0};
    if (scpp_generator_type_argument(&args[initialized], &facts) != SUCCESS) goto done;
    ++initialized;

    ZVAL_STRING(&name, "verify_recipes");
    ZVAL_UNDEF(&result);
    if (call_user_function(NULL, NULL, &name, &result, 4, args) == SUCCESS &&
        !EG(exception) && Z_TYPE(result) == IS_STRING) {
        status = fwrite(Z_STRVAL(result), 1, Z_STRLEN(result), stdout) != Z_STRLEN(result);
    }
    zval_ptr_dtor(&result);
    zval_ptr_dtor(&name);
done:
    for (size_t i = 0; i < initialized; ++i) zval_ptr_dtor(&args[i]);
    return status;
}

int main(int argc, char **argv)
{
    if (argc != 5 || php_embed_init(argc, argv) == FAILURE) return 2;
    volatile int status = 1;
    zend_first_try {
        int i = 1;
        for (; i < argc; ++i) {
            zend_file_handle script;
            zend_stream_init_filename(&script, argv[i]);
            zend_result loaded = zend_execute_scripts(ZEND_REQUIRE, NULL, 1, &script);
            zend_destroy_file_handle(&script);
            if (loaded != SUCCESS || EG(exception)) break;
        }
        if (i == argc) status = render();
    } zend_catch { status = 1; } zend_end_try();
    php_embed_shutdown();
    return status;
}

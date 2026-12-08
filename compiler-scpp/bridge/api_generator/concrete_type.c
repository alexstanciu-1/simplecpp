#include "concrete_type.h"

static void optional_text(zval *value, scpp_generator_text text)
{
    if (text.data) {
        ZVAL_STRINGL(value, text.data, text.size);
    } else {
        ZVAL_NULL(value);
    }
}

zend_result scpp_generator_type_argument(zval *out, const scpp_generator_type *facts)
{
    zend_string *name = zend_string_init(ZEND_STRL("scpp\\bridge\\api_generator\\ConcreteTypeArgument"), 0);
    zend_class_entry *type = zend_lookup_class(name);
    zend_string_release(name);
    ZVAL_UNDEF(out);
    if (!type) return FAILURE;

    zval args[7];
    ZVAL_STRINGL(&args[0], facts->identity.data, facts->identity.size);
    ZVAL_STRINGL(&args[1], facts->scope.data, facts->scope.size);
    ZVAL_STRINGL(&args[2], facts->spelling.data, facts->spelling.size);
    array_init_size(&args[3], facts->header_count);
    for (uint32_t i = 0; i < facts->header_count; ++i) {
        scpp_generator_text header = facts->headers[i];
        add_next_index_stringl(&args[3], header.data, header.size);
    }
    array_init_size(&args[4], facts->capability_count);
    for (uint32_t i = 0; i < facts->capability_count; ++i) {
        const scpp_generator_capability *capability = &facts->capabilities[i];
        add_assoc_bool_ex(&args[4], capability->name.data, capability->name.size, capability->supported);
    }
    optional_text(&args[5], facts->hash_expression);
    optional_text(&args[6], facts->equality_expression);
    zend_result status = object_init_with_constructor(out, type, 7, args, NULL);
    for (size_t i = 0; i < 7; ++i) zval_ptr_dtor(&args[i]);
    return status;
}

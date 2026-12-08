#ifndef SCPP_BRIDGE_API_GENERATOR_CONCRETE_TYPE_H
#define SCPP_BRIDGE_API_GENERATOR_CONCRETE_TYPE_H

#include <php.h>

#ifdef __cplusplus
extern "C" {
#endif

/* Strings are borrowed only for this call. NULL data denotes an absent
   optional expression; an empty supplied expression has non-NULL data. */
typedef struct {
    const char *data;
    size_t size;
} scpp_generator_text;

typedef struct {
    scpp_generator_text name;
    bool supported;
} scpp_generator_capability;

typedef struct {
    scpp_generator_text identity;
    scpp_generator_text scope;
    scpp_generator_text spelling;
    const scpp_generator_text *headers;
    uint32_t header_count;
    const scpp_generator_capability *capabilities;
    uint32_t capability_count;
    scpp_generator_text hash_expression;
    scpp_generator_text equality_expression;
} scpp_generator_type;

/* Called inside an active, protected embed request after loading the adapter.
   On success the caller owns the returned zval and must destroy it. */
zend_result scpp_generator_type_argument(zval *out, const scpp_generator_type *facts);

#ifdef __cplusplus
}
#endif
#endif

<?php

// Emit the four preview table adapters into the requested scratch directory.

require $argv[1];
use scpp\compiler as c;

foreach ([
    'scalar'=>[c\type_string::instance(), c\type_result_or_false_string::instance()],
    'vector'=>[c\type_vector_string::instance(), c\type_result_or_false_vector_string::instance()],
    'int_keys'=>[c\type_hash_string_int64::instance(), c\type_result_or_false_hash_string_int64::instance()],
    'string_keys'=>[c\type_hash_string_string::instance(), c\type_result_or_false_hash_string_string::instance()],
] as $family => [$subject, $result]) {
    $adapter = new c\regex_callback_function('preg_replace_callback_array', c\type_mixed::instance(), true,
        'scpp/regex/callback_row_mixed.hpp', true, -1, 768, $subject, $result);
    file_put_contents("$argv[2]/table_$family.inc", $adapter->adapter(5)->body);
}

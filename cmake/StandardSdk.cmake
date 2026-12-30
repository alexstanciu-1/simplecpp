# The current publisher reads the default preset's target facts, module
# publication and configured native dependencies. Never borrow another
# build directory's profile in a sanitizer, cross or runtime-only build.
if(NOT TARGET scpp_string_provider OR NOT CMAKE_SYSTEM_NAME STREQUAL "Linux"
   OR NOT CMAKE_SYSTEM_PROCESSOR STREQUAL "x86_64" OR CMAKE_CROSSCOMPILING
   OR NOT CMAKE_CURRENT_BINARY_DIR STREQUAL "${CMAKE_CURRENT_SOURCE_DIR}/build/clang")
  return()
endif()

# Use the declaration publications directly. The bootstrap compiles its own
# support archive and must not consume the installed runtime it is producing.
set(standard_sdk "${CMAKE_CURRENT_BINARY_DIR}/standard-sdk")
file(GLOB_RECURSE sdk_sources RELATIVE "${CMAKE_CURRENT_SOURCE_DIR}" CONFIGURE_DEPENDS
  compiler/0[1-6]_*/* compiler/host/*.php compiler/compiler/*.php compiler/types/*.php compiler/types/sdk_roles.json
  runtime/src/* runtime_next/string/* runtime_next/src/* runtime_next/metadata/*.json runtime_next/native/* runtime_next/qualify.php)
list(FILTER sdk_sources EXCLUDE REGEX "/(tests|docs)/|\\.md$")
add_custom_command(
  OUTPUT "${standard_sdk}/selection.json"
  COMMAND "${PHP_EXECUTABLE}" "${string_source}/package.php"
    publish-collections "${standard_sdk}" llvm "${string_source}/src" "${string_source}/provider.json" --standard
  DEPENDS scpp_compiler_publication scpp_runtime_publication
    "${compiler_generated}/inventory.json" ${runtime_outputs}
    ${runtime_metadata} ${runtime_publication} ${native_facts} ${native_context}
    ${generator_sources} ${sdk_sources} ${sdk_dependencies} compiler/boot.php
    "${CMAKE_CXX_COMPILER}" "${PHP_EXECUTABLE}"
  COMMENT "Publishing the standard string and collections SDK"
  VERBATIM)
add_custom_target(scpp_standard_sdk ALL DEPENDS "${standard_sdk}/selection.json")

# The checkout exposes a public SDK target and keeps the Preview publisher
# available for the native verification suite and the explicit Preview launcher.
set(runtime2_sdk "${CMAKE_CURRENT_BINARY_DIR}/runtime2-sdk")
file(GLOB_RECURSE runtime2_sdk_sources CONFIGURE_DEPENDS
  runtime_2/* tools/api_generator/* compiler/*.php compiler/*.json)
list(FILTER runtime2_sdk_sources EXCLUDE REGEX "/compiler/(generated|dependencies|tests|target)/|/runtime_2/qualification/")
add_custom_command(
  OUTPUT "${runtime2_sdk}/current/scpp"
  COMMAND bash "${CMAKE_CURRENT_SOURCE_DIR}/runtime_2/publish_checkout_sdk.sh"
    "${runtime2_sdk}" "${PHP_EXECUTABLE}"
  DEPENDS ${runtime2_sdk_sources}
    runtime_2/qualification/rollback.py runtime_2/qualification/sparse/capacity.phs
    compiler/tests/compiler_capabilities/rt2/provider/table.phs
    compiler/tests/compiler_capabilities/libraries/generics.sh
    compiler/tests/compiler_capabilities/unified_composition/runtime_composition/permutations/ops.phs
    compiler/tests/compiler_capabilities/standard_collections/json_scalars.phs
    compiler/tests/fixtures/lowered_ir/exception_field/main.phs
    compiler/tests/fixtures/lowered_ir/hash_record_mixed/main.phs
    runtime/src/regex/grapheme_pattern.inc tools/unicode/LICENSE.txt
    runtime_next/src/fields/queries.phs "${PHP_EXECUTABLE}"
  COMMENT "Publishing the Runtime 2 Core SDK"
  VERBATIM)
add_custom_target(scpp_runtime2_sdk DEPENDS "${runtime2_sdk}/current/scpp")
add_custom_target(scpp_sdk ALL)
add_dependencies(scpp_sdk scpp_standard_sdk)

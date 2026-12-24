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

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
  compiler/0[1-6]_*/* compiler/host/*.php compiler/compiler/*.php compiler/types/*.php
  runtime/src/* runtime_next/string/* runtime_next/src/* runtime_next/metadata/*.json)
list(FILTER sdk_sources EXCLUDE REGEX "/(tests|docs)/|\\.md$")
function(publish_collection_sdk destination extra_sources)
  add_custom_command(
    OUTPUT "${destination}/selection.json"
    COMMAND "${PHP_EXECUTABLE}" "${string_source}/package.php"
      publish-collections "${destination}" llvm "${string_source}/src" "${string_source}/provider.json" --standard ${ARGN}
    DEPENDS ${extra_sources} scpp_compiler_publication scpp_runtime_publication
      "${compiler_generated}/inventory.json" ${runtime_outputs}
      ${runtime_metadata} ${runtime_publication} ${native_facts} ${native_context}
      ${generator_sources} ${sdk_sources} ${sdk_dependencies} compiler/boot.php
      "${CMAKE_CXX_COMPILER}" "${PHP_EXECUTABLE}"
    COMMENT "Publishing ${destination}"
    VERBATIM)
endfunction()
publish_collection_sdk("${standard_sdk}" "")
add_custom_target(scpp_standard_sdk ALL DEPENDS "${standard_sdk}/selection.json")

# Explicit qualification only. Never replace the standard selection.
set(ordered_sdk "${CMAKE_CURRENT_BINARY_DIR}/ordered-hash-sdk")
publish_collection_sdk("${ordered_sdk}" "${CMAKE_CURRENT_SOURCE_DIR}/experiments/ordered_hash/hash.phs" --ordered-hash)
add_custom_target(scpp_ordered_hash_sdk DEPENDS "${ordered_sdk}/selection.json")

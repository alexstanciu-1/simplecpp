# The compiler consumes published declarations and layout facts, never the runtime archive.
set(SCPP_STRING_PROVIDER_BACKEND cpp CACHE STRING "Backend for the authored string storage unit")
set_property(CACHE SCPP_STRING_PROVIDER_BACKEND PROPERTY STRINGS cpp llvm)
if(NOT SCPP_STRING_PROVIDER_BACKEND MATCHES "^(cpp|llvm)$")
  message(FATAL_ERROR "SCPP_STRING_PROVIDER_BACKEND must be cpp or llvm")
endif()
set(string_source "${CMAKE_CURRENT_SOURCE_DIR}/runtime_next/string")
set(string_dir "${CMAKE_CURRENT_BINARY_DIR}/string-storage/${SCPP_STRING_PROVIDER_BACKEND}")
set(string_header "${string_dir}/authored_string.inc")
set(string_outputs "${string_header}")
if(SCPP_STRING_PROVIDER_BACKEND STREQUAL "llvm")
  list(APPEND string_outputs "${string_dir}/authored_string.ll")
endif()
add_custom_target(scpp_string_provider
  COMMAND ${CMAKE_COMMAND} -E env SCPP_COMPACT_BUFFER=1 "${PHP_EXECUTABLE}"
    "${string_source}/production.php" "${SCPP_STRING_PROVIDER_BACKEND}" "${string_dir}" "${native_facts}"
  BYPRODUCTS ${string_outputs}
  DEPENDS scpp_compiler_publication scpp_runtime_publication
  VERBATIM)
add_dependencies(scpp_runtime scpp_string_provider)
target_include_directories(scpp_runtime BEFORE PRIVATE "${string_dir}")
if(SCPP_STRING_PROVIDER_BACKEND STREQUAL "llvm")
  set_source_files_properties("${string_dir}/authored_string.ll" PROPERTIES
    LANGUAGE CXX COMPILE_OPTIONS "-x;ir;-Wno-unused-command-line-argument;-Wno-override-module")
  target_sources(scpp_runtime PRIVATE "${string_dir}/authored_string.ll")
endif()

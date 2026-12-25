# Stage ordinary compiler sources separately so the full compiler's generated catalog stays intact.
file(COPY "${ROOT}/compiler" DESTINATION "${OUT}"
  PATTERN "tests" EXCLUDE PATTERN "generated" EXCLUDE PATTERN "docs" EXCLUDE)
file(COPY "${ROOT}/tools/api_generator/php" DESTINATION "${OUT}/tools/api_generator")
file(COPY "${ROOT}/tools/layout_probe/probe.py" "${ROOT}/tools/layout_probe/qualification.py" "${ROOT}/tools/layout_probe/argument_order.cpp"
  DESTINATION "${OUT}/tools/layout_probe")
file(READ "${ROOT}/runtime/metadata/publication.json" profile)
# Boxed layouts have no physical provider in the scalar build.
string(JSON profile REMOVE "${profile}" boxed)
string(JSON profile REMOVE "${profile}" cli_helpers mixed_arguments)
string(JSON profile REMOVE "${profile}" cli_helpers arguments)
string(JSON profile REMOVE "${profile}" cli_helpers environment)
string(JSON count LENGTH "${profile}" carriers specializations)
while(count GREATER 0)
  math(EXPR count "${count} - 1")
  string(JSON payload GET "${profile}" carriers specializations ${count} payload)
  if(payload MATCHES "^(mixed|dynamic)$")
    string(JSON profile REMOVE "${profile}" carriers specializations ${count})
  endif()
endwhile()
set(PUBLICATION "${OUT}/compiler-publication.json")
file(WRITE "${PUBLICATION}" "${profile}")
set(GENERATOR "${ROOT}/tools/api_generator/generate.php")
set(METADATA "${ROOT}/runtime/metadata/runtime.json")
set(FACTS "${OUT}/layout/facts.json")
set(CONTEXT "${OUT}/layout/context.json")
set(OUTPUT "${OUT}/compiler/generated")
include("${ROOT}/cmake/PublishCompiler.cmake")

# Reuse the physical core templates without generating the standard runtime.
configure_file("${ROOT}/tools/api_generator/templates/core/physical_storage.cpp.tpl"
  "${OUT}/primitives/scpp/detail/physical_storage.hpp" COPYONLY)
configure_file("${ROOT}/tools/api_generator/templates/ownership/application_control.cpp.tpl"
  "${OUT}/primitives/scpp/owner_access.hpp" COPYONLY)
configure_file("${ROOT}/runtime_next/metadata/ownership.json"
  "${OUT}/compiler/host/ownership.json" COPYONLY)

# Publish just the common physical descriptor and typed range operations.
# The vector storage owner is supplied separately by the full SDK.
set(SEQUENCE "${ROOT}/runtime/src/sequence")
file(READ "${SEQUENCE}/element_layout.inc" layout)
file(READ "${SEQUENCE}/collection_operations.hpp" placement)
file(READ "${SEQUENCE}/vector_element_layout.hpp" operations)
string(REPLACE "#include \"shared_vector_storage.hpp\"" "" operations "${operations}")
string(REPLACE "#include \"collection_operations.hpp\"" "" operations "${operations}")
file(WRITE "${OUT}/primitives/scpp/detail/element_layout.hpp"
  "#pragma once\n${placement}\nnamespace scpp::detail {\n${layout}}\n${operations}")
file(READ "${ROOT}/runtime_next/string/boot.hpp" failure)
file(WRITE "${OUT}/primitives/scpp/detail/buffer_boot.hpp"
  "#pragma once\n#define SCPP_BUFFER_OWNER_ONLY\n#define SCPP_BUFFER_PHYSICAL_OWNERS\n#include <scpp/ownership.hpp>\n#include <new>\n#include <scpp/detail/element_layout.hpp>\n${failure}\nnamespace scpp_ir { using sequence_layout = scpp::detail::element_layout; }\n")

# Keep private string preparation on the staged compiler and its scalar catalog.
foreach(part private_unit.php publish.php optimization.php bridge.inc client.inc facade.inc)
  configure_file("${ROOT}/runtime_next/string/${part}" "${OUT}/runtime_next/string/${part}" COPYONLY)
endforeach()

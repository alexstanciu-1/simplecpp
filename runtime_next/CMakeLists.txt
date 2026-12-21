# Optional SDK publications. Keep native probes out of ordinary application builds.
function(scpp_qualify_abi profile)
  set(dir "${CMAKE_CURRENT_BINARY_DIR}/${profile}")
  add_custom_command(OUTPUT "${dir}/abi.json"
    COMMAND ${CMAKE_COMMAND} -E make_directory "${dir}"
    COMMAND "${PHP_EXECUTABLE}" "${CMAKE_CURRENT_SOURCE_DIR}/qualify.php" "${profile}" "${dir}/abi.json" "${CMAKE_CXX_COMPILER}" ${ARGN}
    DEPENDS qualify.php metadata/${profile}.json ${ARGN}
    DEPFILE "${dir}/probe.d"
    VERBATIM)
  add_custom_target(scpp_abi_${profile} DEPENDS "${dir}/abi.json")
endfunction()
scpp_qualify_abi(core)
if(SCPP_ENABLE_MYSQLI)
  add_library(scpp_abi_bind STATIC EXCLUDE_FROM_ALL native/bind.cpp)
  target_link_libraries(scpp_abi_bind PRIVATE PkgConfig::SDK_mysqli)
  scpp_qualify_abi(mysql "$<TARGET_FILE:scpp_abi_bind>" "${SCPP_LIB_mariadb}")
endif()

#!/bin/bash
# Stage host sources or publish a selected Runtime 2 SDK.
set -eu
php_driver=${SCPP_PHP_EXECUTABLE:-php8.5}
cd "$(dirname "$0")/.."
dest=$(realpath -m "${1:?expected a new staging directory}")
shift
install_root=
sdk_target=linux-x86_64
if [[ ${1:-} == --target=* ]]; then
  sdk_target=${1#--target=}
  shift
fi
with_webview=false
if [[ ${1:-} == --with-webview-provider ]]; then
  if [[ "$sdk_target" != windows-x86_64 || $# != 1 ]]; then
    echo '--with-webview-provider requires a Windows source stage' >&2
    exit 1
  fi
  with_webview=true
  shift
fi
sdk_profile=()
activate_boxed=false
activate_wide=false
activate_async=false
activate_workers=false
pcre2_input=()
if (( $# )) && [[ ${!#} == --threaded-workers ]]; then
  activate_workers=true
  set -- "${@:1:$#-1}"
fi
if (( $# )) && [[ ${!#} == --pcre2-input=* ]]; then
  pcre2_input=("${!#}")
  set -- "${@:1:$#-1}"
fi
selection=${1:-}
if (( $# )); then
  shift
  case "$selection" in
    --cooperative-async)
      if (( $# == 0 )) || [[ $# -eq 1 && "$1" == --profile=* ]]; then
        sdk_profile=("$@")
        activate_async=true
      elif [[ $# -eq 1 && "$1" == --boxed-sdk ]]; then
        activate_boxed=true
        activate_async=true
      fi
      ;;
    --boxed-sdk)
      if [[ ${1:-} == --wide ]]; then
        activate_wide=true
        shift
      fi
      if (( $# == 0 )); then
        activate_boxed=true
      elif [[ $# -eq 1 && "$1" == --cooperative-async ]]; then
        activate_boxed=true
        activate_async=true
      fi
      ;;
  esac
  if ! $activate_boxed && ! $activate_async; then
    echo 'Usage: stage.sh NEW_DIRECTORY [--target=ID] [--with-webview-provider | --boxed-sdk [--wide] [--cooperative-async] [--pcre2-input=/absolute/input.json] | --cooperative-async [--profile=BOXED_PROFILE | --boxed-sdk]] [--threaded-workers]' >&2
    exit 1
  fi
  if $activate_boxed; then
    sdk_profile=(--profile=private-boxed-packed-history-proof-v1)
  fi
  if $activate_async; then
    sdk_profile+=(--cooperative-async)
  fi
fi
if (( ${#pcre2_input[@]} )) && ! $activate_wide; then
  echo '--pcre2-input requires --boxed-sdk --wide' >&2
  exit 1
fi
if $activate_boxed || $activate_async || $activate_workers; then
  if [[ -e "$dest" || -L "$dest" ]]; then
    echo "Expected a new SDK directory: $dest" >&2
    exit 1
  fi
  install_root=$(mktemp -d -- "$(dirname "$dest")/.scpp-sdk.XXXXXXXX")
  trap 'rm -rf -- "$install_root"' EXIT
  install_dest="$dest"
  dest="$install_root/sdk"
fi
mkdir "$dest"
install -m 755 runtime_2/scpp "$dest/scpp"
install -m 755 runtime_2/selector/scpp-selector "$dest/scpp-selector"
rsync -a --include='/05_backend/emit_llvm/program.php' --include='/05_backend/emit_llvm/bundle.php' \
  --include='/05_backend/emit_llvm/structured.php' --exclude='/05_backend/emit_llvm/*' \
  --exclude='/05_backend/emit_cpp/' --exclude=/generated/ --exclude=/tests/ --exclude=/docs/ \
  --include='*/' --include='*.php' --include='*.json' --exclude='*' compiler/ "$dest/compiler/"
install -m 644 runtime_2/frontend-profile "$dest/compiler/host/frontend-profile"
install -m 644 runtime_2/selector/skip.phs "$dest/compiler/host/selector-skip.phs"
cp compiler/tests/compiler_capabilities/libraries/generics.sh "$dest/legacy_generics.sh"
cp compiler/tests/compiler_capabilities/unified_composition/runtime_composition/permutations/ops.phs "$dest/permutations.phs"
cp compiler/tests/compiler_capabilities/standard_collections/json_scalars.phs "$dest/json_scalars.phs"
cp compiler/tests/fixtures/lowered_ir/exception_field/main.phs "$dest/exception_field.phs"
cp compiler/tests/fixtures/lowered_ir/hash_record_mixed/main.phs "$dest/hash_record_mixed.phs"
cp runtime_2/json_checks.py runtime_2/result_checks.py runtime_2/nullable_checks.py runtime_2/nullable_hash_checks.py runtime_2/nullable_vector_checks.py runtime_2/measure_nullable_vector.py runtime_2/rehearsal_checks.py runtime_2/composition_checks.py runtime_2/record_checks.py runtime_2/scalar_checks.py runtime_2/measure_hash.py runtime_2/hash_checks.py runtime_2/factory_checks.py runtime_2/measure_vector.py runtime_2/vector_checks.py runtime_2/generic_checks.py runtime_2/managed_checks.py runtime_2/text_checks.py runtime_2/check.py runtime_2/failure_checks.py runtime_2/buffer_checks.py runtime_2/owned_probe.php "$dest/"
cp runtime_2/collection_reset_checks.py "$dest/"
cp runtime_2/qualification/rollback.py "$dest/"
mkdir "$dest/runtime_2"
cp runtime_2/module.json runtime_2/numeric.module.json "$dest/runtime_2/"
"$php_driver" runtime_2/platform/publish.php "$dest" "$sdk_target"
if $activate_wide; then with_webview=true; fi
"$php_driver" runtime_2/platform/install_services.php "$dest" "$with_webview"
cp -r runtime_2/collections "$dest/runtime_2/"
cp -r runtime_2/string runtime_2/publish_text.php runtime_2/publish_text_archive.php runtime_2/json runtime_2/publish_json.php runtime_2/publish_json_structural.php runtime_2/publish_json_document.php runtime_2/filesystem runtime_2/publish_filesystem.php runtime_2/fields runtime_2/publish_fields.php runtime_2/datetime runtime_2/publish_datetime_utc.php runtime_2/publish_datetime_clock.php runtime_2/publish_datetime_date.php runtime_2/publish_datetime_strtotime.php "$dest/"
if [[ "$sdk_target" == windows-x86_64 ]]; then
  cp runtime_2/platform/windows/{utf8.manifest,companion_input.php} "$dest/runtime_2/platform/windows/"
  cp runtime_2/platform/windows/tools/install.php "$dest/install_windows.php"
  cp runtime_2/platform/windows/tools/generator_publication.php "$dest/compiler/host/"
  cp runtime_2/platform/windows/boxed_number_abi.c "$dest/json/"
  cp runtime_2/platform/windows/utc_abi.c "$dest/datetime/"
  cp runtime_2/platform/windows/clock_error.phs "$dest/datetime/"
  cp runtime_2/platform/windows/clock.c "$dest/datetime/clock_abi.c"
  cp runtime_2/platform/windows/{lexical,platform,error}.phs runtime_2/platform/windows/{error.json,snapshot.c} "$dest/filesystem/"
elif [[ "$sdk_target" == macos-arm64 ]]; then
  cp runtime_2/platform/apple/filesystem_abi.c "$dest/filesystem/"
  cp runtime_2/platform/apple/clock.c "$dest/datetime/clock_abi.c"
fi
cp -r runtime_2/form runtime_2/publish_form.php "$dest/"
cp -r runtime_2/process runtime_2/publish_process_peak_rss.php "$dest/"
cp -r runtime_2/regex runtime_2/publish_regex.php "$dest/"
cp runtime/src/regex/grapheme_pattern.inc "$dest/regex/"
cp tools/unicode/LICENSE.txt "$dest/regex/LICENSE.unicode.txt"
cp -r runtime_2/query runtime_2/publish_query.php "$dest/"
cp runtime_next/src/fields/queries.phs "$dest/query/typed.phs"
cp -r runtime_2/io runtime_2/publish_io.php "$dest/"
if [[ "$sdk_target" == windows-x86_64 ]]; then
  cp runtime_2/platform/windows/{child.c,shell_abi.c,process_path.phs,launch_error.phs} "$dest/process/"
  cp runtime_2/platform/windows/io_abi.c "$dest/io/abi.c"
  cp runtime_2/platform/windows/{unix_endpoint.c,unix_listener.h} "$dest/io/"
fi
cp -r runtime_2/ui runtime_2/webview runtime_2/publish_ui.php "$dest/"
if [[ "$sdk_target" == windows-x86_64 ]]; then
  cp runtime_2/platform/windows/{ui.c,ui_probe.c} "$dest/ui/"
  if $with_webview; then
    cp runtime_2/platform/windows/{webview.c,webview_json.h,webview_assets.h,webview_profile.h,path.h} "$dest/webview/"
  fi
fi
cp -r runtime_2/fcgi runtime_2/publish_fcgi.php "$dest/"
cp "$dest/process/process_path.phs" "$dest/fcgi/"
if [[ "$sdk_target" == windows-x86_64 ]]; then
  cp runtime_2/platform/windows/{fcgi_windows.h,fcgi_probe.c,unix_listener.h} "$dest/fcgi/"
fi
cp -r runtime_2/curl runtime_2/publish_curl.php "$dest/"
cp -r runtime_2/mysqli runtime_2/publish_mysqli.php "$dest/"
cp -r runtime_2/workers runtime_2/publish_worker_probe.php "$dest/"
cp -r runtime_2/cooperative runtime_2/publish_cooperative.php "$dest/"
cp "$dest/datetime/clock_error.phs" "$dest/cooperative/"
cp runtime_2/publish_sparse_cursor.php "$dest/"
awk -v capacity=runtime_2/qualification/sparse/capacity.phs '
  /public function next_live\(/ {
    while ((getline line < capacity) > 0) print line
    close(capacity)
  }
  { sub(/^export data struct SparseProbe/, "data struct SparseProbe"); print }
' compiler/tests/compiler_capabilities/rt2/provider/table.phs > "$dest/sparse-cursor-source.phs"
if [[ -d runtime/src/datetime/timelib ]]; then
  mkdir "$dest/datetime/timelib"
  cp runtime/src/datetime/timelib/{utc.cpp,dow.cpp,timelib.h,timelib_private.h,LICENSE.rst,README.md} "$dest/datetime/timelib/"
  cp runtime/src/datetime/timelib/{parse_date.c,parse_posix.c,parse_tz.c,timelib.c,tm2unixtime.c,unixtime2tm.c} "$dest/datetime/timelib/"
  cp runtime/src/datetime/timelib/{fallbackmap.h,timezonedb.h,timezonemap.h} "$dest/datetime/timelib/"
fi
mkdir -p "$dest/tools/api_generator"
cp -r tools/api_generator/php "$dest/tools/api_generator/"
mkdir "$dest/tools/api_generator/templates"
cd tools/api_generator/templates
cp --parents carriers/{peer_equality,carrier_type}.php.tpl collections/{index_read.php.tpl,compiler_iteration.php.tpl,hash.concrete.json,iterator_contract.php.tpl} core/{entry_binding,stringable_contract,type_registry}.php.tpl scalars/{floating_literal_methods,scalar_type,signed_integer}.php.tpl strings/{string_literal_methods,string_index_write,string_cardinality}.php.tpl "$dest/tools/api_generator/templates/"


if [[ -n "$install_root" ]]; then
  "$php_driver" "$dest/compiler/metadata/publish.php" "$dest/compiler/generated" "${sdk_profile[@]}"
  "$php_driver" "$dest/publish_text.php"
  "$php_driver" "$dest/publish_text_archive.php" "$install_root/text-archive" -O2 >/dev/null
  # The Release archive and selection are installed SDK inputs for every local consumer.
  chmod 0644 "$dest"/compiler/generated/text-*.a "$dest"/compiler/generated/text-*.O2.native.json
  "$php_driver" "$dest/publish_sparse_cursor.php" >/dev/null
  "$php_driver" "$dest/publish_query.php" >/dev/null
  if $activate_boxed; then
    "$php_driver" "$dest/publish_form.php" >/dev/null
    "$php_driver" "$dest/publish_json.php"
    "$php_driver" "$dest/publish_json_structural.php"
    "$php_driver" "$dest/publish_filesystem.php"
    "$php_driver" "$dest/publish_fields.php"
  fi
  if $activate_wide; then
    "$php_driver" "$dest/publish_json_document.php"
    "$php_driver" "$dest/publish_json_document.php" --pull-reader
    "$php_driver" "$dest/publish_datetime_utc.php" --activate
    "$php_driver" "$dest/publish_datetime_clock.php" --activate
    "$php_driver" "$dest/publish_datetime_date.php" --activate
    "$php_driver" "$dest/publish_datetime_strtotime.php" --activate
    "$php_driver" "$dest/publish_regex.php" "${pcre2_input[@]}"
    "$php_driver" "$dest/publish_io.php"
    "$php_driver" "$dest/publish_process_peak_rss.php" --activate
    "$php_driver" "$dest/publish_curl.php" --activate
    "$php_driver" "$dest/publish_mysqli.php" --activate
    "$php_driver" "$dest/publish_ui.php" --activate
    "$php_driver" "$dest/publish_ui.php" --activate-webview
    "$php_driver" "$dest/publish_fcgi.php" --activate
  fi
  if $activate_async; then
    "$php_driver" "$dest/publish_cooperative.php" --activate >/dev/null
  fi
  if $activate_workers; then
    "$php_driver" "$dest/publish_worker_probe.php" --activate >/dev/null
    rm -rf "$dest/worker-probe-build"
  fi
  mv -Tn -- "$dest" "$install_dest"
  if [[ -e "$dest" ]]; then
    echo "SDK directory appeared during publication: $install_dest" >&2
    exit 1
  fi
fi

#!/bin/bash
# Stage just host sources. Catalog publication runs on the destination machine.
set -eu
cd "$(dirname "$0")/.."
dest=$(realpath -m "${1:?expected a new staging directory}")
mkdir "$dest"
install -m 755 runtime_2/scpp "$dest/scpp"
rsync -a --include='/05_backend/emit_llvm/program.php' --include='/05_backend/emit_llvm/bundle.php' \
  --include='/05_backend/emit_llvm/structured.php' --exclude='/05_backend/emit_llvm/*' \
  --exclude='/05_backend/emit_cpp/' --exclude=/generated/ --exclude=/tests/ --exclude=/docs/ \
  --include='*/' --include='*.php' --include='*.json' --exclude='*' compiler/ "$dest/compiler/"
cp compiler/tests/compiler_capabilities/libraries/generics.sh "$dest/legacy_generics.sh"
cp compiler/tests/compiler_capabilities/unified_composition/runtime_composition/permutations/ops.phs "$dest/permutations.phs"
cp compiler/tests/compiler_capabilities/standard_collections/json_scalars.phs "$dest/json_scalars.phs"
cp compiler/tests/fixtures/lowered_ir/exception_field/main.phs "$dest/exception_field.phs"
cp runtime_2/json_checks.py runtime_2/result_checks.py runtime_2/nullable_checks.py runtime_2/nullable_hash_checks.py runtime_2/nullable_vector_checks.py runtime_2/measure_nullable_vector.py runtime_2/rehearsal_checks.py runtime_2/composition_checks.py runtime_2/record_checks.py runtime_2/scalar_checks.py runtime_2/measure_hash.py runtime_2/hash_checks.py runtime_2/factory_checks.py runtime_2/measure_vector.py runtime_2/vector_checks.py runtime_2/generic_checks.py runtime_2/managed_checks.py runtime_2/text_checks.py runtime_2/check.py runtime_2/failure_checks.py runtime_2/buffer_checks.py runtime_2/owned_probe.php "$dest/"
mkdir "$dest/runtime_2"
cp runtime_2/module.json runtime_2/numeric.module.json "$dest/runtime_2/"
cp -r runtime_2/collections "$dest/runtime_2/"
cp -r runtime_2/string runtime_2/publish_text.php runtime_2/publish_text_archive.php runtime_2/json runtime_2/publish_json.php runtime_2/filesystem runtime_2/publish_filesystem.php runtime_2/fields runtime_2/publish_fields.php runtime_2/datetime runtime_2/publish_datetime_utc.php runtime_2/publish_datetime_clock.php runtime_2/publish_datetime_date.php "$dest/"
cp -r runtime_2/process runtime_2/publish_process_peak_rss.php "$dest/"
cp -r runtime_2/regex runtime_2/publish_regex.php "$dest/"
cp -r runtime_2/workers runtime_2/publish_worker_probe.php "$dest/"
cp -r runtime_2/cooperative runtime_2/publish_cooperative.php "$dest/"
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
  cp runtime/src/datetime/timelib/{utc.cpp,dow.cpp,timelib.h,timelib_private.h,LICENSE.rst} "$dest/datetime/timelib/"
fi
mkdir -p "$dest/tools/api_generator"
cp -r tools/api_generator/php "$dest/tools/api_generator/"
mkdir "$dest/tools/api_generator/templates"
cd tools/api_generator/templates
cp --parents carriers/{peer_equality,carrier_type}.php.tpl collections/{index_read.php.tpl,compiler_iteration.php.tpl,hash.concrete.json,iterator_contract.php.tpl} core/{entry_binding,stringable_contract,type_registry}.php.tpl scalars/{floating_literal_methods,scalar_type,signed_integer}.php.tpl strings/{string_literal_methods,string_index_write,string_cardinality}.php.tpl "$dest/tools/api_generator/templates/"

#!/bin/bash
# Stage just host sources. Catalog publication runs on the destination machine.
set -eu
cd "$(dirname "$0")/.."
dest=$(realpath -m "${1:?expected a new staging directory}")
mkdir "$dest"
rsync -a --include='/05_backend/emit_llvm/program.php' --include='/05_backend/emit_llvm/bundle.php' \
  --include='/05_backend/emit_llvm/structured.php' --exclude='/05_backend/emit_llvm/*' \
  --exclude=/generated/ --exclude=/tests/ --exclude=/docs/ --include='*/' --include='*.php' --include='*.json' --exclude='*' compiler/ "$dest/compiler/"
cp runtime_2/check.py runtime_2/failure_checks.py runtime_2/buffer_checks.py runtime_2/owned_probe.php "$dest/"
mkdir -p "$dest/tools/api_generator"
cp -r tools/api_generator/php "$dest/tools/api_generator/"
mkdir "$dest/tools/api_generator/templates"
cd tools/api_generator/templates
cp --parents carriers/peer_equality.php.tpl collections/{hash.concrete.json,iterator_contract.php.tpl} core/{entry_binding,stringable_contract,type_registry}.php.tpl scalars/{floating_literal_methods,scalar_type,signed_integer}.php.tpl strings/string_literal_methods.php.tpl "$dest/tools/api_generator/templates/"

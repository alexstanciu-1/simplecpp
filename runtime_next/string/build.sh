#!/usr/bin/env bash
set -euo pipefail
sdk=runtime_next/string
SCPP_COMPACT_BUFFER=1 php "$sdk/package.php" publish "${2:?destination}" "${1:?cpp or llvm}" "${3:-$sdk/src}" "${4:-$sdk/provider.json}"

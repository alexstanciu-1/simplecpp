#!/bin/bash
set -eu
# Use the system C++ ABI for libLLVM and libclang-cpp, separate from the application SDK.
unset CPLUS_INCLUDE_PATH LIBRARY_PATH LD_LIBRARY_PATH
src=$(dirname "$0")
flags=$(llvm-config-18 --cxxflags --ldflags --libs --system-libs)
clang++-18 "$src/worker.cpp" -pthread -O2 $flags -o worker
clang++-18 "$src/frontend.cpp" -O2 -l:libclang-cpp.so.18.1 $flags -o frontend

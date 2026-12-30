FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends software-properties-common ca-certificates \
    && add-apt-repository --yes ppa:ondrej/php && apt-get update \
    && apt-get install -y --no-install-recommends php8.5-cli php8.5-common clang-18 llvm-18 lld-18 \
      ninja-build rsync gcc-13 libc6-dev gcc-aarch64-linux-gnu libc6-dev-arm64-cross

FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends software-properties-common ca-certificates \
    && add-apt-repository --yes ppa:ondrej/php && apt-get update \
    && apt-get install -y --no-install-recommends php8.5-cli php8.5-common clang-18 llvm-18 lld-18 \
      ninja-build rsync gcc-13 libc6-dev jq pkg-config libcurl4-openssl-dev libmariadb-dev \
      libpcre2-dev libfcgi-dev libgtk-3-dev libwebkit2gtk-4.1-dev libjson-glib-dev

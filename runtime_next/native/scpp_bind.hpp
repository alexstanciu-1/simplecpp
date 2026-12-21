#pragma once
#include <mariadb/mysql.h>
#include <stddef.h>

extern "C" int scpp_bind_matches(const MYSQL_BIND* binding, const char* data, size_t size) noexcept;

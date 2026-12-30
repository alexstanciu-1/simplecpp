#include <stdint.h>
#include <mariadb/mysql.h>

int64_t scpp_mysqli_init(void);
void scpp_mysqli_close(int64_t);

#ifdef _WIN32
int64_t scpp_mysqli_query(int64_t, const char *, size_t, int64_t *);
int64_t scpp_mysqli_stmt_prepare(int64_t, const char *, size_t);
int64_t scpp_mysqli_direct_send(int64_t, const char *, size_t);
int64_t scpp_mysqli_batch_column_new(int64_t, int64_t);
int64_t scpp_mysqli_batch_column_text(int64_t, int64_t, const char *, size_t);
void scpp_mysqli_batch_column_drop(int64_t);
#endif

int main(void) {
    const int64_t connection = scpp_mysqli_init();
    if (connection == 0) return 1;
    scpp_mysqli_close(connection);
#ifdef _WIN32
    if (mysql_get_client_version() != MARIADB_PACKAGE_VERSION_ID) return 2;
    const size_t oversized = (size_t)UINT32_MAX + 1;
    int64_t result = -1;
    if (scpp_mysqli_query(0, "", oversized, &result) || result != 0
        || scpp_mysqli_stmt_prepare(0, "", oversized) || scpp_mysqli_direct_send(0, "", oversized)) return 3;
    int64_t batch = scpp_mysqli_batch_column_new('s', 1);
    if (!batch) return 4;
    int64_t accepted = scpp_mysqli_batch_column_text(batch, 0, "", oversized);
    scpp_mysqli_batch_column_drop(batch);
    if (accepted) return 5;
#endif
    return mysql_get_client_version() < 30000;
}

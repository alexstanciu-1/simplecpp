#include <stdint.h>
#include <mariadb/mysql.h>

int64_t scpp_mysqli_init(void);
void scpp_mysqli_close(int64_t);

int main(void) {
    const int64_t connection = scpp_mysqli_init();
    if (connection == 0) return 1;
    scpp_mysqli_close(connection);
    return mysql_get_client_version() < 30000;
}

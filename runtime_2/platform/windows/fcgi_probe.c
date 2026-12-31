#include <stdint.h>
#include <fcgiapp.h>

int64_t scpp_fcgi_host_listen(const char *, uint64_t *, uint64_t *, int64_t *);
int64_t scpp_fcgi_host_ready(int64_t, int64_t, int64_t *);
void scpp_fcgi_host_close(int64_t, const char *, uint64_t, uint64_t);

int main(void)
{
    uint64_t device, inode;
    int64_t error;
    const char *path = "probe.sock";
    int64_t listener = scpp_fcgi_host_listen(path, &device, &inode, &error);
    if (listener < 0 || error) return 1;
    int64_t status = scpp_fcgi_host_ready(listener, 0, &error);
    scpp_fcgi_host_close(listener, path, device, inode);
    return status || error;
}

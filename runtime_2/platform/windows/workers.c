#include <stdint.h>
#include <stddef.h>

#if !defined(_WIN64) || !defined(_M_X64)
#error Expected Windows x64
#endif

#if __STDC_HOSTED__
#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <process.h>
#include <errno.h>
#include <stdlib.h>
#else
typedef void *HANDLE;
typedef unsigned long DWORD;
typedef struct { void *Ptr; } SRWLOCK;
typedef struct { void *Ptr; } CONDITION_VARIABLE;
#define ALL_PROCESSOR_GROUPS 0xffff
#define INFINITE 0xffffffffUL
#define WAIT_OBJECT_0 0
#define EPERM 1
#define EAGAIN 11
#define EINVAL 22
#define EACCES 13
#define ENOMEM 12
int *_errno(void);
#define errno (*_errno())
void *malloc(size_t);
void free(void *);
uintptr_t __cdecl _beginthreadex(void *, unsigned, unsigned (__stdcall *)(void *), void *, unsigned, unsigned *);
__declspec(dllimport) DWORD __stdcall GetActiveProcessorCount(unsigned short);
__declspec(dllimport) DWORD __stdcall WaitForSingleObject(HANDLE, DWORD);
__declspec(dllimport) int __stdcall CloseHandle(HANDLE);
__declspec(dllimport) DWORD __stdcall GetLastError(void);
__declspec(dllimport) void __stdcall InitializeSRWLock(SRWLOCK *);
__declspec(dllimport) void __stdcall AcquireSRWLockExclusive(SRWLOCK *);
__declspec(dllimport) void __stdcall ReleaseSRWLockExclusive(SRWLOCK *);
__declspec(dllimport) void __stdcall InitializeConditionVariable(CONDITION_VARIABLE *);
__declspec(dllimport) int __stdcall SleepConditionVariableSRW(CONDITION_VARIABLE *, SRWLOCK *, DWORD, DWORD);
__declspec(dllimport) void __stdcall WakeConditionVariable(CONDITION_VARIABLE *);
__declspec(dllimport) void __stdcall WakeAllConditionVariable(CONDITION_VARIABLE *);
#endif

// The authored WorkerFrame owns stable, padded storage. Win32 uses the first word.
typedef struct { SRWLOCK lock; uint64_t padding[4]; } worker_mutex;
typedef struct { CONDITION_VARIABLE changed; uint64_t padding[5]; } worker_condition;
_Static_assert(sizeof(worker_mutex) == 40 && _Alignof(worker_mutex) == 8 &&
               sizeof(worker_condition) == 48 && _Alignof(worker_condition) == 8, "WorkerFrame slots");
_Static_assert(sizeof(uintptr_t) == 8 && sizeof(HANDLE) == 8 && EAGAIN == 11 && EPERM == 1, "worker ABI");

int64_t scpp_windows_online_count(int selector)
{
    if (selector != 0) return -1;
    DWORD count = GetActiveProcessorCount(ALL_PROCESSOR_GROUPS);
    return count ? (int64_t)count : -1;
}

typedef void *(*worker_entry)(void *);
typedef struct { worker_entry entry; void *frame; } launch;

// The generated entry returns a pointer. The UCRT requires a 32-bit exit code.
static unsigned __stdcall run_worker(void *arg)
{
    launch start = *(launch *)arg;
    free(arg);
    start.entry(start.frame);
    return 0;
}

int scpp_windows_worker_thread_start(uintptr_t *out, void *attributes, worker_entry entry, void *frame)
{
    if (!out || attributes || !entry) return EINVAL;
    launch *start = malloc(sizeof *start);
    if (!start) return EAGAIN;
    start->entry = entry;
    start->frame = frame;
    uintptr_t thread = _beginthreadex(NULL, 0, run_worker, start, 0, NULL);
    if (!thread) {
        int error = errno;
        free(start);
        if (error == ENOMEM || !error) return EAGAIN;
        return error == EACCES ? EPERM : error;
    }
    *out = thread;
    return 0;
}

int scpp_windows_worker_thread_join(uintptr_t thread, void **result)
{
    if (!thread || result) return EINVAL;
    HANDLE handle = (HANDLE)thread;
    if (WaitForSingleObject(handle, INFINITE) != WAIT_OBJECT_0) return (int)GetLastError();
    return CloseHandle(handle) ? 0 : (int)GetLastError();
}

int scpp_windows_worker_mutex_init(worker_mutex *mutex, void *attributes)
{
    if (!mutex || attributes) return EINVAL;
    InitializeSRWLock(&mutex->lock);
    return 0;
}

int scpp_windows_worker_mutex_lock(worker_mutex *mutex)
{
    AcquireSRWLockExclusive(&mutex->lock);
    return 0;
}

int scpp_windows_worker_mutex_unlock(worker_mutex *mutex)
{
    ReleaseSRWLockExclusive(&mutex->lock);
    return 0;
}

int scpp_windows_worker_condition_init(worker_condition *condition, void *attributes)
{
    if (!condition || attributes) return EINVAL;
    InitializeConditionVariable(&condition->changed);
    return 0;
}

int scpp_windows_worker_condition_park(worker_condition *condition, worker_mutex *mutex)
{
    return SleepConditionVariableSRW(&condition->changed, &mutex->lock, INFINITE, 0) ? 0 : (int)GetLastError();
}

int scpp_windows_worker_condition_wake_one(worker_condition *condition)
{
    WakeConditionVariable(&condition->changed);
    return 0;
}

int scpp_windows_worker_condition_wake_all(worker_condition *condition)
{
    WakeAllConditionVariable(&condition->changed);
    return 0;
}

// SRW locks and condition variables have no destruction operation.
int scpp_windows_worker_mutex_destroy(worker_mutex *mutex) { return mutex ? 0 : EINVAL; }
int scpp_windows_worker_condition_destroy(worker_condition *condition) { return condition ? 0 : EINVAL; }

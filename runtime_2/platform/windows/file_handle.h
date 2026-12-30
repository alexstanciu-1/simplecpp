#ifndef SCPP_WINDOWS_FILE_HANDLE_H
#define SCPP_WINDOWS_FILE_HANDLE_H

#include "path.h"

#if !__STDC_HOSTED__
typedef void *HANDLE;
#define INVALID_HANDLE_VALUE ((HANDLE)(intptr_t)-1)
#define FILE_READ_ATTRIBUTES 0x80
#define FILE_SHARE_READ 1
#define FILE_SHARE_WRITE 2
#define FILE_SHARE_DELETE 4
#define OPEN_EXISTING 3
#define FILE_FLAG_BACKUP_SEMANTICS 0x02000000
#define FILE_FLAG_OPEN_REPARSE_POINT 0x00200000
#define FILE_ATTRIBUTE_DIRECTORY 0x10
#define FILE_ATTRIBUTE_DEVICE 0x40
#define FILE_ATTRIBUTE_REPARSE_POINT 0x400
#define IO_REPARSE_TAG_SYMLINK 0xa000000cUL
#define ERROR_ARITHMETIC_OVERFLOW 534
typedef enum { FileDispositionInfo = 4, FileAttributeTagInfo = 9, FileFullDirectoryInfo = 14 } FILE_INFO_BY_HANDLE_CLASS;
typedef struct { DWORD FileAttributes, ReparseTag; } FILE_ATTRIBUTE_TAG_INFO;
typedef struct { DWORD dwLowDateTime, dwHighDateTime; } FILETIME;
typedef struct _BY_HANDLE_FILE_INFORMATION {
    DWORD dwFileAttributes;
    FILETIME ftCreationTime, ftLastAccessTime, ftLastWriteTime;
    DWORD dwVolumeSerialNumber, nFileSizeHigh, nFileSizeLow, nNumberOfLinks, nFileIndexHigh, nFileIndexLow;
} BY_HANDLE_FILE_INFORMATION;
struct _SECURITY_ATTRIBUTES;
__declspec(dllimport) HANDLE __stdcall CreateFileW(const WCHAR *, DWORD, DWORD, struct _SECURITY_ATTRIBUTES *,
                                                  DWORD, DWORD, HANDLE);
__declspec(dllimport) BOOL __stdcall GetFileInformationByHandle(HANDLE, BY_HANDLE_FILE_INFORMATION *);
__declspec(dllimport) BOOL __stdcall GetFileInformationByHandleEx(HANDLE, FILE_INFO_BY_HANDLE_CLASS, void *, DWORD);
__declspec(dllimport) BOOL __stdcall CloseHandle(HANDLE);
#endif

#endif

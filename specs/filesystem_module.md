# Filesystem module

Doc Status: normative

Selecting `filesystem` in the root manifest's `dependencies.runtime.modules` enables filesystem calls. PHP source has the PHP names below. C++ source has the general names by default. Setting the root manifest boolean `general_api` to `true` additionally enables general filesystem names in PHP, JS and Python source throughout the project. The default is `false`. The same visibility applies to calls, qualified lookups and function imports. JS and Python have no native filesystem aliases in this publication.

Each path and byte buffer below is a `string`. Each offset, size and timestamp is an `int`. For a general return type `result<T>`, the corresponding PHP return type is `result_or_false<T>`. Use the result protocol's `is_success` guard to distinguish a successful empty string, zero or empty vector from failure. Other return types are identical on both surfaces.

The desktop Runtime 2 contract covers Linux, macOS and Windows. The
[qualification matrix](planning/v0.2_release/multiplatform/support_matrix.tsv)
records the tested combinations. The published Alpha targets Linux.
POSIX paths preserve native bytes. Ordinary Windows paths use UTF-8,
accept either separator and return forward slashes. Explicit Windows
namespace paths retain their native separator rules. File contents
remain byte strings on every target.

Desktop Runtime 2 reports native lookup failures from `fs_size`,
`fs_mtime` and `fs_file_stamp` through a failed result containing a
[SystemException](exceptions_v0_2.md). Native lock and pin failures use
the same error channel. This also covers native failures during
`fs_realpath`, directory enumeration in `fs_scan`, reservation or sealing
in `fs_stage`, and opening, reading or writing files in `fs_get` and
`fs_put`. Native failures in `fs_read_snapshot` use the same channel.
Stale snapshot observations remain ordinary checked failures.
Capture the failure before cleanup. A later close or unlink
cannot replace the original error. Invalid inputs such as embedded NUL
remain ordinary checked failures. The PHP aliases retain their false
sentinels. For example, a missing parent directory during
lookup or lock open has status `SystemStatus::NotFound` and carries
POSIX `ENOENT` or the original Windows path error. A missing pin remains
a successful absent handle. Nonblocking lock contention returns successful
`false`.

Each metadata operation follows symlinks and observes the path once.
Only `fs_size` requires a regular file. Its rejection of a directory
after a successful lookup is an ordinary error. An embedded NUL is also
an ordinary argument error. The two scalar operations retain the empty
error filename and line zero. Their PHP aliases still return the false
sentinel on failure. Failed extraction leaves the prior output intact.

| General operation | PHP spelling | General result and contract |
| --- | --- | --- |
| `fs_get(path)` | `file_get_contents` | `result<string>` containing the exact bytes. |
| `fs_put(path, data)` | `file_put_contents` | `result<int>` containing bytes written after close. Creates or truncates with an existing parent. |
| `fs_copy(source, destination)` | `copy` | `bool`. Copies file contents, overwriting an existing file. |
| `fs_rename(source, destination)` | `rename` | `bool`. Host rename semantics. |
| `fs_remove(path)` | `unlink` | `bool`. General removal accepts an entry including an empty directory. PHP unlink removes a file or link and rejects a directory. Missing entries fail. |
| `fs_mkdir(path)` | `mkdir` | `bool`. Creates one directory level. An existing directory fails. |
| `fs_touch(path)` | `touch` | `bool`. Updates modification time or creates a missing file, preserving existing contents. |
| `fs_rmdir(path)` | `rmdir` | `bool`. Removes an empty directory. Regular files and directory symlinks fail. |
| `fs_exists(path)`, `fs_is_file(path)`, `fs_is_dir(path)` | `file_exists`, `is_file`, `is_dir` | `bool`. Inspect the target, following symlinks. |
| `fs_is_link(path)` | `is_link` | `bool`. Inspects the entry itself, including a dangling symlink. |
| `fs_basename(path)`, `fs_dirname(path)` | `basename`, `dirname` | `string`. Lexical filename or parent under host path rules. On POSIX, basename of `a/` and dirname of `leaf` are empty. |
| `fs_realpath(path)` | `realpath` | `result<string>`. Canonical absolute path of an existing target. |
| `fs_size(path)`, `fs_mtime(path)` | `filesize`, `filemtime` | `result<int>`. File size in bytes and modification time in whole Unix seconds, respectively. |
| `fs_file_stamp(path)` | — | `result<file_stamp>`. The `mtime` and `size` fields hold whole Unix seconds and a nonnegative byte size from one OS metadata call. The call follows symlinks. |
| `fs_scan(path)` | `scandir` | `result<vector<string>>`. Actual child names in ascending byte order, omitting the synthetic dot entries. Enumeration failure discards the partial listing. |
| `fs_stage(directory)` | — | `result<string>`. Exclusively reserves an empty file in the supplied directory. The caller owns cleanup. |
| `fs_is_windows()` | — | `bool`. Reports Windows path semantics on the compiled target. |
| `fs_read_snapshot(path, expected_mtime, expected_size)` | — | `result<string>`. Checked read as specified below. |

These signatures give the supported arities. OS path operations reject embedded NUL through their declared failure channel. Lexical filename and parent operations accept the full path string including embedded NUL. Predicates return false on lookup failure.

A snapshot requires a regular file, a nonnegative representable size and a matching whole-second modification time. The final path component must not be a symlink. The read checks file identity, size and modification time across the initial path lookup, opened descriptor, and final descriptor and path observations. It reads at most one byte beyond the expected size to detect growth. It closes the descriptor on success and failure. Edits preserving identity, size and whole-second modification time can pass these checks.

Use the fields from one `fs_file_stamp` result as the expected metadata
for a checked read. A stamp can become stale before the read starts.

## Read-only file pins

`fs_pin_open(path): result<file_pin_handle>` opens a regular file for reading with a non-inheritable Windows handle or a close-on-exec POSIX descriptor. A missing path yields a successful empty handle. A final symlink, nonregular file or other open failure yields an error. `fs_pin_present(pin)` reports whether the handle owns an open descriptor.

`fs_pin_read(pin): result<string>` reads from byte zero on that descriptor on each call. An empty handle gives an error. `fs_pin_matches(pin, path): bool` compares the opened file identity against the directory entry without following a final symlink. An empty pin matches an absent path. A pin identifies a file across renames. In-place writes to the same file can change the bytes.

Copies share one pin. Its final release closes the descriptor, including during exception unwinding. On Windows, removing a pinned file can leave deletion pending until the last handle closes. A directory containing that entry may remain nonempty until then.

Snapshots and pins use device and inode on POSIX. The Windows provider compares the volume serial and file identifier and reports failure if the identifier cannot be represented without truncation.

## Advisory file locks

The general operations use an opaque `file_lock_handle`. Copies alias the same token. Callers serialize operations on a shared token. Desktop providers support nonblocking advisory locks on regular files. Participants must use a stable file identity and keep the lock file in place. Release leaves the file and its contents intact.

| General signature | Effect |
| --- | --- |
| `fs_lock_empty(): file_lock_handle` | Creates a fresh empty token on every platform. |
| `fs_lock_try(file_lock_handle &$out, string path, bool shared = false): result<bool>` | Takes a writable named local or parameter. Acquisition returns true and replaces only that slot. Earlier aliases of its previous token remain empty or released. Contention returns a successful false. A held output, invalid path, open failure or other OS failure gives a checked error. Both contention and error preserve the output. |
| `fs_lock_wait(file_lock_handle &$out, string path, bool shared): result<bool>` | Waits for the requested lock, retrying interrupted waits. Either mode may create the regular lock file. Shared acquisition opens it read-only. Rejects a final symlink. Returns true on acquisition and preserves the output on failure. The last handle releases the descriptor on scope exit or exception. |
| `fs_lock_release(file_lock_handle h): result<bool>` | Succeeds with true for an empty or released token. Unlocking a held token releases it for all aliases. Unlock failure keeps ownership for retry. If close reports an error after unlock, the token is already released. |
| `fs_lock_transfer(file_lock_handle h): result<file_lock_handle>` | Moves the descriptor into a fresh token, preserving the lock continuously. The old token and all its aliases become released. Transfer from an empty or released token fails. Failure allocating the destination preserves the acquisition. |

For `fs_lock_try`, shared mode opens an existing file read-only, exclusive mode
can create a missing file read/write, and symlinks follow normal open resolution.
`fs_lock_wait` can create the file in either mode and rejects a final symlink.
POSIX file creation is subject to umask. Windows uses the parent directory’s inherited permissions. Contending through a second independent open
follows the same rules within or across processes. An empty path, embedded NUL,
directory, FIFO or missing parent gives a checked error. Lock upgrades are
outside this API.

The final owning token performs nonthrowing cleanup. Windows locks one reserved byte at offset `0x7fffffff00000000` so cooperating owners can still access ordinary file contents. The Windows handle is non-inheritable. POSIX descriptors are close-on-exec. On systems with fork, explicit release or transfer of a live inherited token fails in the child. The child's final reference closes only its descriptor. Explicit parent release unlocks even while a child retains a descriptor.

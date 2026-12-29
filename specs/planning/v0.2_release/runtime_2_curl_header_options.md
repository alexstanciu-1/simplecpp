# Runtime 2 typed curl header options

Doc Status: planning

The activated curl package admits the published `vector<string>` variant of
both `curl_request_setopt` and `curl_setopt` for `CURLOPT_HTTPHEADER`.
The ordinary archive signature uses the existing readonly opaque handle slot,
word selector and readonly `vector<string>` pinned to standard collections.
The previous scalar, transfer and lifecycle generations remain selectable
with their own role inventory. The broader curl module surface still needs
the general reset role, boxed option dispatch and the information roles.

The shared authored owner validates and snapshots ordered header bytes in a
private counted string. NUL separates rows, including an empty row. A failed
validation or staging allocation preserves the previous option. An empty
vector replaces it with an empty list. Reset and close clear it for all
aliases. The synchronous C capture borrows the framed bytes and rebuilds one
local libcurl list per transfer. It releases the list after the easy handle.
A failed append returns `CURLE_OUT_OF_MEMORY` with `curl header allocation
failed`. The configured headers remain available for retry.

## Focused WSL evidence

Base `800326aa15cb4701b4f36c93545781ab94ffdac0`. Package generation
`ed9db4f2c7a5ab2024badbc21ddf208d629e0b0e587ca60766a698596d01f4a7`,
archive `baa5325b745253c237e0207097e2e8a2abc6d6b1221bc147c3116ae31e5c32b9`.
The [header qualifier](../../../runtime_2/qualification/curl/headers/check.py)
compares native preview to the relocated installed launcher in Debug and
Release against a local HTTP receiver. It compares duplicate header order,
caller mutation and release, validation of a later NUL-containing row,
wrong option, replacement, clearing, reset, close and response ownership.
Each successful sequence cleans five easy handles and nine header nodes.
Denying the second append of the first transfer releases its one staged node
after easy cleanup. A retry sends the old headers. Each fault sequence cleans
six easy handles and ten header nodes across its attempts.

A separate Runtime 2 allocation probe denies the second heap allocation
during replacement staging, observes one release and reads the old list from
`finally` while `allocation_failed` propagates. The injected libcurl failure
is compared to native preview. The authored staging allocation probe uses
Runtime 2's allocator and failure transport.

The focused installed link manifests select only the exact curl archive, and
the executables need libcurl and libc. The previous scalar curl generation
`9116db4a6956b6ee2a93eabe7ae1880696a10ca3722f90631efd9e65ee4e4c25`
ran its scalar client and denied the header variant. Restoring the new pin
recovered the warm client. The existing native and installed transfer replay
also passed, including the earlier general and PHP execution archive pins.

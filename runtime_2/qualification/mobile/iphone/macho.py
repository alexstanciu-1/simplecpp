"""Check the thin ARM64 Mach-O files produced by the embedded fixture."""
from struct import unpack_from


def require(condition, message):
    if not condition:
        raise SystemExit(message)


def verify_macho(data, simulator, executable=False):
    require(len(data) >= 32, 'Truncated Mach-O header')
    magic, cpu, subtype, kind, count, size = unpack_from('<6I', data)
    require((magic, cpu, subtype) == (0xfeedfacf, 0x0100000c, 0), 'Expected baseline ARM64 Mach-O')
    require(kind == (2 if executable else 1), 'Wrong Mach-O file type')
    offset = 32
    end = offset + size
    require(end <= len(data), 'Truncated Mach-O load commands')
    versions = []
    for _ in range(count):
        require(offset + 8 <= end, 'Missing Mach-O load command')
        command, length = unpack_from('<II', data, offset)
        require(length >= 8 and length % 8 == 0 and offset + length <= end, 'Invalid load command')
        if command == 0x32:  # LC_BUILD_VERSION
            require(length >= 24, 'Truncated build version')
            versions.append(unpack_from('<II', data, offset + 8))
        offset += length
    require(offset == end, 'Unconsumed Mach-O load commands')
    # PLATFORM_IOSSIMULATOR = 7 and PLATFORM_IOS = 2 share their CPU identity.
    require(versions == [(7 if simulator else 2, 18 << 16)], 'Wrong Apple platform or deployment floor')


def verify_archive(data, simulator):
    """Walk Darwin ar entries in order so repeated names cannot hide an object."""
    require(data.startswith(b'!<arch>\n'), 'Invalid archive magic')
    offset = 8
    members = 0
    while offset < len(data):
        header = data[offset:offset + 60]
        require(header[58:] == b'`\n', 'Invalid archive member header')
        size = header[48:58].strip()
        require(size.isdigit(), 'Invalid archive member size')
        offset += 60
        end = offset + int(size)
        require(end <= len(data), 'Truncated archive member')
        name = header[:16].rstrip()
        if name.startswith(b'#1/'):
            require(name[3:].isdigit() and int(name[3:]) <= end - offset, 'Invalid extended name')
            start = offset
            offset += int(name[3:])
            name = data[start:offset].rstrip(b'\0')
        if name not in (b'__.SYMDEF', b'__.SYMDEF SORTED'):
            verify_macho(data[offset:end], simulator)
            members += 1
        offset = end + end % 2
    require(offset == len(data) and members, 'Incomplete or empty archive')
    return members

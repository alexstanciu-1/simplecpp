"""Common numeric module observations for production and installed SDK consumers."""
import subprocess


def verify_numeric(exe, out, mode, *, ending=b'\n', failure_env=None):
    # Production writes a final line break. The installed SDK writes the exact diagnostic bytes.
    expected = b'-128:-32768:-2147483648:65535:4294967295|-128:65535:65535|-7:-2|48:3|2147483647:1073741823|compound:8|wrap:0:4294967295|promoted:4294967293:4294967293|width:0:14|cmp|unary:-2:4294967295:4294967294|trunc:-12:127|mixed:-37.75:-37.75:-37'
    expected += b'|hash:18087187388830272498:14695981039346656037'
    expected += (b'|arith:14:10:24:6:0|bits:0:14:14:48:3|compare:010011|same:100101'
                 b'|sign:12:-12:-13|wide:17:17|assign:14:12:24:12:0:12:0:12:48:12:17|update:18:19:18:17')
    overflow = b'integer_cast_out_of_range' + ending
    absent = b'carrier_no_value' + ending
    # The fixture selects each operation by cli_argc(), including argv[0].
    for count, (stdout, stderr) in enumerate((
        (expected, b''),
        (expected + b'|retained:-128', overflow),
        (expected + b'|retained:12', b'division_by_zero' + ending),
        (expected + b'|retained:4294967295', overflow),
        (expected + b'|rhs|retained:8', overflow),
        (expected + b'|retained:8', b'shift_count_out_of_range' + ending),
        (expected + b'|retained:127', overflow),
        (b'-9:65535:4294967295', b''),
        (b'', absent),
        (b'-9:', absent),
        (b'-9:65535:', absent),
        (b'conversion edges', b''),
        (b'', overflow),
        (b'', overflow),
        (b'', overflow),
    )):
        observed = subprocess.run([exe, *['arg'] * count], cwd=out, capture_output=True,
                                  env=failure_env if stderr else None, timeout=5)
        assert (observed.returncode, observed.stdout, observed.stderr) == (
            int(bool(stderr)), stdout, stderr), (mode, count, observed)

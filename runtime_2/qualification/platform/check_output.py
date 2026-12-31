"""Qualify the private writable suffix using a disposable native SDK on Linux."""
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[3]
PROVIDER = ROOT / 'runtime_2/platform'

WRITER = r"""
__attribute__((visibility("hidden"))) int64_t scpp_platform_version(unsigned char *out, int64_t room)
{
    if (!room) return 0;
    out[0] = 0xff;
    if (room == 1) return -1;
    if (room == 2) return 3;
    out[1] = 0;
    out[2] = 42;
    return 3;
}
"""

CLIENT = r"""
function exercise_writer(): int {
    $tiny buffer<byte,2>;
    $tiny->construct_next((byte)19);
    if (scpp\native\platform\observed_version($tiny) !== -1) return 1;
    if ($tiny->initialized_count() !== 1 || (int)$tiny->read_initialized(0) !== 19) return 2;
    $tiny->construct_next((byte)27);
    if (scpp\native\platform\observed_version($tiny) !== 0 || $tiny->initialized_count() !== 2) return 3;
    $wide buffer<byte,4,64>;
    $wide->construct_next((byte)11);
    if (scpp\native\platform\observed_version($wide) !== 3 || $wide->initialized_count() !== 4) return 4;
    if ((int)$wide->read_initialized(0) !== 11 || (int)$wide->read_initialized(1) !== 255
        || (int)$wide->read_initialized(2) !== 0 || (int)$wide->read_initialized(3) !== 42) return 5;
    $heap buffer<byte>;
    $heap->grow_to(10);
    if (scpp\native\platform\observed_version($heap) !== 3 || $heap->initialized_count() !== 3) return 6;
    $oversized buffer<byte,3>;
    $oversized->construct_next((byte)31);
    try {
        scpp\native\platform\observed_version($oversized);
        return 7;
    } catch (Exception $expected) {
        if ($oversized->initialized_count() !== 1 || (int)$oversized->read_initialized(0) !== 31) return 8;
    }
    return 0;
}
"""


def check(work):
    sdk, service, app = work / 'sdk', work / 'service', work / 'client'
    service.mkdir()
    app.mkdir()
    subprocess.run(['bash', 'runtime_2/stage.sh', sdk], cwd=ROOT, check=True)
    for name in ['install_services.php', 'observation.h', 'observation.json', 'observation.phs',
                 'desktop.h', 'system_error.phs']:
        shutil.copyfile(PROVIDER / name, service / name)
    (service / 'version.h').write_text(WRITER.replace('int64_t room', 'int32_t room'))
    invalid = subprocess.run(['php', service / 'install_services.php', sdk, 'false'], capture_output=True)
    if not invalid.returncode or b'scpp_platform_version ABI' not in invalid.stderr:
        raise RuntimeError(invalid)
    (service / 'version.h').write_text(WRITER)
    (service / 'desktop.phs').write_text(CLIENT)
    for command in [[service / 'install_services.php', sdk, 'false'],
                    [sdk / 'compiler/metadata/publish.php', sdk / 'compiler/generated'], [sdk / 'publish_text.php']]:
        subprocess.run(['php', *command], check=True)
    (app / 'module.json').write_text('{"name":"consumer","sources":["main.phs"],'
                                     '"dependencies":{"runtime":{"modules":["platform"]}}}')
    source = app / 'main.phs'
    for mode in [[], ['--release']]:
        source.write_text('return exercise_writer();')
        command = [sdk / 'scpp', 'run', app, *mode]
        subprocess.run(command, check=True, timeout=60)
        source.write_text('$b buffer<byte,4>; scpp\\native\\platform\\observed_version($b);')
        rejected = subprocess.run(command, capture_output=True, timeout=60)
        if not rejected.returncode or b'observed_version' not in rejected.stderr:
            raise RuntimeError(rejected)
    print('WritableBytes suffix, negative, zero, over-report, heap, counter widths and private access passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        check(Path(work))

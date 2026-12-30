# Audit a private Windows x64 pack

Use fresh SDK installations from the same checkout as the packager.
The Windows installer keeps the five Wide input receipts and their manifest
under `windows-inputs/`. These files record the original archive, header,
notice and DLL pins and the build options supplied by each provider.
No upstream header tree or build directory belongs in the pack.

## Producer inputs

[inputs.json](tools/inputs.json) records the exact producer pins. Supply the
four texts listed in `notices` without any line-ending conversion. For Wide,
also extract the two entries in `wide_notices` from the exact source ZIPs.
The following example uses Python 3.11 or later from the repository root.
It checks both ZIPs and both members against the reviewed digests before
writing the supplementary notices into an existing local directory.

```python
from hashlib import sha256
import json
from pathlib import Path
from zipfile import ZipFile

pins = json.loads(Path('runtime_2/platform/windows/tools/inputs.json').read_bytes())
for name, record in pins['wide_notices'].items():
    source = record['source']
    path = Path('archives') / source['url'].split('/')[-1]
    if sha256(path.read_bytes()).hexdigest() != source['sha256']:
        raise ValueError(path)
    with ZipFile(path) as archive:
        data = archive.read(record['member'])
    if sha256(data).hexdigest() != record['sha256']:
        raise ValueError(name)
    (Path('notices') / name).write_bytes(data)
```

| Input | Delivered files or notices |
| --- | --- |
| PHP 8.5.4 ZTS x64 | php.exe, php8ts.dll, license.txt and readme-redist-bins.txt |
| LLVM 22.1.3 | clang.exe, llvm-ar.exe, lld-link.exe and LLVM, Clang and LLD texts |
| Ninja 1.13.2 | ninja.exe and COPYING as ninja.txt |
| Visual Studio Community 2022 | VC143 14.44.35112 x64 vcruntime140.dll, Redist.txt and ThirdPartyNotices.txt |
| PCRE2 10.50 | JIT archive, PCRE2 and Unicode texts, SLJIT text from deps/sljit/LICENSE |
| curl 8.24.0 | Static Schannel build and curl notice |
| MariaDB Connector/C 3.4.11 | Import archive, libmariadb.dll, connector notice and external/zlib/LICENSE for bundled zlib |
| Microsoft.Web.WebView2 1.0.4022.49 | Static x64 loader, LICENSE.txt and NOTICE.txt |
| FastCGI 2.4.11 | Static protocol archive and upstream notice |

## Reproduce the checks

On a Windows producer, run the following against a new destination.
Core uses the same commands with the Core installation and a separate
destination. The audit also runs on Linux against a mounted Windows pack.

```powershell
python -B runtime_2/platform/windows/tools/bundle.py "installed Wide" notices "private Wide"
python -B runtime_2/qualification/platform/windows/provenance.py "private Wide"
```

The [independent replay](../../qualification/platform/windows/provenance.py)
requires the checkout's [Wide pins](../../qualification/platform/windows/wide-pins.json).
It checks the package against the host pins, all five receipt chains, the
active archive lists, DLL receipt and file, notice bytes, adapter objects,
text and cooperative archives, platform observation archive and external
library declarations. The manifest's `native` map records relative names
and SHA-256 digests for the desktop package. Optional installed targets
have separate receipts. The launcher checks its startup files and notices.
Provider selection still determines which libraries an individual build uses.

Add `--upstream archives` to check the original downloads offline. Put the
three distributions from `inputs.json` there as `php.zip`, `llvm.exe` and
`ninja.zip`. Use the original filenames for the four source archives and
`webview2.nupkg` for the NuGet package. The replay uses 7z to read three
members of the LLVM installer in temporary storage without executing it.
It verifies PHP and Ninja ZIP members, all four provider source archive
hashes, the two additional notice members and the NuGet package SHA-512,
static loader and texts. Only this extra step needs 7z.

## Observations and limits

On Windows 11 build 26300 the relocated packs both ran `scpp.cmd targets`.
Core contained 5 EXEs, 2 DLLs, 13 adapter objects, 10 archives and 8 notice
texts. Wide contained 5 EXEs, 3 DLLs, 13 adapter objects, 29 archives and
17 texts. The Wide pack includes the same seven host binaries as Core.
A missing SLJIT text and a changed DLL receipt each stopped the native
packager before destination publication. A disposable audit copy also
rejected changed Unicode and zlib texts, an altered input receipt, DLL,
archive and object, and an unexpected DLL.

The [consumer replay](consumer.md) details the six external MSVC and Kit
startup libraries, fourteen further provider imports, optional browser
runtime and separate Android NDK. These trials used an existing Windows 11
installation. Windows 10 22H2 remains experimental.

The upstream checks compare bytes. They do not authenticate publishers or
rebuild third-party binaries. VC runtime and Visual Studio notice evidence
comes from the local installation. Independent VC package verification,
review of incorporated components and notices, source and relinking
materials, redistribution decisions for the exact tool and provider set,
and release signing remain open. The manifest stays private with
redistribution pending. Keep these packages and archive inputs local.

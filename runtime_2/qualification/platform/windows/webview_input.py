"""Capture the x64 static WebView2 loader and notices from the matched local NuGet package."""

from hashlib import sha256, sha512
import json
from pathlib import Path
import sys
import zipfile


VERSION = '1.0.4022.49'
PIN = ('aa6aa2bfce3b41d7f0b6d5578ba7573a52b302424f9055b13d46043546529638'
       'a2c25ad84ecb2eeb1f95421a502ee9d28b0ba85b8d19cac107de04c21ca4c5bd')


def capture(source, output):
    if sha512(source.read_bytes()).hexdigest() != PIN:
        raise ValueError(f'Expected the pinned Microsoft.Web.WebView2 {VERSION} nupkg')
    output.mkdir()
    (output / 'webview2').mkdir()
    receipt = {'origin': f'NuGet Microsoft.Web.WebView2 {VERSION} x64 sha512={PIN}'}
    with zipfile.ZipFile(source) as package:
        for key, name in [('archive', 'build/native/x64/WebView2LoaderStatic.lib'),
                          ('notice', 'LICENSE.txt'), ('attribution', 'NOTICE.txt')]:
            data = package.read(name)
            (output / Path(name).name).write_bytes(data)
            receipt[key] = {'path': Path(name).name, 'sha256': sha256(data).hexdigest()}
        data = package.read('build/native/include/WebView2.h')
        (output / 'webview2/WebView2.h').write_bytes(data)
        receipt['headers'] = {'WebView2.h': sha256(data).hexdigest()}
    (output / 'input.json').write_text(json.dumps(receipt, indent=2) + '\n')


if __name__ == '__main__':
    capture(Path(sys.argv[1]), Path(sys.argv[2]))

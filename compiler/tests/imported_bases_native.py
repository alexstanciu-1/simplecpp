"""Cross-file imports whose first namespace component also encloses the derived class."""
import json
import os
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]

with tempfile.TemporaryDirectory(prefix='scpp-imported-bases-') as tmp:
    work = Path(tmp)
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"entry":"main.phs","reflection":false}')
    (app / 'model.phs').write_text(r'''
namespace OpenM3\Model {
    interface StoredRecord {}
    class StoredBase {
        public int $number;
        public function __construct(int $first, int $second) { $this->number = $first * 10 + $second; }
        public function read(): int { return $this->number; }
    }
}
''')
    (app / 'invoice.phs').write_text(r'''
namespace Omi\OpenM3\InvoiceProject {
    use OpenM3\Model\StoredBase;
    use OpenM3\Model\StoredRecord;
    data class MarkerInvoice implements StoredRecord {}
    class Invoice extends StoredBase {}
    class AdjustedInvoice extends StoredBase {
        public function __construct(int $n) { parent::__construct(second: 3, first: $n); }
    }
}
''')
    (app / 'main.phs').write_text(r'''
use Omi\OpenM3\InvoiceProject\Invoice;
use Omi\OpenM3\InvoiceProject\AdjustedInvoice;
$x = new Invoice(1, 7);
$y = new AdjustedInvoice(4);
echo $x->read(), ",", $y->read();
return 0;
''')
    toolchain = work / 'toolchain.json'
    toolchain.write_text(json.dumps({'cxx': 'clang++', 'flags': [
        '-std=c++23', '-stdlib=libc++', '-O2', '-I', str(root / 'runtime/generated/public')]}))
    build = subprocess.run([os.environ.get('PHP_EXECUTABLE', 'php'), root / 'compiler/main.php', 'build', app,
                            root / 'build/clang/native-layout/facts.json', work / 'cpp', work / 'native', toolchain],
                           capture_output=True, text=True)
    assert build.returncode == 0, build.stdout + build.stderr
    result = subprocess.run([work / 'native/program'], capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == (0, b'17,43', b''), result

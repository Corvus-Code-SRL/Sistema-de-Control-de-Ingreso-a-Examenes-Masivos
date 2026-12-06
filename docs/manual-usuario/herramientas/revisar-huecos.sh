#!/usr/bin/env bash
# Compila el manual y revisa la paginación:
#  - figuras que faltan (\faltafigura) y datos pendientes (\pendiente), leídos del registro de lualatex;
#  - tablas o figuras más altas que la página (pisan el pie) y referencias sin definir;
#  - páginas con un hueco vertical grande en blanco (candidatas a ajustar texto o figuras);
# Uso: herramientas/revisar-huecos.sh [main.tex|prueba-diseno.tex] [umbral %, por defecto 30]
set -euo pipefail

cd "$(dirname "$0")/.."
doc="${1:-main.tex}"
threshold="${2:-30}"
name="$(basename "$doc" .tex)"

latexmk "$doc" >/dev/null 2>&1 || { echo "No compiló: revise build/${name}.log"; exit 1; }
log="build/${name}.log"
pdf="build/${name}.pdf"

echo "== ${pdf}: $(pdfinfo "$pdf" | awk '/^Pages:/ {print $2}') páginas"


echo "== Figuras que faltan: $(grep -c 'SCIEM FALTA FIGURA' "$log" || true)"
grep 'SCIEM FALTA FIGURA' "$log" | sed 's/SCIEM FALTA FIGURA: /   /' | sort -u || true

echo "== Flotantes más altos que la página (pisan el pie): $(grep -c 'Float too large' "$log" || true)"
grep 'Float too large' "$log" | sed 's/^/   /' || true
echo "== Referencias sin definir: $(grep -c 'Reference .* undefined' "$log" || true)"
grep -o "Reference \`[^']*' on page [0-9]*" "$log" | sed 's/^/   /' | sort -u || true

echo "== Datos pendientes: $(grep -c 'SCIEM PENDIENTE' "$log" || true)"
grep 'SCIEM PENDIENTE' "$log" | sed 's/SCIEM PENDIENTE: /   /' | sort | uniq -c || true

echo "== Páginas con un hueco en blanco de más del ${threshold} % del área de texto"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
pdftoppm -r 30 -gray "$pdf" "$tmp/p"
python3 - "$tmp" "$threshold" <<'PY'
import sys, glob, re
from PIL import Image

folder, threshold = sys.argv[1], float(sys.argv[2])
found = 0
for path in sorted(glob.glob(folder + '/p-*.pgm'), key=lambda p: int(re.findall(r'(\d+)\.pgm$', p)[0])):
    page = int(re.findall(r'(\d+)\.pgm$', path)[0])
    image = Image.open(path)
    width, height = image.size
    # Área de texto: márgenes de 2,5 cm sobre 29,7 cm; se excluyen encabezado y pie.
    top, bottom = int(height * 0.11), int(height * 0.89)
    left, right = int(width * 0.12), int(width * 0.88)
    pixels = image.load()
    run = longest = 0
    for y in range(top, bottom):
        blank = all(pixels[x, y] > 245 for x in range(left, right, 2))
        run = run + 1 if blank else 0
        longest = max(longest, run)
    share = 100 * longest / (bottom - top)
    if share > threshold:
        found += 1
        print(f'   página {page}: hueco del {share:.0f} %')
if found == 0:
    print('   ninguna')
PY
echo "(El hueco al final de un capítulo es normal; revise los que están a mitad de capítulo.)"

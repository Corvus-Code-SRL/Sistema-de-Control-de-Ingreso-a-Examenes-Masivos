#!/usr/bin/env bash
# Un lote de capturas: detiene el planificador, rehace los exámenes de hoy (--solo-hoy), corre los guiones de los
# roles pedidos y vuelve a levantar el planificador aunque algo falle.
# Uso: herramientas/capturar.sh [--sin-solo-hoy | --desde-ahora] <rol>... [-- filtro]   (rol: acceso,
#      administrador, docente, docente-hoy, auxiliar, invitado, identidad, oscuro, prueba). --desde-ahora: horarios
#      cortos para capturar de noche (hasta las 22:20). Requiere el frontend en marcha (cd frontend && npm run dev).
set -euo pipefail
cd "$(dirname "$0")/.."

solo_hoy=1
poblado=--solo-hoy
if [[ "${1:-}" == "--sin-solo-hoy" ]]; then solo_hoy=0; shift; fi
if [[ "${1:-}" == "--desde-ahora" ]]; then poblado=--desde-ahora; shift; fi
roles=(); while [[ $# -gt 0 && "$1" != "--" ]]; do roles+=("$1"); shift; done
[[ "${1:-}" == "--" ]] && shift
filter="${1:-}"

# Playwright no es dependencia del proyecto: el de la caché de npx (npx playwright install chromium).
if [[ -z "${PLAYWRIGHT_DIR:-}" ]]; then
  # El primero cuyo Chromium ya esté descargado en ~/.cache/ms-playwright.
  for dir in ~/.npm/_npx/*/node_modules; do
    rev="$(grep -A2 '"chromium"' "$dir/playwright-core/browsers.json" 2>/dev/null | grep -o '[0-9]\{4\}' | head -1 || true)"
    if [[ -n "$rev" && -d ~/.cache/ms-playwright/chromium-$rev && -d "$dir/playwright" ]]; then
      PLAYWRIGHT_DIR="$dir/playwright"; break
    fi
  done
fi
export PLAYWRIGHT_DIR

docker stop sciem-scheduler-1 >/dev/null
trap 'docker start sciem-scheduler-1 >/dev/null && echo "Planificador encendido."' EXIT
echo "Planificador detenido."

if [[ $solo_hoy == 1 ]]; then
  docker exec sciem-app-1 php artisan sciem:poblar-demo "$poblado"
fi

status=0
marker="$(mktemp)"
for rol in "${roles[@]}"; do
  echo "== ${rol}"
  node "herramientas/capturas/${rol}.mjs" "$filter" || status=1
done

# Optimiza las capturas nuevas del lote: pngquant con buena calidad y después optipng.
if command -v pngquant >/dev/null && command -v optipng >/dev/null; then
  find figuras -name '*.png' -newer "$marker" -print0 \
    | xargs -0 -r pngquant --quality=80-95 --speed 1 --skip-if-larger --force --ext .png || true
  find figuras -name '*.png' -newer "$marker" -print0 | xargs -0 -r optipng -quiet -o2 || true
fi
rm -f "$marker"
exit $status

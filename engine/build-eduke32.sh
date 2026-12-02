#!/bin/bash
# Builds engine/eduke32.js + engine/eduke32.wasm (EDuke32, classic 8-bit renderer) with Emscripten.
# Tested with: emcc (Emscripten gcc/clang-like replacement + linker emulating GNU ld) 7.0.1 (ac0578743420bcbe9a4f77d0b6599c25f8d43702)
#   EDuke32 https://voidpoint.io/terminx/eduke32.git at 0baaeaab4d4169e6842a45002298b4458aff49a0
#   SDL2 port: a git clone of SDL release-2.32.10, used through EMCC_LOCAL_PORTS (see webmake.sh).
set -e
here="$(cd "$(dirname "$0")" && pwd)"
src="${1:-eduke32-src}"
[ -d "$src" ] || git clone https://voidpoint.io/terminx/eduke32.git "$src"
cd "$src"
git checkout 0baaeaab4d4169e6842a45002298b4458aff49a0
git apply "$here/eduke32-web.patch"
chmod +x webmake.sh
GL=0 POLY=0 COPTX="" GLX="" ./webmake.sh
cp eduke32 "$here/eduke32.js"
cp eduke32.wasm "$here/eduke32.wasm"

#!/bin/sh
# Zabalí plugin a téma do ZIPů pro nahrání přes administraci WordPressu.
set -e
cd "$(dirname "$0")/.."
mkdir -p dist
rm -f dist/*.zip
(cd plugin && zip -qr ../dist/bp-serial.zip bp-serial -x '*.DS_Store')
(cd plugin && zip -qr ../dist/bp-statistiky.zip bp-statistiky -x '*.DS_Store')
(cd theme && zip -qr ../dist/bezecpodblanicka-tema.zip bezecpodblanicka -x '*.DS_Store')
ls -la dist

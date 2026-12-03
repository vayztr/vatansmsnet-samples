#!/bin/sh
# openapi.yaml dosyasından Postman koleksiyonunu üretir.
# Gereksinim: Node.js 18+ (npx). Çalıştırma: sh openapi/build-postman.sh
set -eu
cd "$(dirname "$0")"

tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT

npx -y -p openapi-to-postmanv2@6.4.6 openapi2postmanv2 \
  -s openapi.yaml -o "$tmp" -p \
  -O folderStrategy=Tags,parametersResolution=Example

node postprocess-postman.mjs "$tmp" ../postman/vatansmsnet.postman_collection.json

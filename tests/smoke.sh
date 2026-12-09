#!/usr/bin/env bash
set -euo pipefail

web_origin=${WEB_ORIGIN:-http://127.0.0.1:3000}
api_origin=${API_ORIGIN:-http://127.0.0.1:8008}

curl -fsS --max-time 10 "$web_origin/" | {
  page=$(cat)
  [[ "$page" == *"F5 Academy"* && "$page" == *"academy-mark.webp"* ]]
}
curl -fsS --max-time 10 "$web_origin/academy-mark.webp" -o /dev/null

headers=$(mktemp)
trap 'rm -f "$headers"' EXIT
curl -fsS --max-time 10 -D "$headers" \
  -H 'Accept: application/json' -H "Origin: $web_origin" \
  "$api_origin/api/v1/health" | node -e '
  const result = JSON.parse(require("node:fs").readFileSync(0, "utf8"));
  if (result.data?.status !== "ok") process.exit(1);
'
tr -d '\r' < "$headers" | grep -Fix "Access-Control-Allow-Origin: $web_origin"
echo 'Web, logo, API health and CORS passed.'

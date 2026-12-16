#!/usr/bin/env bash
# Run under the cPanel account over SSH. Read-only; no environment values printed.
set -eu
echo 'CLI runtimes'
for tool in php composer mysql node; do
  if command -v "$tool" >/dev/null; then "$tool" --version | head -n 1; else echo "$tool unavailable"; fi
done
if command -v php >/dev/null; then php -r 'foreach (["pdo_mysql","openssl","mbstring","fileinfo","curl","xml"] as $ext) echo "$ext ".(extension_loaded($ext)?"available":"missing").PHP_EOL;'; fi
echo 'Existing scheduler entry'
if command -v crontab >/dev/null && crontab -l 2>/dev/null | grep -q 'artisan schedule:run'; then echo present; else echo unverified; fi
echo 'Storage capacity and shell limits'
df -h .
ulimit -a
if [ -n "${BACKEND_ROOT:-}" ]; then
  for path in public storage bootstrap/cache .env; do
    if [ -e "$BACKEND_ROOT/$path" ]; then stat -c '%a %U:%G %n' "$BACKEND_ROOT/$path"; fi
  done
fi

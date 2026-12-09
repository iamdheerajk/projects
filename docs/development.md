# Development and environments

Use Node.js 24 with npm, PHP 8.3 or later with Composer 2, Git, and MySQL. Enable the Laravel PHP extensions, PDO MySQL for application development and PDO SQLite for automated tests. From the repository root, inspect the tools with `node -v`, `npm -v`, `php -v`, `composer --version`, `git --version`, and `mysql --version`. Check that the database server is running separately from the client.

## First run

1. Create an empty local MySQL database named `f5_academy` and a user with privileges limited to that database. Keep its credentials local.
2. In `backend/`, copy `.env.example` to `.env` and set the database connection details. Run `composer install`, `php artisan key:generate`, then `php artisan migrate`. Start the API with `php artisan serve --host=127.0.0.1 --port=8008`.
3. In `web/`, copy `.env.example` to `.env.local`. Run `npm ci` and `npm run dev -- --hostname 127.0.0.1 --port 3000`. Open `http://127.0.0.1:3000/admin/` and verify that the platform status shows **API connected**.
4. With both services running, run `bash tests/smoke.sh` from the repository root.

The Cloud development machine initially provided Node.js 24, npm 11 and Git. PHP 8.4, Composer 2.8 and MariaDB 11.8 were provisioned from signed Debian packages in `/workspace/scratch/f5-runtime`. If reusing that machine, add `/workspace/scratch/f5-runtime/bin` to `PATH` and set `COMPOSER_HOME=/workspace/scratch/f5-composer`. For the extracted PHP runtime, also set `PHP_INI_SCAN_DIR=/workspace/scratch/f5-runtime/conf.d` and `LD_LIBRARY_PATH=/workspace/scratch/f5-runtime/usr/lib/x86_64-linux-gnu` before launching Artisan. Use `--no-reload` with `php artisan serve` on that machine so its child process inherits the toolchain settings. The MariaDB data and socket are under `/workspace/scratch/f5-db`. If the process has stopped, start it in a separate terminal.

```sh
runtime=/workspace/scratch/f5-runtime
LD_LIBRARY_PATH="$runtime/usr/lib/x86_64-linux-gnu" "$runtime/usr/sbin/mariadbd" \
  --no-defaults --basedir="$runtime/usr" --datadir=/workspace/scratch/f5-db \
  --socket=/workspace/scratch/f5-db/db.sock --pid-file=/workspace/scratch/f5-db/db.pid \
  --bind-address=127.0.0.1 --port=3306
```

## Environment templates

| Target | Web build | Laravel |
| --- | --- | --- |
| Development | Copy `web/.env.example` to `web/.env.local`. | Copy `backend/.env.example` to `backend/.env`. |
| Staging | Use the API origin from `web/.env.staging.example` as a build variable, replacing the sample hostname. | Copy `backend/.env.staging.example` to the staging deployment's `.env`. |
| Production | Use the API origin from `web/.env.production.example` as a build variable, replacing the sample hostname. | Copy `backend/.env.production.example` to the production deployment's `.env`. |

`NEXT_PUBLIC_API_BASE_URL` is public and baked into the static build. Set it before running `npm run build` separately for each target. Hosted builds use Next.js production mode, including staging. Laravel uses a separate application key, database and exact HTTPS frontend origin in each deployed environment, with debug disabled. Store backend environment files outside the web document root and Git. Back up deployed Laravel keys and preserve them across releases.

## Quality checks

| Location | Commands |
| --- | --- |
| `web/` | `npm run lint`, `npm run format:check`, `npm test`, `npm run build`, `npm run typecheck` |
| `backend/` | `composer validate --strict`, `composer lint`, `composer test` |
| Repository root | `bash tests/smoke.sh` with the web and API servers running |

Use `npm run format` and `composer format` to apply formatting. Use `npm run start -- --listen tcp://127.0.0.1:3000` to serve the static export locally after a build.

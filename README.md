# Up+Above: website and CMS

One Laravel app with MySQL. It serves the public website and the CMS (`/admin`).
So far it runs on this computer only. Nothing here touches the live site.

## Run it

```bash
./scripts/serve.sh
```

- Website: http://127.0.0.1:8000
- CMS: http://127.0.0.1:8000/admin

Stop it with `Ctrl-C`. The private database keeps running; stop it with `./scripts/db.sh stop`.

## Accounts

Add a person, or change their password (it is asked for hidden, never shown):

```bash
php artisan cms:user yourname
```

Remove a person: `php artisan cms:user yourname --remove`

## The data

Fill the CMS again from the website repository's content. This replaces what the CMS holds,
and refuses if you have made changes here (add `--force` to replace them anyway):

```bash
php artisan cms:import --site=../upandabove-repo/content/site.json
```

After importing older data, put the 17 scope categories back, then press Publish:
`php artisan cms:scope-list`

With an export of the old CMS (its `getData` answer and the uploads):
`php artisan cms:import export/data.json export/media --site=path/to/content/site.json`

## Change the design or the screens

| What | Where |
|---|---|
| Website pages | `resources/views/site`, `resources/views/layouts` |
| Website styles and scripts | `src/`, `tailwind.config.js` |
| CMS screens | `resources/cms/ui`, `resources/cms/src/cms.css`, logo in `resources/cms/images` |

Then build, and commit the built files too (the host has no Node):

```bash
npm run build
```

## Tests

```bash
php artisan test
npm run test:visual
npm run test:ui
```

`test:ui` runs the CMS screens in a browser on sample data.
`test:visual` compares screenshots with the old static site (`tests/visual/baseline`).
Both need the database running, and the visual test uses the data in the CMS: import first.
After an intended design change the old pictures no longer apply.

## First setup on a new computer

Needs PHP 8.3+ (tests need 8.4+), Composer, Node, MySQL and ffmpeg from Homebrew.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
./scripts/db.sh start
php artisan migrate
npm run build
```

The screenshot browser: `npx playwright install chromium`.

## Putting it on a server (Docker)

For a server with Docker and Nginx. `compose.yaml` runs the app (Apache, PHP 8.4, ffmpeg), its
daily clean-up and its own MySQL. The app answers only on the server itself, port 8002.

Send the app and start it, or update it later (builds the CSS and JavaScript first):

```bash
sh deploy/push.sh user@server
```

Once, after the first time, copy this computer's content and accounts. It refuses if the server
already has works:

```bash
sh deploy/push-content.sh user@server
```

Look at it before a domain is ready: run this, then open http://localhost:8002 in Chrome
(Safari won't keep the sign-in over this connection).

```bash
ssh -L 8002:127.0.0.1:8002 user@server
```

For a domain: add an `A` record pointing it to the server, then run this. It adds one Nginx
site (`deploy/nginx-site.conf`), gets the HTTPS certificate with certbot and sets the app's
address. Search engines are told to stay away until you remove that line from the site file.

```bash
sh deploy/domain.sh user@server the.domain
```

Commands on the server, in `~/upandabove`, for example to add a person:

```bash
docker compose exec -u www-data app php artisan cms:user yourname
```

The server's settings and passwords are in `~/upandabove/.env`; the database and uploads are in
Docker volumes. `docker compose down -v` deletes those volumes: don't use `-v`.
Backups are not set up yet.

On shared hosting without Docker, see Tasks 12 and 13 of the migration plan: PHP 8.4+, and
**videos need ffmpeg, which PHP must be allowed to run**.

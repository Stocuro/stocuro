# Running Stocuro with Docker

This is an **alternative** to the One.com/FTP deployment described in
`README.md`, for anyone who has their own Linux server (a VPS, a home
server, a One.com VPS plan with root access, ...) instead of shared PHP
hosting. Everything else about Stocuro — the install wizard, the
licensing model, the update process — works exactly the same either way;
Docker only changes *how PHP and MariaDB get run*, not the app itself.

## Requirements

- A Linux server with **Docker** and the **Docker Compose plugin**
  installed (`docker compose version` should print something, not an
  error). Any reasonably recent Docker install already includes this.
- Nothing else — no separately installed PHP, no separately installed
  MySQL/MariaDB. Both run inside containers.

## First-time setup

1. **Unzip the Stocuro release** on the server, anywhere you like, e.g.
   `/opt/stocuro/`. This directory needs to contain `Dockerfile`,
   `docker-compose.yml`, and `.env.example` alongside the usual
   `app.php`, `install.php`, `config/`, `includes/`, etc.

2. **Create your `.env` file**:
   ```bash
   cp .env.example .env
   ```
   Open `.env` and fill in `STOCURO_DB_PASSWORD` and
   `STOCURO_DB_ROOT_PASSWORD` with your own strong passwords. Change
   `STOCURO_PORT` too if 8080 is already used by something else on that
   server. `docker compose` refuses to start until the two password
   fields are filled in — that's intentional, so nobody accidentally
   ships this with an empty database password.

3. **Build and start both containers**:
   ```bash
   docker compose up -d --build
   ```
   First run pulls the PHP and MariaDB base images and builds the app
   image — give it a minute. `docker compose logs -f` shows progress if
   you want to watch.

4. **Open the app**: `http://your-server:8080/` (or whatever port you
   set) — `index.php` automatically sends a fresh install straight to
   the install wizard, so you don't need to type `/install.php`
   yourself (though that URL still works directly too, and once
   installed the bare URL redirects to the login page instead). This is
   the exact same three-step wizard described in `README.md` under
   "Installing or updating":
   - **Step 1 — database connection.** Use:
     - Host: `db` (the Compose service name — containers resolve each
       other by service name, not `localhost`)
     - Database / Username / Password: whatever you put in `.env` for
       `STOCURO_DB_NAME` / `STOCURO_DB_USER` / `STOCURO_DB_PASSWORD`
   - **Step 2 — migrations** run automatically.
   - **Step 3 — create the first (free) account.**

   The wizard writes `config/database.local.php` and `install.lock` back
   onto the server's disk (not just inside the container — see "Why
   bind-mount instead of baking the code into the image" below), so they
   survive restarts and rebuilds exactly like everything else in that
   folder.

5. **Delete or rename `install.php`** once done, same recommendation as
   the regular install — the wizard locks itself after the first account
   is created, but removing the file entirely is one less thing exposed.

That's it — Stocuro is now reachable at `http://your-server:8080/login.php`.
Put a reverse proxy (Caddy, nginx, Traefik) in front of it for a real
domain name and HTTPS; that's standard for any self-hosted app and not
specific to Stocuro, so it isn't covered here.

## Updating to a new version

Identical in spirit to the FTP update path:

1. Unzip the new release **over the existing directory** (or copy the
   new files in some other way) — this overwrites `app.php`, `includes/`,
   etc., but leaves `config/database.local.php`, `config/instance.local.php`,
   `install.lock`, and `uploads/` alone, since those aren't part of the
   release zip.
2. If the `Dockerfile` itself changed (rare — a new PHP extension or
   PHP setting, e.g. the upload limit in v1.0.72), rebuild: `docker compose up -d --build`.
   Otherwise a plain `docker compose up -d` (or nothing at all — PHP is
   interpreted, changes to `.php` files take effect on the next request)
   is enough.
3. Visit `install.php` again while logged in as a beheerder/admin — it
   detects `install.lock` and offers a single "Run new migrations"
   button instead of the full wizard.

## Backups

Two things need backing up: the database, and the `uploads/` +
`config/` files (which live directly on the host, since the whole
project directory is bind-mounted).

### Backups from within Stocuro (all installations)

Admin → **Backups** makes a complete backup every day — the database
plus the files that are not in it (`uploads/` and the license secret from
`config/instance.local.php`, so the free license stays valid when
restoring on a new installation; `config/database.local.php` and `.env`
are deliberately left out, they belong to the specific server) —
automatically (in the background, the first time someone opens Stocuro
that day — no cron needed), lists all backups, lets an admin make one
now, download or delete them, and set how long automatic backups are
kept (default 30 days). Files are stored in `backups/` in the project
folder (blocked from direct browser access); on Docker that folder is on
the host through the bind mount. Download backups regularly and keep them
somewhere else.

**Restoring** is done from the same screen: "Restore" next to a backup
asks for the backup's date and your password, makes a safety copy of the
current state first ("Before restore"), loads the backup into temporary
tables and only then swaps them in at once — if anything goes wrong while
loading, the current data is untouched. Saving is blocked for those few
seconds, and database migrations run afterwards so an older backup works
with the current version. A backup downloaded earlier (e.g. before moving
to a new server) can be uploaded on that screen and then restored. The
Docker image raises PHP's upload limit to 64 MB for this (PHP's default is
2 MB, smaller than a typical backup); on shared hosting, mind the hosting's
upload size limit.

Without the admin panel, a backup (gzipped SQL) can also be restored with:

```bash
zcat stocuro-....sql.gz \
  | docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
```

### Extra: host-level daily backup with cron (optional)

Not needed when the backups in the admin panel are used; only useful if
you also want a backup when nobody opens Stocuro, or a copy of `.env` /
`config/database.local.php`.

`scripts/backup.sh` makes one backup per day:

- `stocuro-db-YYYY-MM-DD.sql.gz` — full database dump (only kept if
  `mariadb-dump` finished cleanly);
- `stocuro-files-YYYY-MM-DD.tar.gz` — `uploads/`, `config/*.local.php`,
  `install.lock` and `.env`.

They go to `~/stocuro-backups/dagelijks` (override with
`STOCURO_BACKUP_DIR`); backups older than 30 days are removed (override
with `STOCURO_BACKUP_BEWAARDAGEN`). The folder is readable by its owner
only — backups contain personal data. Results are logged in `backup.log`
in that folder.

Schedule it **every hour**; it does nothing once today's backup exists,
so a machine that is off at night still gets its daily backup later:

```bash
crontab -e
# add:
17 * * * * /path/to/stocuro/scripts/backup.sh >> $HOME/stocuro-backups/dagelijks/cron.log 2>&1
```

Restore a daily backup:

```bash
zcat ~/stocuro-backups/dagelijks/stocuro-db-YYYY-MM-DD.sql.gz \
  | docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
tar -xzf ~/stocuro-backups/dagelijks/stocuro-files-YYYY-MM-DD.tar.gz -C /path/to/stocuro
```

These backups live on the same machine as Stocuro. Copy the folder
somewhere else regularly (external disk, network share) so a disk failure
or theft doesn't take the backups with it.

### Manual backup

**Database:**
```bash
docker compose exec db mariadb-dump -u root -p"$STOCURO_DB_ROOT_PASSWORD" stocuro > backup.sql
```
(replace `stocuro` if you changed `STOCURO_DB_NAME`). Restore with:
```bash
docker compose exec -T db mariadb -u root -p"$STOCURO_DB_ROOT_PASSWORD" stocuro < backup.sql
```

**Files:** since the project directory is a normal folder on the host
(not hidden inside a container), a regular file-level backup tool
(rsync, tar, your hosting provider's snapshot feature, ...) covers
`config/database.local.php`, `config/instance.local.php`, `install.lock`,
and `uploads/` the same way it would for any other server directory —
nothing container-specific needed there.

## Stopping / restarting

```bash
docker compose stop        # stop both containers, keep everything on disk
docker compose up -d       # start them again
docker compose down        # stop and remove the containers (data in the
                            # named volume + the bind-mounted project
                            # directory are both untouched)
```

## Starting over with a completely clean install

Deleting the project folder alone is **not** enough for a genuinely
fresh install, and gets this wrong in a way that's easy to miss: the
database lives in its own named Docker volume (`stocuro_db_data`), not
inside the bind-mounted project folder, so it survives even after that
folder is gone. Skip the step below and the next install will quietly
inherit the old database — same accounts, same data, `install.php`
behaving as if it's already installed even though the files are brand
new.

From inside the project folder, **before** deleting anything:
```bash
cd ~/stocuro
docker compose down -v
```
The `-v` is the part that actually matters here — it removes the named
volume along with the containers. Plain `docker compose down` (as used
above for a normal stop) deliberately leaves the volume alone, since
that's what you want for an ordinary restart.

Only then remove the project folder itself:
```bash
sudo rm -rf ~/stocuro
```
(`sudo` here is the safe default across every setup in this guide. If
you followed the Ubuntu Desktop section's current step 4 — which only
shares `config/`, `uploads/`, and the project root with the `www-data`
group, and leaves you as the actual owner throughout — a plain `rm -rf
~/stocuro` without `sudo` works fine too.)

From here, start again from "Get the Stocuro files onto the machine"
(step 3 of the Ubuntu Desktop section, or step 1 of the generic setup
above).

## Running on a Synology NAS

Synology's **Container Manager** (the successor to the old Docker
package, standard on DSM 7.2+) runs plain Docker and Docker Compose
underneath, so everything above still applies — this section only
covers the handful of steps that go through Synology's GUI instead of a
terminal, plus one NAS-specific permissions gotcha. Requires an x86_64
model with Container Manager available in Package Center (the DS1525+
and similar Plus-series models qualify).

1. **Create a shared folder** for Stocuro, e.g. via *Control Panel →
   Shared Folder → Create* (name it `stocuro`, or anything you like).
   Unzip the release into it — either over SMB from your computer, or
   via *File Station*'s built-in extract.

2. **Fix folder ownership AND permissions before first run.** The
   `php:8.2-apache` image runs as the `www-data` user internally (uid
   33), and it needs to be able to both read every file (`.htaccess`
   included) and traverse ("execute") every directory under the shared
   folder you just created -- and it needs to be able to write
   `config/database.local.php`, `config/instance.local.php`,
   `install.lock`, and `uploads/`. DSM's own permission system doesn't
   map cleanly onto that uid by default, so the reliable fix is two SSH
   commands together (enable SSH under *Control Panel → Terminal &
   SNMP* first if it's off):
   ```bash
   sudo chown -R 33:33 /volume1/stocuro
   sudo chmod -R u+rwX,g+rX,o+rX /volume1/stocuro
   ```
   (adjust the path/volume number to match where you created the shared
   folder). **Both commands matter, not just the first one:** `chown`
   alone fixes *who* owns the files but not *what* they're allowed to
   do -- if the folder was extracted with directories that aren't
   marked executable, `www-data` still can't traverse into them even
   though it now owns them, and Apache fails with exactly this error
   for the whole site (confirmed against a live DS1525+ install):
   ```text
   [core:crit] (13)Permission denied: .../.htaccess pcfg_openfile:
   unable to check htaccess file, ensure it is readable and that
   '/var/www/html/' is executable
   ```
   The `chmod` above is the fix: `u+rwX` / `g+rX` / `o+rX` add
   read/write plus "execute, but only on things that are already a
   directory or already have an execute bit" (capital `X`) -- exactly
   what a web root needs, without making every `.php` file spuriously
   "executable" the way a blanket `chmod -R 755` would. Skipping either
   command is the single most common cause of `install.php`/the whole
   site failing with a permissions error on a Synology.

   To confirm what's actually going on before/after, check what the
   *container* sees (not what DSM's File Station shows, which can differ
   if Windows ACL is layered on top -- see below):
   ```bash
   sudo docker exec stocuro-app-1 ls -ld /var/www/html
   sudo docker exec stocuro-app-1 ls -la /var/www/html/config/
   ```
   If ownership/mode there already look correct (`www-data www-data`,
   `x` on directories) and it's *still* failing, the shared folder
   almost certainly has Windows ACL enabled, which can override plain
   Unix permissions regardless of `chown`/`chmod`. Fix via *File
   Station → right-click the folder → Properties → Permissions tab* --
   either turn Windows ACL off for that folder, or explicitly grant
   "Everyone" read + execute and make sure "apply to this folder,
   subfolders and files" is checked.

3. **Set up `.env`.** Copy `.env.example` to `.env` inside that folder
   (File Station can duplicate/rename, or do it over SSH) and fill in
   the two password fields, same as the generic instructions above.

4. **Open Container Manager → Project → Create.** Point "Path" at the
   shared folder from step 1 — Container Manager detects the
   `docker-compose.yml` already there and offers to use it directly, no
   need to paste or re-upload it. Build and start the project from
   there; the Project view shows both containers (`app`, `db`) and their
   logs, same information `docker compose logs` would show on the
   command line.

5. **Pick a port.** If `STOCURO_PORT` (default 8080) is already used by
   another package on your NAS, change it in `.env` before starting the
   project — Container Manager will otherwise just fail to bind that
   port.

6. **Open `http://<nas-ip>:<port>/`** — it redirects straight to the
   install wizard on a fresh install (or to the login page once
   installed). Continue exactly as described above (host `db`,
   credentials from `.env`).

**Optional — a real domain name and HTTPS**: unlike a bare Linux server,
DSM already has a reverse proxy and Let's Encrypt integration built in.
Under *Control Panel → Login Portal → Advanced → Reverse Proxy*, create
a rule forwarding your chosen hostname (HTTPS, port 443) to
`localhost:<STOCURO_PORT>` (HTTP) — then request/attach a certificate
for that hostname under *Control Panel → Security → Certificate*. This
replaces the generic "put a reverse proxy in front of it" note in the
main setup section above with something Synology already ships.

## Running on Ubuntu Desktop

Everything in the sections above still applies on Ubuntu Desktop — this
section only covers what's actually different from a VPS/NAS: Ubuntu
Desktop doesn't come with Docker preinstalled, running `docker` commands
without `sudo` needs a one-time user/group change, and — the part that
trips people up most — the bind-mounted project folder needs its
ownership and permissions set correctly for the container to be able to
read and write it at all. Useful if you're trying Stocuro on your own
desktop or laptop rather than a dedicated server (e.g. a small, informal
pilot with one or two colleagues on the same network).

1. **Install Docker Engine + the Compose plugin from Docker's own apt
   repository** — not Ubuntu's own `docker.io` package (older, and
   sometimes missing the Compose v2 plugin) and not the Docker snap
   (snap's sandboxing can block the container from seeing your home
   directory at all, which shows up as a confusing "no such file" for
   files that are clearly there):
   ```bash
   sudo apt-get update
   sudo apt-get install -y ca-certificates curl
   sudo install -m 0755 -d /etc/apt/keyrings
   sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
   sudo chmod a+r /etc/apt/keyrings/docker.asc
   echo \
     "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu \
     $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
   sudo apt-get update
   sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
   ```
   Confirm with `docker compose version` — should print a version, not
   an error.

2. **User and group rights, part 1 — run `docker` without typing `sudo`
   every time.** Fresh after install, Docker's daemon socket is owned by
   `root:docker`, so only root (or `sudo`) can talk to it. Add your own
   account to that group instead of prefixing every command with `sudo`:
   ```bash
   sudo usermod -aG docker $USER
   ```
   This only takes effect in a **new** login session — either log all
   the way out and back in, or for just your current terminal window,
   run `newgrp docker`. Confirm with `docker run hello-world` (no
   `sudo`) — it should pull a tiny image and print a success message.
   One security note worth knowing: anyone in the `docker` group can
   trivially get root on the host (a container can mount `/` from the
   host and write to it), so this is fine for your own single-user
   pilot machine but isn't something to hand out on a shared one.

3. **Get the Stocuro files onto the machine**, into a folder in your
   home directory — this guide uses `~/stocuro/` throughout, create it
   explicitly first:
   ```bash
   mkdir -p ~/stocuro
   ```
   Two ways to fill it, pick whichever applies to you:

   **Option A — you were given a release zip** (the normal way a
   customer receives Stocuro — a `stocuro-vX.Y.Z-self-hosted.zip` file).
   Unzip it straight into the folder you just created (adjust the path
   to wherever the zip actually is, e.g. `~/Downloads/`):
   ```bash
   unzip ~/Downloads/stocuro-v1.0.30-self-hosted.zip -d ~/stocuro
   ```

   **Option B — clone the public mirror with git** (faster if you don't
   want to wait for a zip; `~/stocuro` must not already exist for this
   — `git clone` creates it):
   ```bash
   git clone https://github.com/Stocuro/stocuro.git ~/stocuro
   ```
   A cloned copy has one extra thing a zip doesn't: a `.git/` folder
   sitting right inside what's about to become your web root. If it's
   ever reachable over HTTP, anyone can reconstruct your entire commit
   history from it with a well-known, publicly documented technique (a
   "git dumper") — not a Stocuro-specific flaw, this applies to any
   `.git` folder left inside a served directory, on any PHP app. Close
   it the same way every other sensitive folder in this app is already
   closed, with its own `.htaccess`. Using `sudo tee` here instead of a
   plain `cat >` is deliberate, not just caution: it writes the file
   regardless of exactly who owns `.git/` at this point (your own user
   from a plain `git clone`, or `root` if `sudo` was used for the
   clone) — either way is harmless, `.git/` itself is never touched by
   step 4 below (which only ever shares `config/`, `uploads/`, and the
   project root, not `.git/`):
   ```bash
   sudo tee ~/stocuro/.git/.htaccess > /dev/null << 'EOF'
   <IfModule mod_authz_core.c>
       Require all denied
   </IfModule>
   <IfModule !mod_authz_core.c>
       Order allow,deny
       Deny from all
   </IfModule>
   EOF
   ```
   This also means later updates can be `cd ~/stocuro && git pull`
   instead of re-unzipping a new release. That keeps working after
   step 4 below, because the folder stays owned by your own user.

   Either way, confirm the folder actually looks right before
   continuing:
   ```bash
   ls -la ~/stocuro
   ```
   You should see `Dockerfile`, `docker-compose.yml`, `.env.example`,
   `app.php`, `install.php`, `config/`, `includes/`, and the rest of the
   usual release layout sitting directly inside `~/stocuro` (not nested
   one folder deeper — a zip that was itself packaged with an extra
   top-level folder is the one way Option A can go wrong here; if so,
   move the real contents up one level before continuing).

4. **User and group rights, part 2 — share just the few paths the
   container needs to write to, instead of handing it the whole
   folder.** This is the step that's easy to skip and the most common
   cause of a blank page or permission errors right after `docker
   compose up`. Unlike Docker Desktop on macOS/Windows (which
   transparently remaps file ownership between the container and the
   host), Docker Engine on native Linux runs containers as **real host
   user IDs** against a bind-mounted folder — there's no translation
   layer. The `php:8.2-apache` image's Apache process runs as
   `www-data`, **uid 33, gid 33**, inside the container, and against
   your bind-mounted `~/stocuro/` that means literally uid 33 on your
   Ubuntu filesystem.

   The whole folder does **not** need to be handed to uid 33 (that
   would break `git pull`, which runs as you). The container only ever
   needs to *write* to three things
   — `config/` (for `database.local.php`/`instance.local.php`),
   `uploads/` (photo uploads), and the project root itself (for
   `install.lock`). Everything else — all the actual PHP/JS/CSS — it
   only needs to *read*, which the default permissions from a plain
   `git clone`/unzip already provide (standard `644`/`755` already
   grant read+traverse to "everyone", uid 33 included).

   Ubuntu reserves gid 33 for a `www-data` **group** by default (same
   number as the container's uid/gid, a long-standing Debian
   convention), whether or not Apache is actually installed on the
   host — confirm it's there:
   ```bash
   getent group www-data
   ```
   Should print `www-data:x:33:`. (If it genuinely doesn't exist on
   your system, create one with the same gid instead:
   `sudo groupadd -g 33 www-data`.) Add yourself to it, so **you** can
   also write to those same three shared paths without `sudo`:
   ```bash
   sudo usermod -aG www-data $USER
   ```
   Takes effect in a new login session, same as the `docker` group in
   step 2 — log out/in, or `newgrp www-data` for just this terminal.
   Now share only those three paths with that group:
   ```bash
   sudo chgrp www-data ~/stocuro ~/stocuro/config ~/stocuro/uploads
   sudo chmod g+w ~/stocuro ~/stocuro/config ~/stocuro/uploads
   ```
   (adjust the path if you got the files somewhere other than
   `~/stocuro`). That's it — nothing else in the folder needs touching,
   `git pull` keeps working normally forever after this one-time setup,
   and so does a plain unzip of a new release on top.

   Do this step **before** running `install.php` (step 7). The installer
   writes `config/database.local.php` and `config/instance.local.php` as
   uid/gid 33 with mode `640` (owner + group only). That way they are
   readable by the container and, through the `www-data` group, by you,
   and by nobody else. Don't `chown`/`chgrp` those two files back to
   your own user afterwards. If you do, the container can no longer read
   its database settings and logging in fails with every password.

5. **Set up `.env`.** Copy the template to a real file:
   ```bash
   cp ~/stocuro/.env.example ~/stocuro/.env
   ```
   Open it in an editor — `nano` is the simplest option in a terminal
   and comes preinstalled on Ubuntu:
   ```bash
   nano ~/stocuro/.env
   ```
   You'll see this (the real contents of `.env.example`):
   ```ini
   STOCURO_PORT=8080

   STOCURO_DB_NAME=stocuro
   STOCURO_DB_USER=stocuro

   STOCURO_DB_PASSWORD=change-me-db-password
   STOCURO_DB_ROOT_PASSWORD=change-me-root-password
   ```
   What to actually change:
   - `STOCURO_PORT` — leave at `8080` unless that port is already used
     by something else on this machine.
   - `STOCURO_DB_NAME` / `STOCURO_DB_USER` — leave as-is, no reason to
     change these.
   - `STOCURO_DB_PASSWORD` and `STOCURO_DB_ROOT_PASSWORD` — replace both
     placeholder values with your own strong, **different** passwords.
     Generate one at a time with:
     ```bash
     openssl rand -base64 24
     ```
     and paste each result in after its `=` sign, e.g.
     `STOCURO_DB_PASSWORD=K8x2mQp9vL3nR7wZ1tY4`.

   Save and exit in `nano`: `Ctrl+O` then **Enter** to confirm the
   filename, then `Ctrl+X` to close it. Confirm the result:
   ```bash
   cat ~/stocuro/.env
   ```
   You should see your own real passwords in place of the two
   `change-me-...` placeholders. `docker compose` refuses to start
   until both password fields are actually filled in — that's
   intentional, so this can never accidentally run with an empty
   database password.

6. **Build and start both containers.** From inside the project folder
   (no `sudo` needed now that your user is in the `docker` group):
   ```bash
   cd ~/stocuro
   docker compose up -d --build
   ```
   What this actually does: `--build` builds the `app` image from
   `Dockerfile` (PHP + the one extension Stocuro needs — a one-time
   step, only redone if `Dockerfile` itself changes later), `up` then
   pulls the MariaDB image and starts both containers, and `-d`
   ("detached") runs them in the background instead of tying up this
   terminal window. First run downloads both base images and builds the
   app image, so give it a minute or two depending on your internet
   connection — on a reasonable connection this is typically well under
   two minutes, slower on a weak one since the PHP/MariaDB base images
   are each well over 100MB.

   Watch it happen instead of waiting blind:
   ```bash
   docker compose logs -f
   ```
   (`Ctrl+C` to stop watching — the containers themselves keep running,
   this only detaches your terminal from the log stream).

   Confirm both containers actually started and are healthy:
   ```bash
   docker compose ps
   ```
   You're looking for two rows, `app` and `db`, both with `STATUS`
   showing `Up` (and for `db` specifically, `(healthy)` once its own
   startup finishes — it takes a little longer than `app` since it has
   to initialize a fresh database the very first time). If `db` instead
   shows `unhealthy` and `app` never starts, that's not necessarily
   broken — see "dependency failed to start: container ... db-1 is
   unhealthy" under Troubleshooting further down, it's almost always
   just slow storage needing a bit more time, not a real failure.

7. **Open the app.** On the same machine: `http://localhost:8080/`. For
   a colleague on the same network to reach it from their own device,
   use this machine's LAN IP instead of `localhost` (`hostname -I` shows
   it) — and if Ubuntu's firewall is active, open the port first:
   ```bash
   sudo ufw status
   sudo ufw allow 8080/tcp
   ```
   (skip the `allow` line if `ufw status` prints `inactive` — nothing is
   blocking it). From there the install wizard works exactly as
   described in the main setup section above (host `db`, credentials
   from `.env`).

8. **Autostart after a reboot.** The apt install already enables
   Docker's systemd service, which starts at boot independently of
   whether anyone logs into the desktop session — so containers with
   `restart: unless-stopped` (already set in `docker-compose.yml`) come
   back up on their own after a restart, with no extra setup. Suspending
   the machine (closing a laptop lid) isn't a reboot at all, so nothing
   special happens there either — everything just resumes.

**Troubleshooting specific to this setup:**

- **Blank page, 500 error, or `install.php` can't write its config
  right after first `docker compose up`.** Almost always step 4 was
  skipped, or the `www-data` group membership from it hasn't taken
  effect yet in this terminal (log out/in, or `newgrp www-data`).
  Double-check with `groups` that `www-data` is actually listed, and
  re-run the `chgrp`/`chmod` pair from step 4 if needed.
- **Can't log in at all, even with the right password.** Check with
  `ls -l ~/stocuro/config/*.local.php`. Both files must have group
  `www-data` (or owner `33`). If they show your own user as group, the
  container can't read them. Fix with
  `sudo chgrp www-data ~/stocuro/config/*.local.php` and log in again;
  no restart needed. `docker compose logs app` won't show the
  error (Apache only logs a `200` for `POST /api/login.php`), but
  `curl -s -X POST localhost:8080/api/login.php -H 'Content-Type: application/json' -d '{"email":"x@y.z","wachtwoord":"x"}'`
  does. You get a `Permission denied` warning instead of
  `Onjuiste inloggegevens`.
- **Installed Docker via `sudo snap install docker` instead of step 1**:
  snap's sandboxing restricts which host paths the snap can see, which
  can make the bind mount fail or come up empty even though the path is
  clearly there in a terminal. Remove it (`sudo snap remove docker`) and
  install via step 1 instead.
- **`docker compose` (no hyphen) says "command not found", but
  `docker-compose` (with a hyphen) works**: that's the old, standalone
  Compose v1 binary instead of the v2 plugin from step 1. Either keep
  using the hyphenated form, or install `docker-compose-plugin` to get
  the same `docker compose` command used throughout this guide.
- **"Permission denied" writing `.git/.htaccess` in step 3** (confirmed
  by a real user following this guide): `.git/` isn't owned by your own
  user — check with `ls -ld ~/stocuro/.git`. Usual cause is `sudo` having
  been used for the `git clone` itself (so `.git/` ended up owned by
  `root`). The step above already uses `sudo tee` instead of `cat >`
  for exactly this reason, so just re-running that exact command fixes
  it.

## Why bind-mount instead of baking the code into the image

The more common Docker pattern is `COPY . /var/www/html` in the
Dockerfile, treating the image as the single source of truth and the
database as the only persistent state. Stocuro doesn't fit that cleanly:
`install.php` writes `config/database.local.php`,
`config/instance.local.php`, and `install.lock` directly next to the
application code the first time it runs, and `uploads/` (user/contact
profile photos) also lives on disk, not in the database. Baking the code
into the image would mean those three items need their own separate
volumes, and every update would require rebuilding the image just to get
new `.php` files in.

Bind-mounting the whole project directory (`./:/var/www/html` in
`docker-compose.yml`) sidesteps all of that: the container just points
Apache/PHP at the same folder you unzipped the release into, so
everything the app writes lands on the host automatically, and updating
means replacing files in that folder — identical to the One.com/FTP
flow, just running through a container instead of shared hosting. This
is also an officially documented pattern for the `php:*-apache` image
(`docker run -v "$PWD":/var/www/html php:8.2-apache`), not a workaround.

## Running online (security settings)

Since v1.1.14 Stocuro is locked down by default:

- **No guest mode.** Without signing in you see nothing: every page and API
  call requires an account. For a demo installation you can switch the old
  read-only guest view back on with `STOCURO_GAST_MODUS=1`.
- **Sign-in limit.** After 5 wrong passwords for one account (or 30 from one
  IP address) within 15 minutes, signing in is blocked for 15 minutes.
- **Passwords** must be at least 12 characters (existing passwords keep
  working until they are changed).
- **Session cookie** is `HttpOnly` and `SameSite=Lax`, and `Secure` as soon as
  the site runs over HTTPS (also behind a reverse proxy that sends
  `X-Forwarded-Proto: https`).
- **Security headers** (CSP, X-Frame-Options, nosniff, Referrer-Policy) on
  every page, and HSTS over HTTPS. Error details and the PHP version are no
  longer shown to the browser (`STOCURO_DEBUG=1` shows errors again).
- **Requests that change data** must come from Stocuro itself (a check on
  the browser's `Origin` / `Sec-Fetch-Site` headers against CSRF).

When Stocuro runs on the internet, put HTTPS in front of it (your hoster's
certificate, or a reverse proxy such as Caddy or Traefik) and add to `.env`:

```
STOCURO_FORCEER_HTTPS=1
```

Then every `http://` request is redirected to `https://`. Run
`docker compose up -d` after changing `.env`. Also change the password of
the shared scan account (`stocuro`) to a long one before going online.

## Troubleshooting

**"dependency failed to start: container ... db-1 is unhealthy" on the
very first `docker compose up`.** This is MariaDB still doing its
first-boot initialization (creating the data directory, system tables,
and the `stocuro` database/user) when the healthcheck's timing window
runs out and Compose gives up waiting -- more likely on a NAS or other
storage that's slower than a typical VPS SSD. It's not a real failure,
just an overly impatient default. `docker-compose.yml` already gives the
database a 90-second head start before failed healthchecks start
counting (`start_period`); if it still happens on especially slow
storage:
1. Check what MariaDB itself is actually doing:
   `docker compose logs db` (or the container's log tab in Container
   Manager on Synology) -- if it's still printing initialization output
   and not an actual error, it just needs more time.
2. Run `docker compose up -d` again once `docker compose logs db` shows
   `ready for connections` -- the `app` container only failed to *start*,
   nothing about the database itself is broken, and the data already
   written to the `stocuro_db_data` volume is untouched.
3. If it keeps happening, increase `start_period` (and/or `retries`)
   under the `db` service's `healthcheck` in `docker-compose.yml` a bit
   further and retry.

## What's *not* covered here

- Reverse proxy / HTTPS setup (use whatever you already run for other
  services on this server).
- Docker Swarm / Kubernetes — this is a single-server `docker compose`
  setup, matching Stocuro's single-tenant, self-hosted design elsewhere
  (no multi-server scaling story exists for this app, on Docker or off
  it).
- Monitoring — and off-machine copies of the daily backups (see
  "Backups" above for `scripts/backup.sh`).

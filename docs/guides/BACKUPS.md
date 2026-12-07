# Database backups and the dashboard backup card

The app does not back itself up: a script on the server makes the backup every night (the **primary**) and uploads a
copy to Cloudflare R2 (the **secondary**, off the server; the owner's laptop is an alternative). Each script then tells the app what it did, and the
developer login sees it on the dashboard: green = backed up in the last 26 hours, amber = older, red = failed or none.
**Setup → Backups** shows the history.

Never paste passwords or the backup files anywhere else; the files hold real staff and bank data.

## 1. Primary: nightly backup on the server

In the Hostinger VPS terminal (SSH as root). The container names change on every deploy, so the scripts find them.

### a) Helper that reports to the app

```sh
cat > /root/zplus-record.sh <<'EOF'
#!/bin/sh
# Usage: zplus-record.sh <primary|secondary> <server name> <ok|failed> [file] [size in bytes] [note]
APP=$(docker ps --format '{{.Names}}' | grep '^app-ppc5ypfm2aogcq4hfie2kwhv' | head -1)
docker exec "$APP" php artisan backups:record --location="$1" --server="$2" --status="$3" --file="$4" --size="$5" --note="$6"
EOF
chmod 700 /root/zplus-record.sh
```

### b) The nightly backup

```sh
mkdir -p /root/zplus-backups && chmod 700 /root/zplus-backups
cat > /root/zplus-backup.sh <<'EOF'
#!/bin/sh
# Daily backup of the ZPlus database and uploaded files; keeps 14 days; reports to the app.
D=$(date +%F); H=$(hostname); OUT=/root/zplus-backups
DB=$(docker ps --format '{{.Names}}' | grep '^db-ppc5ypfm2aogcq4hfie2kwhv' | head -1)
APP=$(docker ps --format '{{.Names}}' | grep '^app-ppc5ypfm2aogcq4hfie2kwhv' | head -1)
docker exec "$DB" sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick --routines --triggers --set-gtid-purged=OFF "$MYSQL_DATABASE"' > $OUT/db-$D.sql
if tail -1 $OUT/db-$D.sql | grep -q "Dump completed"; then
  gzip -f $OUT/db-$D.sql
  docker cp "$APP":/var/www/html/storage/app $OUT/files-$D && tar -czf $OUT/files-$D.tar.gz -C $OUT files-$D && rm -rf $OUT/files-$D
  /root/zplus-record.sh primary "$H" ok "db-$D.sql.gz" "$(stat -c %s $OUT/db-$D.sql.gz)"
  # Secondary: copy to Cloudflare R2 (section 2), check it arrived, report it. Remove these lines if R2 is not set up.
  if rclone copy $OUT/db-$D.sql.gz r2:zplus-backups/ && rclone copy $OUT/files-$D.tar.gz r2:zplus-backups/ \
     && rclone lsf r2:zplus-backups/db-$D.sql.gz | grep -q "db-$D.sql.gz"; then
    /root/zplus-record.sh secondary cloudflare-r2 ok "db-$D.sql.gz" "$(stat -c %s $OUT/db-$D.sql.gz)"
  else
    /root/zplus-record.sh secondary cloudflare-r2 failed "db-$D.sql.gz" "" "upload to R2 failed"
  fi
else
  /root/zplus-record.sh primary "$H" failed "db-$D.sql" "" "dump did not finish"
fi
find $OUT -name "*-20*" -mtime +14 -delete
EOF
chmod 700 /root/zplus-backup.sh
```

### c) Run once now, then every night at 2:00 AM IST

```sh
/root/zplus-backup.sh
ls -lh /root/zplus-backups
(crontab -l 2>/dev/null; echo "30 20 * * * /root/zplus-backup.sh") | crontab -
crontab -l
```

The dashboard card now shows **Primary: Backed up** in green with the server name and time.

## 2. Secondary: Cloudflare R2 (recommended)

Set this up **before** section 1c, so the first run already uploads. Free up to 10 GB; the backups are about 1 MB a day.

1. Cloudflare → **R2 Object Storage** → **Create bucket** `zplus-backups` (private; never turn on public access). Bucket
   → Settings → **Object lifecycle rules**: delete objects after 30 days (or 90).
2. R2 API tokens (direct link `https://dash.cloudflare.com/?to=/:account/r2/api-tokens`; if missing, activate R2 once
   with "Purchase R2"; it stays on the free tier) → **Create API token**: Object Read & Write, **only bucket
   `zplus-backups`**, TTL Forever. Copy the Access Key ID, Secret Access Key and the endpoint
   `https://<account-id>.r2.cloudflarestorage.com` (shown once). Never paste them into the app, GitHub or chat.
3. On the VPS (as root):

```sh
curl -fsSL https://rclone.org/install.sh | bash
rclone config create r2 s3 provider=Cloudflare access_key_id=YOUR_ACCESS_KEY_ID secret_access_key=YOUR_SECRET_ACCESS_KEY endpoint=https://YOUR_ACCOUNT_ID.r2.cloudflarestorage.com acl=private no_check_bucket=true
chmod 600 /root/.config/rclone/rclone.conf
rclone lsf r2:zplus-backups          # no error = connected
```

The nightly script (section 1b) then uploads `db-….sql.gz` and `files-….tar.gz` to R2 and reports **Secondary:
cloudflare-r2** on the dashboard card. To fetch one back: `rclone copy r2:zplus-backups/db-YYYY-MM-DD.sql.gz /root/restore-test/`
(or download it in the Cloudflare dashboard).

## 2b. Alternative secondary: copy to the laptop

Once, set up a key so the laptop can copy without typing the server password (PowerShell):

```powershell
ssh-keygen -t ed25519            # press Enter for the questions
type $env:USERPROFILE\.ssh\id_ed25519.pub | ssh root@YOUR_VPS_IP "mkdir -p ~/.ssh && cat >> ~/.ssh/authorized_keys"
```

Then save this as `C:\zplus-backups\pull-backup.ps1`:

```powershell
# Copies the newest server backup to this laptop and reports it as the secondary backup.
$vps = "root@YOUR_VPS_IP"
$dest = "C:\zplus-backups\server"
New-Item -ItemType Directory -Force -Path $dest | Out-Null
$file = (ssh $vps "ls -t /root/zplus-backups/db-*.sql.gz | head -1").Trim()
$name = Split-Path $file -Leaf
scp "${vps}:$file" "$dest\$name"
if (Test-Path "$dest\$name") {
  $size = (Get-Item "$dest\$name").Length
  ssh $vps "/root/zplus-record.sh secondary $env:COMPUTERNAME ok $name $size"
} else {
  ssh $vps "/root/zplus-record.sh secondary $env:COMPUTERNAME failed $name '' 'copy to laptop failed'"
}
```

Run it with `powershell -ExecutionPolicy Bypass -File C:\zplus-backups\pull-backup.ps1`. To run it every day, add it in
**Task Scheduler** (Create Basic Task → Daily → Start a program: `powershell`, arguments
`-ExecutionPolicy Bypass -File C:\zplus-backups\pull-backup.ps1`). The card then shows **Secondary: Backed up** with the
laptop's name.

## 3. Check a backup can be restored (monthly)

Unzip the newest `db-….sql.gz` on the laptop and load it into a test database, as in the laptop copy steps: a backup is
only proven once it has been restored.

## 4. "Take backup now" button (developer login, v2.93.0)

The app cannot run the server's backup script itself (it lives inside a Docker container), so a small job on the
server asks the app every minute whether the developer pressed **Take backup now** (dashboard backup card or
**Setup → Backups**). If so, it runs the same `/root/zplus-backup.sh` as the nightly backup. The card then shows
*Waiting for the server → Backup running → Backed up · Ends with "-- Dump completed"* (usually 1–2 minutes).

One-time set-up in the Hostinger VPS terminal (SSH as root), after sections 1 and 2 work:

```sh
cat > /root/zplus-backup-on-request.sh <<'EOF2'
#!/bin/sh
# Every minute: run a backup when someone pressed "Take backup now" in the app. One at a time (flock).
exec 9>/root/.zplus-backup.lock
flock -n 9 || exit 0
APP=$(docker ps --format '{{.Names}}' | grep '^app-ppc5ypfm2aogcq4hfie2kwhv' | head -1)
[ -n "$APP" ] || exit 0
docker exec "$APP" php artisan backups:claim >/dev/null 2>&1 || exit 0
/root/zplus-backup.sh
# Keep this backup as its own file too, so a later backup the same day does not replace it.
D=$(date +%F); T=$(date +%H%M)
[ -f /root/zplus-backups/db-$D.sql.gz ] && cp /root/zplus-backups/db-$D.sql.gz /root/zplus-backups/db-$D-$T-manual.sql.gz
EOF2
chmod 700 /root/zplus-backup-on-request.sh
(crontab -l 2>/dev/null; echo "* * * * * /root/zplus-backup-on-request.sh") | crontab -
crontab -l
```

Test: press **Take backup now** in the app; within about two minutes the card turns green and says
*Ends with "-- Dump completed": safe to go ahead*. If it says **Not picked up** after 10 minutes, the job above is
not running (check `crontab -l`, and that the app container name in the script matches `docker ps`).

The nightly line (`30 20 * * * /root/zplus-backup.sh`) stays as it is. Manual backups are kept 14 days like the rest.

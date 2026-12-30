# "Updating to a new version" page during a deploy

**What it fixes:** while Coolify redeploys GuardSeva (every push), the old app is stopped and the new one starts and runs
its database updates. For that minute or two the browser showed a blank page with **"no available server"**. That text
comes from Coolify's proxy (Traefik), not from the app: nothing is running that could show a page.

**How it works:** a second, tiny web server (`deploy/maintenance`, nginx with one page) keeps running all the time. A
fallback rule in Coolify's proxy sends visitors to it **only while the app is not there**. As soon as the new version is
running, its own rule wins again and the app opens. The page reloads itself every 20 seconds, so people land back on the
page they were on.

Nothing changes in the app itself. You set this up **once**, in Coolify. About 10 minutes.

---

## Step 1: add the maintenance web server as its own resource

1. Coolify → your **Project** → the same **Environment** as GuardSeva → **+ New** → **Resource**.
2. Choose the same GitHub repository as GuardSeva (`epfraghu/zplus`), branch **`claude/manpower-app-foundation`**.
3. **Build Pack: Dockerfile**. **Base Directory: `/deploy/maintenance`**. Port: **80**.
4. **Domains: leave EMPTY.** (The fallback rule in step 2 gives it the address; a domain here would take the site over.)
5. Name it **guardseva-maintenance**.
6. Settings / Advanced → switch **off "Auto Deploy"** (automatic deployment on push). Important: otherwise it would be
   restarted together with the app on every push, and the page could not show.
7. **Deploy**. It should show **Running (healthy)** after a few seconds.

## Step 2: find its container name

Open the guardseva-maintenance resource. Its container name is shown on the resource page (e.g. in **Logs** or
**Terminal**, the container drop-down). It looks like `guardseva-maintenance-…` or a long code such as `k8s0g4…`.

On the VPS you can also run:

```
docker ps --format '{{.Names}}' | grep -v coolify
```

and take the one that is not the app or the database.

## Step 3: add the fallback rule to the proxy

1. Coolify → **Servers** → your server (`srv1962767`) → **Proxy** → **Dynamic Configurations** → **+ Add**.
2. File name: **`guardseva-maintenance.yaml`**.
3. Paste the contents of **`deploy/maintenance/traefik-fallback.yaml`** from the repository.
4. Replace **`MAINTENANCE_CONTAINER`** (last line) with the container name from step 2. Save.
   The proxy reads the file at once; no restart needed.

The rule has **priority 1** (the lowest). While GuardSeva runs, its own rule (made by Coolify) always wins, so normal use
is not touched.

## Step 4: check it once

1. In Coolify, open the GuardSeva app → **Stop** (or wait for the next push/deploy).
2. Open https://zplus.epf-dashboard.online in a browser: you should see **"Updating to a new version"** with the GuardSeva
   shield, not "no available server".
3. **Start** (or let the deploy finish). Within 20 seconds the page reloads into the app.

If you still see "no available server": the container name in step 3 is wrong, or the maintenance resource is not
running. If you see a certificate warning, check that `certResolver: letsencrypt` in the file is unchanged.

## Notes

- If the whole VPS or Coolify's proxy itself restarts, nothing can show a page; that is rare and not part of a deploy.
- To change the wording, edit `deploy/maintenance/index.html`, push, and press **Redeploy** on the
  guardseva-maintenance resource (it does not redeploy by itself because Auto Deploy is off).
- To remove it: delete the dynamic configuration file, then the resource.
- Tested here: the page itself (desktop and phone). The nginx server and the proxy rule could not be run in the cloud
  session (no Docker there); step 4 is the check on the real server.

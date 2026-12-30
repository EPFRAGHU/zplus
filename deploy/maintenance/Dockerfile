# Tiny always-running web server that shows "Updating to a new version" while the GuardSeva app redeploys.
# Deployed in Coolify as its own resource (Build Pack: Dockerfile, Base Directory: /deploy/maintenance), no domain.
FROM nginx:1.27-alpine
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY index.html /usr/share/nginx/html/index.html
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=3s CMD wget -qO- http://127.0.0.1/maintenance-health || exit 1

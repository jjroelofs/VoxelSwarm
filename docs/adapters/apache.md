# Apache Adapter

For a server you run yourself with Apache and PHP-FPM. Every instance gets its own vhost with a Let's Encrypt certificate, and VoxelSite's own `.htaccess` files stay in force (`AllowOverride All`), so its URL rules and access rules work exactly as shipped.

VoxelSwarm's PHP user never writes web server config. The adapter runs one root helper with sudo, `deploy/apache/voxelswarm-site`, which validates its arguments, writes `/etc/apache2/sites-available/vs-<slug>.conf`, gets the certificate over HTTP-01 and reloads Apache only after `apachectl configtest` passes. A failing step puts the previous vhost back.

## What an instance gets

- `https://<slug>.<base domain>`, and with a custom domain that domain as the primary address: every other name (the subdomain, `www.`) redirects to it. The `www.` variant of an apex domain is added when it already points at the server.
- PHP through the FPM socket in `FPM_SOCKET`, a 600-second proxy timeout for long Studio requests and `CGIPassAuth` for the MCP endpoint's bearer tokens.
- `/_studio/install.php` and the install API answer only to `SERVER_IPS`, so nobody can claim a fresh instance before you install it.
- `meta.json`, and `AGENTS.md`, `CLAUDE.md`, `.claude/` and `.git` in the site folder, answer 404.
- After updating the helper, `voxelswarm-site refresh <slug>` rewrites an instance's vhost.
- Pausing serves `paused.html` with status 503 on every name of the instance.
- Site-specific additions (redirect maps, Basic auth, extra aliases) go in `/etc/voxelswarm/sites/<slug>/*.conf`; the helper includes them inside the HTTPS vhost and never touches them.

## Setup

1. Install Apache with `mod_ssl`, `mod_rewrite`, `mod_proxy_fcgi` and `mod_headers`, PHP-FPM, and certbot.
2. Run VoxelSwarm and its instances in one FPM pool as the user that owns the VoxelSwarm folder, for example `swarm`, listening on `FPM_SOCKET`.
3. Install the helper and its settings:

   ```bash
   install -m 755 deploy/apache/voxelswarm-site /usr/local/sbin/voxelswarm-site
   install -d /etc/voxelswarm && install -m 644 deploy/apache/apache.conf.example /etc/voxelswarm/apache.conf  # then edit
   echo 'swarm ALL=(root) NOPASSWD: /usr/local/sbin/voxelswarm-site' > /etc/sudoers.d/voxelswarm && chmod 440 /etc/sudoers.d/voxelswarm
   ```

4. Point `<base domain>` and `*.<base domain>` at the server.
5. In **Deployment**, choose **Apache (Root Helper)**, set the base domain and press **Test Connection**: the helper checks the socket, the instances folder and the Apache config.

From the shell the helper does the same as the dashboard, for example `voxelswarm-site domain-add shop shop.example.com`.

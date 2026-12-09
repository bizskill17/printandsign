# BizSkill Operations ERP (Print & Signs)

WordPress plugin running at system.printandsigns.in.

## How a release works
1. Make the change.
2. Bump the version in **both** places in `bizskill-operations-erp.php`:
   - header line ` * Version: X.Y.Z`
   - `const VERSION='X.Y.Z'`
3. Add a line at the top of `readme.txt`: `* vX.Y.Z: what changed`
4. Push to `main`.

GitHub Actions then checks the two versions match, runs a PHP syntax check, builds
`bizskill-operations-erp.zip` and publishes Release `vX.Y.Z`.
Pushes that do not change the version do **not** create a release and do **not** reach the live site.

The plugin checks GitHub for new Releases every 6 hours (built-in update checker).
With **Enable auto-updates** turned on for the plugin on the WordPress Plugins page,
WordPress installs new versions automatically (usually within 12 hours), or click **Check for updates**.

## Private repository
If this repo is made private, add a read-only fine-grained token (Contents: Read, this repo only) to `wp-config.php`:

```php
define('BSOERP_GITHUB_TOKEN', 'github_pat_...');
```

## After every release (standing rule)
Also upload the new release ZIP to the Google Drive folder **Print**:
https://drive.google.com/drive/folders/1lt3VXJQDLyKl0xHKZf7DzgTIYlPwjGxN
File name: `bizskill-operations-erp-vX.Y.Z.zip` (the ZIP attached to GitHub Release `vX.Y.Z`).

## Rollback
Restore the previous code, give it a **higher** version number (e.g. 2.10.103), push.
Or download an older Release ZIP and upload it in WordPress (Plugins → Add Plugin → Upload → Replace current).
Always take a backup first: Settings → BizSkill ERP Backup → Download Backup.

## Contents
- `bizskill-operations-erp.php` – the plugin
- `assets/` – CSS, JS, icons
- `lib/plugin-update-checker/` – GitHub update library (YahnisElsts/plugin-update-checker v5.6, MIT)

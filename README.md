# DJ-Extensions Support

Public code-only Joomla/WordPress connector distribution for DJ-Extensions Support. Download versioned ZIPs and checksums from [Releases](https://github.com/indico-sc/dj-login-connectors/releases).

The catalogue, SDK client, credentials, site inventory and workstation configuration are not published here. This repository is generated through a literal source-file allowlist; SOURCE.json records exact file hashes.

Each CMS installation needs its connector. Existing accounts, native authorization and MFA remain active. One-use primary-auth tickets expire after 60 seconds. A delivered ticket is not proof of completed login or MFA.

## Packages

- pkg_djcatalogsso-joomla.zip: Joomla 5/6 and PHP 8.1+.
- dj-catalogue-sso-wordpress.zip: single-site WordPress and PHP 8.1+.
- dj-login-connectors-v0.1.9-rc.1.zip: both packages, BUILD.json and install-cli.php.

Use the normal CMS installer, or the CLI bundle from private staging outside the site's document root. Verify SHA-256 first. Example: `php install-cli.php --cms=joomla --root=/srv/www/site --url=https://cms.example.test/project/ --check-only`. After verification, use the same command without --check-only. The installer never accepts credentials and cannot run as a web endpoint. Keep its private staging until authorized acceptance and cleanup.

Pre-releases are for verification. A download or successful installation does not certify site compatibility. Install only on authorized sites and confirm the correct account/panel after login. WordPress multisite, Joomla3 and transfer of a separate front-door authentication context are outside this release's scope.

cms-sso/build.py reproduces deterministic ZIPs. The WordPress plugin declares GPL-2.0-or-later.

Display names changed in 0.1.9; technical package/plugin IDs, WordPress slug, database tables/options, routes and native MFA are unchanged. Upgrade the existing installation; do not uninstall or create a second plugin. Joomla lists One-time Login and Ticket Authentication as two components of the same Support package.

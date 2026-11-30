# PupperTrak

A dog-sitting tracker for vet info, feeding plans, feeding and supplement logs, and daily "not fed today" alerts. Self-hosted on your LAN with no accounts or external services required.

## Stack

- Laravel 13 API (PHP 8.4, MySQL 8)
- React 19 SPA (TypeScript, TanStack Query, shadcn/ui, Tailwind 4)
- Docker Compose (nginx, PHP-FPM, MySQL, Vite watcher)
- Caddy reverse proxy on the host

## Quick Start

**Prerequisites:** Docker and Docker Compose.

**Installation:**

```bash
git clone <repo-url> puppertrak
cd puppertrak
./init.sh dogs.example.com
```

`init.sh` takes the domain you will serve the app on. Run it with no argument to be prompted, and it defaults to `localhost`.

## Dependency policy

- **72-hour cooldown.** npm (`min-release-age=3` in `.npmrc`) and Composer (`config.policy.cooldown` in `composer.json`) refuse any release less than 72 hours old, which gives the registries time to pull a compromised version before it reaches this project. Bypass it with `--min-release-age=0` (npm) or `--no-cooldown` (Composer) only for a security fix you have vetted.
- **npm install scripts are allowlisted.** `allowScripts` in `package.json` is the only way a dependency's install script runs, and `strict-allow-scripts` fails the install when a package with an install script isn't listed. Review the script, then approve or deny it with `npm install-scripts`.
  - `fsevents` is denied. Its install script only rebuilds the macOS file watcher, which ships prebuilt.
  - `msw` is denied. Its postinstall copies the browser service worker, and the tests only use `msw/node`.
- **npm overrides.** `eslint-plugin-jsx-a11y-x` requires `minimatch` `^10`, which carries a moderate DoS advisory (GHSA-g3hv-75wg-m249), so `overrides` in `package.json` moves it to `^11.0.1`. Remove the override once the plugin ships a release that allows minimatch 11.
- **Composer never runs dependency scripts.** Only the root package's own scripts run. Plugins have to be listed in `allow-plugins`:
  - `dealerdirect/phpcodesniffer-composer-installer` registers the Slevomat standard with phpcs.
  - `pestphp/pest-plugin` builds the list of Pest plugins, including the Laravel plugin.
  - `php-http/discovery` is denied ahead of time. It isn't installed, but if a dependency pulls it in, its plugin would add HTTP client packages to the project during install.
- **Toolchain floors.** You need Node 24, npm 11.16 or later, and Composer 2.11 or later, because older versions silently ignore these settings. Run Composer through the app container, which pins 2.11; a host Composer may be older. `engine-strict` makes npm 10 stop with `EBADENGINE` before it installs anything, so CI needs no separate version check.

## License

AGPL-3.0

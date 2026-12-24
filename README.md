# Paani Alert

Mobile-first, bilingual (English/اردو) site where Karachi residents report whether water came to their area and photograph pipe leaks. Laravel 13 + Inertia v3 + React, SQLite by default.

Statuses, leak tickets and next-supply estimates come from resident reports. They can be wrong and are not an official water utility schedule; the site says so on every public page.

## Requirements

- PHP 8.3+ with the `gd` and `exif` extensions
- Composer, Node.js and npm

## Setup

```bash
composer setup          # install, create .env, generate key, migrate, build assets
php artisan storage:link  # serve uploaded leak photos from /storage
composer run dev        # app on http://localhost:8000 with Vite hot reload
```

Area names and locations are seeded by `php artisan db:seed` (`AreaSeeder`).

### PHP upload limits

Leak photos are limited to **5 MB** by the app. The browser shrinks large phone photos (longest edge 2048 px, JPEG) before upload, so most uploads are well under 2 MB, but PHP must still accept a full 5 MB file. PHP's stock defaults (`upload_max_filesize = 2M`, `post_max_size = 8M`) are too low. In `php.ini` set at least:

```ini
upload_max_filesize = 6M
post_max_size = 8M
```

Check the values your server actually uses with `php -i | grep -E "upload_max_filesize|post_max_size"` (the CLI and PHP-FPM can use different `php.ini` files).

## Demo data

```bash
php artisan db:seed --class=DemoDataSeeder
```

This adds areas, labelled demo supply reports (live statuses plus 30 days of history for estimates) and labelled demo leak tickets with clearly different priorities. It is safe to run more than once. Demo reports are marked as demo in the UI and can be hidden on the supply page with the demo toggle (`?include_demo=0`). Demo leak photos are placeholders, so the site shows "Photo unavailable" for them.

To start over: `php artisan migrate:fresh --seed && php artisan db:seed --class=DemoDataSeeder`.

## Admin dashboard

The leak management dashboard is at `/admin/leaks`, sign-in at `/login`. There is no public registration; only users with the `is_admin` flag can sign in.

Create an admin (you are prompted for the password twice):

```bash
php artisan paani:create-admin you@example.com --name="Your Name"
```

Without an interactive terminal (for example in a deploy script), generate a random password that is printed once:

```bash
php artisan paani:create-admin you@example.com --generate-password
```

Ticket priority = distinct reporting devices × weight + whole days open × weight, counting at most 2 devices per hashed IP network. Weights are in `config/paani.php` under `leak_priority` (env `PAANI_LEAK_PRIORITY_DEVICE_WEIGHT`, `PAANI_LEAK_PRIORITY_DAY_WEIGHT`, `PAANI_LEAK_PRIORITY_MAX_DEVICES_PER_IP`).

## Checks

```bash
php artisan test
vendor/bin/pint
composer types:check   # Larastan
npm run types:check
npm run build
```

# Pani Kab?

**Crowd-sourced water supply alerts for Karachi, in English and Urdu.**

Live: **https://paani-alert.duckdns.org**

Residents tap one button to say whether water came to their area. The site combines those reports into a live status for each area, estimates when water is likely to come next, collects photo reports of pipe leaks for an admin to prioritise, and helps neighbours share the cost of a water tanker.

> **Please read first**
>
> - **Demo data is simulated.** The live site and screenshots use seeded demo reports, leak tickets and tanker groups, all labelled "Demo" in the app. Real reports are mixed in only as people use the site.
> - **Tanker drivers are simulated.** No real tankers or drivers are connected. The driver page is a working feature, but the demo tanker's position is seeded, and in the recordings it was sent from a test browser.
> - **AI only fills in the report.** The "Report in your own words" box uses Google Gemini to suggest an area and a status. The user confirms or corrects that suggestion, and only then is it sent as a normal report. AI does not decide statuses, estimates, leak priority or anything else.
> - **Not official.** Statuses and estimates come from resident reports and can be wrong. They are not a water utility schedule, and every public page says so.

![Pani Kab? home page on a phone](docs/media/home-mobile-en.png)

## Contents

- [The problem](#the-problem)
- [Features](#features)
- [Screenshots and demos](#screenshots-and-demos)
- [How it works](#how-it-works)
- [Tech stack](#tech-stack)
- [Local setup](#local-setup)
- [`.env` settings](#env-settings)
- [Demo data](#demo-data)
- [Admin access](#admin-access)
- [Usage guide](#usage-guide)
- [Tests and checks](#tests-and-checks)
- [Deployment](#deployment)
- [Known limitations](#known-limitations)

## The problem

In much of Karachi, piped water arrives on an irregular schedule, sometimes for only a few hours every few days, and there is no reliable public timetable. Households miss supply windows, buy expensive tanker water, and have no easy way to tell their neighbours, or the people who fix pipes, what is happening on their street. Leaking mains waste water for days because no one knows which leaks matter most.

Pani Kab? ("When will the water come?") puts that local knowledge in one place. Reporting takes one tap, needs no account, and works on a cheap phone in English or Urdu.

## Features

**For residents (no login):**

- **One-tap supply reports** ("Water came" / "No water") for 12 Karachi areas, on a map and as a searchable list.
- **Live area status** for each area: flowing, no water, mixed or not enough reports. It is built from the last 3 hours of reports, with protection against one person or one network skewing it.
- **Next-supply estimate** for each area, with a confidence level and the last 14 days of confirmed supply events.
- **"Report in your own words"**: write in English, Urdu or Roman Urdu (for example "Gulshan mein subah se pani aa raha hai"). AI suggests the area and status, and you confirm or correct it before anything is sent.
- **Leak reports with a photo and map pin.** Location metadata is stripped from photos, and reports within 100 m of each other are grouped into one leak ticket.
- **Saanjha Tanker** (shared tanker): start or join a group in your area to split one tanker into shares. You see an estimated cost per share and the tanker's live position once a driver is on the way.
- **English and Urdu** throughout, with a proper right-to-left layout in Urdu.

**For admins (login required):**

- **Leak dashboard** with tickets ranked by a transparent priority score and a map, plus status changes that record who made them and when.
- **Tanker dashboard**: see full groups, assign a driver, and get a private driver link that expires.

## Screenshots and demos

All media was captured from a separate local database filled with demo data. Phone numbers are blurred.

### Short demos

| One-tap reporting                                                       | AI report box                                                                                          |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| ![One-tap reporting](docs/media/one-tap.gif)                            | ![Report in your own words](docs/media/ai-report.gif)                                                  |
| Tap "Water came" on an area card; the report is recorded straight away. | Roman Urdu text → Gemini suggests _Korangi / No water_ → the user confirms → saved as a normal report. |

| Leak report                                                                                                   | Saanjha Tanker flow                                                                                               |
| ------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| ![Leak reporting](docs/media/leak-report.gif)                                                                 | ![Tanker flow](docs/media/tanker.gif)                                                                             |
| Add a photo, use GPS, add a note, submit → a leak ticket is created. (The photo is a generated illustration.) | A resident joins a group → the assigned driver taps Start → members see the tanker move. The driver is simulated. |

### Mobile

| Supply (English)                   | Supply (Urdu)                      | Estimate and 14-day history            |
| ---------------------------------- | ---------------------------------- | -------------------------------------- |
| ![](docs/media/home-mobile-en.png) | ![](docs/media/home-mobile-ur.png) | ![](docs/media/estimate-mobile-en.png) |

| Report a leak (Urdu)                      | Tanker groups in an area                  | Member's private page                       | Driver page (Urdu)                          |
| ----------------------------------------- | ----------------------------------------- | ------------------------------------------- | ------------------------------------------- |
| ![](docs/media/leak-report-mobile-ur.png) | ![](docs/media/tanker-area-mobile-en.png) | ![](docs/media/tanker-member-mobile-en.png) | ![](docs/media/tanker-driver-mobile-ur.png) |

### Desktop

| Supply (English)                    | Supply (Urdu)                       |
| ----------------------------------- | ----------------------------------- |
| ![](docs/media/home-desktop-en.png) | ![](docs/media/home-desktop-ur.png) |

| Leak map                             | Admin: leak dashboard                   | Admin: tanker groups                      |
| ------------------------------------ | --------------------------------------- | ----------------------------------------- |
| ![](docs/media/leaks-desktop-en.png) | ![](docs/media/admin-leaks-desktop.png) | ![](docs/media/admin-tankers-desktop.png) |

## How it works

All numbers below are the defaults in `config/paani.php`. Each one can be changed with the environment variable shown there.

### Who is "a device"?

There are no resident accounts. The browser keeps a random ID in local storage and sends it with each report. The server stores only an HMAC-SHA256 hash of that ID and a separate HMAC hash of the IP address, both keyed with `APP_KEY`. Raw IDs and IP addresses are never stored.

### Area status (live)

For each area, the server looks at reports from the **last 3 hours**:

1. Each device counts **once**, with its **latest** status.
2. At most **2 devices per network** (hashed IP) count, so one household or one phone with many browsers can't outvote a street.
3. With fewer than **3** counted devices, the area shows **Not enough reports**. Otherwise the majority wins: **Flowing** if more devices say "came", **No water** if more say "none", and **Mixed** on a tie.

The same device can report the same area once every **60 minutes**. Rate limits apply per device (10 a minute) and per network (60 a minute).

### Next-supply estimate

1. **Supply events.** A supply event is confirmed when at least **3** counted devices (same 2-per-network cap) report "came" within **3 hours**. After that, later "came" reports keep the event open only if at least **2 different networks** reported "came" within the trailing 3 hours, so one network can't hold an event open. A new event can start only after a **6-hour quiet gap**, so one long supply isn't counted twice.
2. **Estimate.** Using events from the **last 30 days** (at least **4** are needed), the app takes the **median gap** between event starts. The next supply is predicted at the latest event start plus that median gap.
3. **Confidence.** Variability is the median absolute deviation of the gaps divided by the median gap:
    - **High** when variability is 0.15 or less, shown as a window of ±1 hour.
    - **Medium** when it is 0.35 or less, shown as ±2 hours.
    - **Low** otherwise, shown as ±4 hours.

    Windows are rounded to 15 minutes and shown in Pakistan time (Asia/Karachi).

4. **Overdue.** If the window has passed with no new event, the estimate is marked **overdue** and the confidence badge is hidden. The area panel also lists the **last 14 days** of events.

### Leak reports and priority

- A leak report needs a photo (JPG, PNG or WebP, up to **5 MB**; the browser shrinks large photos to 2048 px first) and a pin inside Karachi. A note of up to 500 characters is optional.
- The server **re-encodes every photo** to strip EXIF, GPS and camera metadata, keeping the correct orientation.
- A report within **100 m** of an open or in-progress ticket joins that ticket; otherwise it creates a new ticket.
- Admins see open and in-progress tickets ranked by:

    **priority = distinct reporting devices × 2 + whole days open × 1**

    At most 2 devices per network count, so repeat reports from one phone count once. Ties go to the older ticket. Each card shows the breakdown, and the weights are configurable.

- Admins move tickets between open, in progress and resolved. Each change records the admin and the time.

### AI rules ("Report in your own words")

- The text box takes up to **300 characters** in English, Urdu or Roman Urdu. A bilingual notice asks people not to include names, phone numbers or addresses.
- The **server**, never the browser, sends the text to Google Gemini (`generateContent`, default model `gemini-3.5-flash-lite`). The API key stays in `.env` and is sent in a request header.
- Gemini must reply with JSON from a fixed set of values: the area must be **one of our area names or "unknown"**, and the status must be **came, none or "unclear"**. The text is passed as untrusted data, and the instructions tell the model to ignore commands inside it.
- The server **checks the answer again**. Unknown, unclear, unlisted or malformed values become empty, and the user must **choose them**. The app never guesses.
- **Nothing is saved until the user taps Confirm.** Confirm sends a normal report through the same endpoint as the buttons, so the same cooldown and rate limits apply.
- The raw text is **never logged or stored**.
- Each attempt times out at 8 seconds (3 seconds to connect). There is **one retry after 500 ms** only on an HTTP 503 (model overloaded), within a 10-second total budget. That is below the browser's 12-second timeout.
- Rate limits: 5 a minute and 30 an hour per device, and 30 a minute per network. If anything fails, the normal buttons still work.

### Saanjha Tanker (shared tanker)

- A resident **starts a group** for their area with a lane landmark, the number of shares (2–20) and the total tanker price (Rs 500–200,000). The creator takes some shares and must leave at least one for neighbours. The **estimated cost per share** is the total ÷ shares, rounded up. **No payments** happen in the app.
- Neighbours **join** with a first name, mobile number and number of shares. A group can't be over-filled; the group row is locked while shares are counted. It becomes **full** when every share is taken. Each phone can join a group once.
- Starting and joining are **rate limited**: per device, 3 starts and 10 joins an hour; per network, 20 starts and 60 joins an hour.
- Joining or starting returns an **unguessable private member link** (`/tanker/m/<48-character token>`). Only the token's hash is stored.
- An **admin** assigns a driver to a full group and gets a **private driver link** (`/tanker/d/<token>`). It is shown once and **expires after 12 hours**; reassigning a driver revokes the old link.
- The driver page shares GPS **only after the driver taps Start**, and stops on **Stop** or **Delivered**. Only the latest position is kept, and it is deleted when sharing stops.
- Member pages refresh every **10 seconds**.

**Who sees what (enforced on the server):**

|                                | Public area page | Members               | Driver          | Admin                       |
| ------------------------------ | ---------------- | --------------------- | --------------- | --------------------------- |
| Share counts, price, status    | ✓                | ✓                     | group size only | ✓                           |
| Lane landmark, tanker position | –                | ✓                     | –               | ✓                           |
| Other members                  | –                | first name and shares | –               | full name, phone and shares |
| Group creator's phone          | –                | ✓                     | –               | ✓                           |
| Driver's name / phone          | –                | name only             | –               | ✓ / ✓                       |

Phone numbers are encrypted at rest. Member and driver pages are sent with `Cache-Control: no-store`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex`, so browsers don't cache them, pass the link to other sites, or let search engines index them.

## Tech stack

- **Backend:** Laravel 13 on PHP 8.3, SQLite. Inertia.js v3 server adapter; Laravel Wayfinder for typed routes.
- **Frontend:** React 19 + TypeScript, Inertia v3, Tailwind CSS v4, Leaflet / react-leaflet with OpenStreetMap tiles. Built with Vite (vite-plus).
- **AI:** Google Gemini API (`generateContent`, structured JSON output), called from the server only.
- **Quality:** Pest feature tests, Larastan (PHPStan), Laravel Pint, `tsc`, and the `vp check` formatter and linter. GitHub Actions runs `composer ci:check` on every push.
- **Hosting:** Nginx + PHP-FPM on one Ubuntu 24.04 VM, with HTTPS from Let's Encrypt (see [DEPLOY.md](DEPLOY.md)).

## Local setup

**Requirements:**

- PHP 8.3 with the `gd`, `exif`, `pdo_sqlite`, `mbstring`, `xml`, `curl`, `intl` and `zip` extensions
- Composer 2
- Node.js 22.18+ or 24.11+ and npm

```bash
git clone https://github.com/abdulhafiz005/paani-alert.git
cd paani-alert
composer setup                                   # composer install, create .env, key:generate, migrate, npm install, npm run build
php artisan storage:link                         # serve uploaded leak photos from /storage
php artisan db:seed --class=DemoDataSeeder       # optional: areas plus labelled demo data (see below)
composer run dev                                 # app server, queue listener, log viewer and Vite with hot reload
```

Open http://localhost:8000. Without demo data, seed the 12 areas with `php artisan db:seed` (this runs `AreaSeeder`).

**Upload limits:** the app accepts leak photos up to 5 MB, but PHP's defaults (`upload_max_filesize = 2M`) are lower. Set at least `upload_max_filesize = 6M` and `post_max_size = 8M` in the `php.ini` that serves the app. Check the active values with `php -i | grep -E "upload_max_filesize|post_max_size"`.

## `.env` settings

`composer setup` copies `.env.example` to `.env`. The settings that matter for this app:

| Setting                                                     | Default                                            | Purpose                                                                                                                                   |
| ----------------------------------------------------------- | -------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_KEY`                                                   | generated                                          | Also keys the HMAC device and IP hashes and phone-number encryption. **Changing it breaks existing hashes and encrypted phones.**         |
| `APP_URL`                                                   | `http://localhost:8000`                            | Used in the private tanker links that admins and the demo seeder print.                                                                   |
| `DB_CONNECTION` / `DB_DATABASE`                             | `sqlite` / `database/database.sqlite`              | Database.                                                                                                                                 |
| `TRUSTED_PROXIES`                                           | empty                                              | Set to the proxy IPs (or `*`) only when behind a load balancer; leave empty otherwise so client IPs can't be spoofed.                     |
| `PAANI_INCLUDE_DEMO_REPORTS`                                | `true`                                             | Whether demo reports count by default (the home page also has a toggle, `?include_demo=0`).                                               |
| `GEMINI_API_KEY`                                            | empty                                              | Google Gemini API key for the AI report box. Without it the box shows a fallback message and the buttons still work. **Never commit it.** |
| `GEMINI_MODEL`                                              | `gemini-3.5-flash-lite`                            | Model for `generateContent`.                                                                                                              |
| `GEMINI_TIMEOUT_SECONDS` / `GEMINI_CONNECT_TIMEOUT_SECONDS` | `8` / `3`                                          | Per-attempt timeouts.                                                                                                                     |
| `GEMINI_TOTAL_TIMEOUT_SECONDS`                              | `10`                                               | Budget for one interpretation including the single 503 retry (keep it below 12).                                                          |
| `GEMINI_THINKING_LEVEL`                                     | `MINIMAL`                                          | Sent as `thinkingConfig.thinkingLevel`; set it empty for models without thinking.                                                         |
| `GEMINI_BASE_URL`                                           | `https://generativelanguage.googleapis.com/v1beta` | API base URL.                                                                                                                             |

Every threshold in [How it works](#how-it-works) can be changed through `PAANI_*` variables. Their names and defaults are in `config/paani.php`, for example:

- `PAANI_SUPPLY_COOLDOWN_MINUTES`
- `PAANI_ESTIMATE_EVENT_QUIET_GAP_HOURS`
- `PAANI_LEAK_PRIORITY_DEVICE_WEIGHT`
- `PAANI_TANKER_DRIVER_LINK_HOURS`
- `PAANI_FREE_TEXT_MAX_CHARACTERS`

## Demo data

```bash
php artisan db:seed --class=DemoDataSeeder
```

This runs `AreaSeeder` and then adds data marked `is_demo` and labelled "Demo" in the UI:

- **Live supply reports** from the last 3 hours, so all four statuses appear: 4 areas flowing, 3 with no water, 3 mixed and 2 with not enough reports.
- **30 days of supply events** covering high, medium and low confidence, overdue and not-enough-history estimates.
- **Leak tickets** with clearly different priority scores (about 18, 12, 8 and 6) plus one resolved ticket. Their photos are placeholders, so the site shows "Photo unavailable".
- **One tanker group per stage:** forming, full, on the way and delivered. They use fake names and `+92300000…` numbers. The seeder **prints the private member and driver links once**; only hashes are stored, so save them if you need them.

The seeder is safe to run again: each kind of demo data is added only if none exists yet. The live statuses fall out of the 3-hour window after a while, so reseed shortly before a demo. Locally, start over with:

```bash
php artisan migrate:fresh --seed && php artisan db:seed --class=DemoDataSeeder
```

In production `migrate:fresh` is blocked on purpose. [DEPLOY.md](DEPLOY.md) has a reseed that removes only demo rows.

## Admin access

Create an admin on your own installation:

    php artisan paani:create-admin you@example.com --name="Your Name"

Demo admin access for hackathon judges is available on request.

## Usage guide

### Residents

1. **Pick a language** with the EN / اردو switch at the top. Your choice is remembered on this device.
2. **Report water:** find your area on the map or in the list (there's a search box), then tap **Water came** or **No water**. You can report each area once an hour.
3. **Or write it in your own words:**
    1. Type a short message such as "Korangi mein 3 din se pani nahi aaya".
    2. Tap **Check my report**.
    3. Check the suggested area and status, and correct them if needed. If something was unclear, you'll be asked to choose.
    4. Tap **Confirm & report**.

    Don't include personal details.

4. **See the estimate:** tap **Estimate & 14-day history** on an area for the next likely supply window and recent supply events.
5. **Report a leak:**
    1. Open **Report Leak** and add a photo.
    2. Tap **Use my GPS**, or tap the map to place the pin.
    3. Optionally add a note, then submit.

    You'll see whether a new ticket was created or your report joined an existing one nearby. The **Leaks** page shows all tickets on a map, with status filters.

6. **Share a tanker:**
    1. On an area card, tap **Saanjha Tanker**.
    2. Join an existing group, or start one with your lane landmark, the number of shares and the total price.
    3. You'll be taken to your **private group page**. This device remembers it, so the area page shows "Open your group". Keep the link private.
    4. Once a driver is on the way, the tanker appears on the map. Pay the driver directly; there are no payments in the app.

### Drivers

1. The admin sends you a private link. It works for 12 hours.
2. Open it on your phone and tap **Start (share location)**. Allow location access when the browser asks. Keep the page open while driving; it sends your position about every 8 seconds.
3. Tap **Stop sharing** to pause, or **Delivered** when done. Either way, sharing stops and your last position is deleted.
4. The page shows the area and group size only. The admin gives you the delivery details.

### Admins

1. Sign in at `/login`.
2. **Leaks** (`/admin/leaks`): tickets are ranked by priority, with the score breakdown on each card and a map. Move tickets between **Open**, **In progress** and **Resolved**; the last change shows who made it and when. Recently resolved tickets are listed so you can reopen them.
3. **Tankers** (`/admin/tankers`): full groups waiting for a driver are listed first, with the landmark, members and their phone numbers.
    1. Enter the driver's name and mobile number, then tap **Assign**.
    2. **Copy the driver link now.** It is shown only once.
    3. Send it privately to the driver.

    To issue a new link, assign the driver again; the old link stops working.

## Tests and checks

```bash
composer ci:check
```

This is exactly what CI runs:

1. `vp check` (formatting and lint)
2. `tsc`
3. Pint (`--test`)
4. Larastan
5. The Pest suite

The individual commands:

```bash
php artisan test         # Pest feature tests
vendor/bin/pint          # fix PHP style
composer types:check     # Larastan
npm run types:check      # TypeScript
npm run check:fix        # fix frontend formatting
npm run build            # production assets
```

The Pest feature tests cover:

- **Supply:** status rules, the per-device cooldown and per-network cap, and estimate event detection (long supplies, quiet gaps, single-network extension)
- **Leaks:** reporting, clustering, photo sanitising and upload limits; priority ranking and status history
- **Admin:** authentication and access control
- **Saanjha Tanker:** joining, over-filling, expired links, privacy of phones and landmarks, and location updates
- **AI box (Gemini faked):** valid, unclear, unknown-area, malformed, blocked, timeout, 503-retry and prompt-injection cases, plus a check that the raw text is never logged or stored

## Deployment

Production runs on a single Ubuntu 24.04 VM with Nginx, PHP-FPM 8.3, SQLite and Let's Encrypt HTTPS. There is no load balancer.

**[DEPLOY.md](DEPLOY.md)** has the exact commands, in order:

- packages and PHP extensions, Composer and Node
- the production `.env` (the Gemini key is added by hand)
- migrations and seeders, and file permissions
- 10 MB upload limits
- Certbot
- the full Nginx config, which keeps tanker tokens out of the access log
- caching and creating the admin
- update and pre-demo reseed commands

## Known limitations

- **Unverified, crowd-sourced data.** Reports can be wrong or deliberately misleading. Device and network caps limit the damage, but anyone can clear their browser storage or switch networks. There are no accounts or reputation for reporters.
- **Estimates need history.** No estimate appears until an area has at least 4 confirmed supply events in 30 days. Irregular schedules give low-confidence, wide windows.
- **Only 12 fixed areas** of Karachi. Leak pins and tanker GPS are restricted to the Karachi bounding box.
- **Demo and simulated parts:** demo data is seeded and tanker drivers are simulated, as described at the top. Leak demo photos are placeholders.
- **AI depends on Gemini.** It can be slow, overloaded (one 503 retry, then the buttons) or wrong. The user always confirms, and nothing is guessed.
- **Driver tracking needs the page open.** Browsers don't share GPS from a backgrounded web page. There are no native apps or push notifications.
- **No payments, SMS or notifications.** Tanker costs are only estimates, and members can't leave a group or edit it after joining.
- **Admin pages are in English only.** The public site is fully bilingual.
- **One server with SQLite.** That's fine for a city-scale demo, but there is no horizontal scaling. Uploaded photos live on the server's disk; back up the database and `storage/app/public`.
- **Map tiles** come from OpenStreetMap's public tile servers, which have a usage policy; heavy production traffic would need a tile provider.

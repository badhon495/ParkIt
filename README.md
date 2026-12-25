<div align="center">

<img src="public/favicon.svg" alt="" width="88">

# ParkIt

![Laravel](https://img.shields.io/badge/Laravel-13.x-red?style=flat-square&logo=laravel)
![PHP](https://img.shields.io/badge/PHP-8.4+-blue?style=flat-square&logo=php)
![SQLite](https://img.shields.io/badge/SQLite-Database-003B57?style=flat-square&logo=sqlite)
![Vite](https://img.shields.io/badge/Vite-8.x-646CFF?style=flat-square&logo=vite)

Private garages in Dhaka and Chittagong, booked by the hour. Drivers find a space for the time they need, and garage owners earn from a space that would stand empty.

[Live demo](https://parkit-2arc.onrender.com) · [Screenshots](#screenshots) · [Features](#features) · [Run it locally](#run-it-locally)

</div>

![Home page with a search box and the newest garages](docs/screenshots/home.png)

The live demo is on free hosting, so the first page can take up to a minute to open.

## Screenshots

All names, numbers, garages and payments are made-up demo data.

### For drivers

| Find a garage that is free at your time | Pick the hours like parking bays |
|---|---|
| ![Search results with the total price for three hours](docs/screenshots/find.png) | ![Booking page with three hours chosen](docs/screenshots/book.png) |

A paid booking with its review, and the site on a phone:

<p>
  <img src="docs/screenshots/booking.png" alt="Paid booking with a receipt button and a review form" width="48%">
  <img src="docs/screenshots/phone-home.png" alt="Home page on a phone" width="22%">
  <img src="docs/screenshots/phone-book.png" alt="Choosing hours on a phone" width="22%">
</p>

### For garage owners

| Bookings and earnings | The week at a glance |
|---|---|
| ![Owner dashboard with earnings and upcoming bookings](docs/screenshots/owner-dashboard.png) | ![Calendar with free, paid and closed hours](docs/screenshots/owner-calendar.png) |

### For admins

| What needs attention | Every booking |
|---|---|
| ![Admin overview with waiting tasks and a chart of bookings](docs/screenshots/admin-home.png) | ![Searchable list of bookings](docs/screenshots/admin-bookings.png) |

## Features

### Drivers

- **Search by date and hours.** Only garages that are open and free at that time are shown, with the total price. Filter by area, price, place, guard and CC camera.
- **See the garage first:** photos, a map, directions in Google Maps, and reviews from drivers who parked there.
- **Pick hours, not a whole day.** Hours that are taken or closed can not be chosen, and the total updates at once.
- **Pay online** with SSLCommerz, or type in a transaction ID when no payment gateway is set up. Unpaid hours are held for 30 minutes.
- **Cancel for a full refund** until the first hour starts.
- **Stay longer.** Add the next hour if it is still free, as a new booking.
- **Book again** with the same vehicle and hours, print a receipt, and review the garage afterwards.

### Garage owners

- **List a garage** with photos, a pin on the map, opening hours and a price. An admin checks it before drivers can see it.
- **Charge more when it is busy:** a separate price for Friday and Saturday, and one for busy hours.
- **Dashboard:** upcoming, past and cancelled bookings, with the driver's phone number and car.
- **Earnings** by month and by garage, what has been sent and what is still due, and a spreadsheet to download.
- **Week calendar,** and closed days for up to 60 days at a time.

### Admins

- **Overview:** garages to approve, refunds to send, payments to check, and owners to pay.
- **Garages:** check the identity documents, then approve, or turn down with a reason the owner can read.
- **Bookings:** search, correct and delete, and tick off refunds.
- **Payouts:** the amount due to each owner, with a reference for each payment sent.
- **Users:** edit, suspend and delete accounts.
- **Activity log** of what each admin changed.

### Booking rules

- Two drivers can not get the same hour, even when they book at the same moment.
- A driver can have 3 unpaid bookings at most, and book up to one year ahead.
- ParkIt keeps 10% of each booking. Change it with `COMMISSION_PERCENT`; earlier bookings keep their share.
- When an owner changes the address, documents or payment details, or adds photos, the garage needs approval again.
- A garage or owner can not be deleted while a booking, refund or payment is still open.
- Refunds and payments to owners are sent by hand. ParkIt keeps track of them.

## Run it locally

You need [Git](https://git-scm.com/downloads), PHP 8.4 or newer, [Composer](https://getcomposer.org/download/), and [Node.js](https://nodejs.org/en/download) 22.12 or newer.

<details>
<summary><strong>Install these on Ubuntu or Debian</strong></summary>

```bash
sudo apt update
sudo apt install git composer php8.4-cli php8.4-xml php8.4-sqlite3 php8.4-mbstring php8.4-curl php8.4-zip
```

If your system has a newer PHP, such as 8.5, change the number in the package names. `php -v` shows your version. Get Node.js from [nodejs.org](https://nodejs.org/en/download), because the packaged one is often too old.

</details>

<details>
<summary><strong>Install these on Windows</strong></summary>

1. Install [Git](https://git-scm.com/download/win) and [Node.js](https://nodejs.org/en/download) with the default settings.
2. Download PHP from [windows.php.net](https://windows.php.net/download/), extract it to `C:\php` and add that folder to your `PATH`.
3. In `C:\php`, copy `php.ini-development` to `php.ini`. Open it and remove the `;` in front of `extension_dir = "ext"` and these lines: `extension=curl`, `extension=fileinfo`, `extension=mbstring`, `extension=openssl`, `extension=pdo_sqlite`, `extension=sqlite3` and `extension=zip`.
4. Run the [Composer installer](https://getcomposer.org/download/).

Use Git Bash for the commands below.

</details>

1. Download the project and its packages, and build the styles:
   ```bash
   git clone https://github.com/badhon495/ParkIt
   cd ParkIt
   composer install
   npm install
   npm run build
   ```

2. Create the settings file and its secret key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Open `.env` and set these three lines. The email and password are for your own admin account:
   ```env
   DEMO_DATA=true
   ADMIN_EMAIL=you@example.com
   ADMIN_PASSWORD=choose-a-password
   ```

4. Create the database, fill it with demo data, and make the photos visible. Answer **Yes** when it asks to create the SQLite database:
   ```bash
   php artisan migrate --seed
   php artisan storage:link
   ```

5. Start the site:
   ```bash
   php artisan serve
   ```

6. Open [http://localhost:8000](http://localhost:8000).

### Demo logins

Everyone signs in at [/signin](http://localhost:8000/signin).

| | Email | Password |
|---|---|---|
| Driver | `driver@parkit.test` | `parkit-demo` |
| Garage owner | `owner@parkit.test` | `parkit-demo` |
| Admin | your `ADMIN_EMAIL` | your `ADMIN_PASSWORD` |

> [!WARNING]
> Anyone can read the two demo passwords. Never use demo data on a site with real drivers and owners.

### Later on

- After downloading a new version, run `composer install`, `npm install`, `npm run build` and `php artisan migrate`.
- Demo bookings are set around today. Run `php artisan db:seed` again to move them to the current dates.
- To change the admin password, change `ADMIN_PASSWORD` in `.env` and run `php artisan db:seed`.
- While editing styles or scripts, run `npm run dev` next to the server to see changes at once.
- Photos can be up to 5 MB each, but PHP allows 2 MB by default. Set `upload_max_filesize=5M` and `post_max_size=64M` in `php.ini`.

### If something goes wrong

| Problem | Fix |
|---|---|
| `could not find driver` | Install or enable the SQLite extension for PHP: `php8.4-sqlite3` on Ubuntu, `pdo_sqlite` on Windows |
| `Vite manifest not found` | `npm install`, then `npm run build` |
| `No application encryption key has been specified` | `php artisan key:generate` |
| `no such table` or `no such column` | `php artisan migrate` |
| Garage photos are missing | `php artisan storage:link` |
| Port 8000 is in use | `php artisan serve --port=8001` |
| Permission denied in `storage` (Linux, Mac) | `chmod -R u+rwX storage bootstrap/cache` |
| A change in `.env` does nothing | `php artisan config:clear`, then restart the server |

For anything else, read the end of `storage/logs/laravel.log`.

To start over, run `php artisan migrate:fresh --seed`. **This deletes everything in the database.**

## Optional services

ParkIt runs without any of these. Add the settings to `.env` to switch one on.

### Online payment

Drivers pay through the SSLCommerz checkout. In sandbox mode no real money moves.

1. Register a free [test store](https://developer.sslcommerz.com/registration/). The store ID and password arrive by email.
2. Add them to `.env`:
   ```env
   SSLCOMMERZ_STORE_ID=your-store-id
   SSLCOMMERZ_STORE_PASSWORD=your-store-password
   SSLCOMMERZ_SANDBOX=true
   ```

To try it, book a garage, press **Pay**, choose **Mobile banking**, then **bKash**. The test page has **Success** and **Failed** buttons, and any OTP works.

> [!IMPORTANT]
> Without a store ID, drivers type in a transaction ID and nothing checks that it is real.

### Email

Password reset and email confirmation need a mail server. By default, emails are only written to `storage/logs/laravel.log`, and new accounts do not have to confirm their address. To send emails, set `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS` from your mail provider. There are no emails about bookings.

### Google sign-in

This works for people who already have an account with the same email.

1. In the [Google Cloud console](https://console.cloud.google.com/apis/credentials), create an **OAuth client ID** for a web application.
2. Add `http://localhost:8000/auth/google/callback` as an authorized redirect URI. For a live site, use its own address.
3. Set `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and `GOOGLE_REDIRECT_URI` in `.env`.

### Photo storage

Photos are kept on the server's own disk. To keep them on [Cloudinary](https://cloudinary.com/) instead, set `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY` and `CLOUDINARY_API_SECRET`. Identity documents are stored there as private files.

### PostgreSQL

Install the PHP extension `pdo_pgsql` and set these in `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=your-postgres-host
DB_PORT=5432
DB_DATABASE=your-database-name
DB_USERNAME=your-username
DB_PASSWORD=your-password
DB_SSLMODE=require
```

## Deploying with Docker

The `Dockerfile` builds everything and serves the site on port 10000. At each start the container updates the database and creates the admin account before it opens the site. It is written for [Render](https://render.com/), but does not depend on it.

| Variable | Purpose |
|---|---|
| `APP_KEY` | Required. Get one with `php artisan key:generate --show`. Changing it later signs everyone out and breaks payments in progress |
| `DB_CONNECTION`, `DB_HOST`, ... | Your database, as in [PostgreSQL](#postgresql) |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Your admin account. The password goes back to this value at each start |
| `APP_URL` | The public address, with `https`. Used for links in emails and the return from payment. Render sets this by itself |
| `CLOUDINARY_...` | Needed on Render, which wipes its own disk at every deploy |
| `SSLCOMMERZ_...`, `GOOGLE_...`, `MAIL_...` | The [optional services](#optional-services) |
| `COMMISSION_PERCENT` | ParkIt's share of each booking. 10 if you leave it out |
| `DEMO_DATA=true` | Adds the demo garages and accounts, and restores them at each start |

Back up the database before you deploy a new version, because an update can remove old tables and columns.

## Tests

```bash
php artisan test
```

The tests use a temporary database in memory, so your own data is not touched.

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

Maps by [Leaflet](https://leafletjs.com/), with map data © [OpenStreetMap](https://www.openstreetmap.org/copyright) contributors.

---

<div align="center">
  <p>⭐ Star this repo if you found it helpful!</p>
</div>

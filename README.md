<div align="center">

<img src="public/logo.svg" alt="" width="320">

# ParkIt

![Laravel](https://img.shields.io/badge/Laravel-13.x-red?style=flat-square&logo=laravel)
![PHP](https://img.shields.io/badge/PHP-8.4+-blue?style=flat-square&logo=php)
![SQLite](https://img.shields.io/badge/SQLite-Database-003B57?style=flat-square&logo=sqlite)
![Vite](https://img.shields.io/badge/Vite-8.x-646CFF?style=flat-square&logo=vite)


**ParkIt** is a comprehensive web application for parking space management and booking. Think of it as **Airbnb for parking spaces** - connecting car owners who need parking with homeowners who have available garage space to rent out.
</div>

## Key Features

### Multi-User System
- **Users/Drivers**: Book parking spaces, manage bookings, view history
- **Homeowners/Owners**: List garages, manage listings, track earnings
- **Administrators**: Full system oversight and management

### Authentication & Security
- **User Registration & Login** with email/phone
- **Google OAuth Integration** for seamless sign-in
- **Password Reset** through an emailed one-hour link
- **Email Confirmation** for new accounts and changed addresses, once a mail server is set up
- **Garage Approval**: an admin checks the documents before drivers can see a new garage
- **Cancellation**: a driver can cancel a paid booking before it starts. An admin sends the full refund from SSLCommerz, then ticks it off on the booking
- **Session Management** with secure authentication
- **Role-based Access Control** (User, Owner, Admin)

### Garage Management
- **List Parking Spaces** with detailed information
- **Image Uploads** for garage listings
- **Slot-based Booking System** with hourly rates
- **Real-time Availability** checking
- **Location & Amenity Details** (CCTV, Guard, Indoor/Outdoor)

### Smart Booking System
- **Time Slot Selection** with conflict prevention
- **Date-based Booking** with availability calendar
- **Vehicle Type Support** (Car, Bike, Bicycle)
- **Transaction Management** with payment tracking
- **Booking Confirmation** with detailed receipts

### Dashboard & Analytics
- **Owner Dashboard**: upcoming, past and cancelled bookings, filtered by garage, with earnings by month and by garage
- **Payouts**: an admin sends owners their earnings by bKash or bank, then records the reference. The owner sees what was sent and what is still due. ParkIt keeps `COMMISSION_PERCENT` of each booking, 10 by default
- **Search by time**: only garages that are open and free at the date and hours you need, with the total price
- **Map, directions and reviews** for each garage
- **Calendar**: owners see their week and close days. They can charge more on weekends and in busy hours
- **Admin tools**: overview, reasons for turning a garage down, suspending users, and a log of admin changes
- **Booking History** for all user types
- **Admin Panel** for complete system management
- **User Management** with profile editing capabilities
- **Parking List Management** with search functionality

### Advanced Search & Filtering
- **Location-based Search** by division and area
- **Filter by Amenities** (CCTV, Guard, Indoor)
- **Price Range Filtering**
- **Real-time Availability** updates

## Live Demo

**Try the live application:** [https://parkit-2arc.onrender.com](https://parkit-2arc.onrender.com)

> **Note:** Hosted on Render's free tier - initial load may take up to 60 seconds if the server is idle.

### Accounts
- **Driver or garage owner**: create an account on the sign-up page. Google sign-in works for an email that already has an account.
- **Admin**: created from your own `.env`, see [Create the admin account](#create-the-admin-account)

## Prerequisites

Ensure you have the following installed on your system:

### System Requirements

| Software | Version | Purpose |
|----------|---------|---------|
| **PHP** | 8.4+ | Backend runtime |
| **Composer** | Latest | Dependency management |
| **Node.js** | 20.19+ or 22.12+ | Frontend build tools |
| **Git** | Latest | Version control |

### Installation Steps

#### 1. Install Git

**Windows:**
```bash
# Download from https://git-scm.com/download/win
# Run installer with default settings
```

**Linux (Ubuntu/Debian):**
```bash
sudo apt update && sudo apt install git
```

**macOS:**
```bash
# Install via Homebrew
brew install git
```

#### 2. Install PHP 8.4+

**Windows:**
```bash
# Download from https://windows.php.net/download/
# Extract to C:\php and add to PATH
```

**Linux (Ubuntu/Debian):**
```bash
# Adds newer PHP versions to Ubuntu. On Debian use https://packages.sury.org/php/
sudo add-apt-repository ppa:ondrej/php
sudo apt update
sudo apt install php8.4 php8.4-cli php8.4-xml php8.4-sqlite3 \
                 php8.4-mbstring php8.4-curl php8.4-zip php8.4-gd
```

**macOS:**
```bash
brew install php@8.4
```

#### 3. Install Composer
```bash
# Visit https://getcomposer.org/download/
# Follow installation instructions for your OS
```

#### 4. Install Node.js (20.19+, 22.12+ or newer) and npm
**Windows:**
```bash
# Download from https://nodejs.org/en/download/
# Run installer with default settings
```
**Linux (Ubuntu/Debian):**
```bash
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo -E bash -
sudo apt install -y nodejs
```
**macOS:**
```bash
brew install node
```
#### 5. Verify Installations
```bash
git --version
php -v
composer --version
node -v
npm -v
```

## Quick Start

### 1. Clone Repository
```bash
git clone https://github.com/your-username/ParkIt.git
cd ParkIt
```

### 2. Install Dependencies
```bash
# Install PHP dependencies
composer install

# Install Node.js dependencies and build the styles (required: pages fail without them)
npm install
npm run build
```

### 3. Environment Setup
```bash
# Copy environment file
cp .env.example .env

# Generate application key
php artisan key:generate
```

### 4. Database Configuration

**Option A: SQLite (Recommended for development)**
```bash
# Already configured in .env. Create the empty file:
touch database/database.sqlite
```

**Option B: PostgreSQL (Production)**
```env
DB_CONNECTION=pgsql
DB_HOST=your-postgres-host
DB_PORT=5432
DB_DATABASE=your-database-name
DB_USERNAME=your-username
DB_PASSWORD=your-password
```

### 5. Run Migrations
```bash
php artisan migrate

# Makes uploaded garage photos visible in the browser
php artisan storage:link
```

#### Create the admin account
Set `ADMIN_EMAIL` and `ADMIN_PASSWORD` in `.env`, then run:
```bash
php artisan db:seed
```
Run it again after changing the password. There is no default admin password.

#### Demo data
Loads invented garages, bookings and accounts so visitors have something to look at. Run it again at any time to restore them and move the bookings to current dates.
```bash
php artisan db:seed --class=DemoSeeder
```

| Demo account | Sign in with | Password |
|---|---|---|
| Garage owner | `owner@parkit.test` | `parkit-demo` |
| Driver | `driver@parkit.test` | `parkit-demo` |

#### Upload limits
Photos may be up to 5 MB each. PHP allows 2 MB by default, so set `upload_max_filesize=5M` and `post_max_size=64M` in `php.ini`.

### 6. Start Development Server
```bash
# Backend server
php artisan serve
# Access at: http://localhost:8000

# Only while editing CSS or JavaScript, to see changes at once
npm run dev
# Vite server runs on: http://localhost:5173
```


## Deploying to Render

The `Dockerfile` builds everything. At each start the container updates the database, creates the admin account and then opens the site. Set these in Render's environment settings:

| Setting | Needed for |
|---|---|
| `APP_KEY` | Always. Keep the current one: changing it signs everyone out and breaks payments in progress |
| `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Always |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | The admin account. Its password goes back to this value at each start |
| `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET` | Keeping uploaded photos. Render wipes its own disk at every deploy |
| `SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD` | Online payment |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Google sign-in |
| `MAIL_MAILER` and the other `MAIL_` settings | Password reset and email confirmation. While `MAIL_MAILER` is `log`, new users do not have to confirm their email |
| `DEMO_DATA=true` | Optional. Loads the demo garages and restores them at each start |
| `APP_URL` | Only with your own domain. Otherwise leave it out, and Render's address is used |

## Email Configuration (Forgot Password)

To enable the forgot password functionality, configure SMTP in your `.env` file:

### Gmail SMTP Setup
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-app-password
MAIL_FROM_ADDRESS=your-email@gmail.com
MAIL_FROM_NAME="ParkIt"
```

### Get Gmail App Password
1. Visit [Google App Passwords](https://myaccount.google.com/apppasswords)
2. Generate a new app password
3. Use this password (not your regular Gmail password)

### Other SMTP Providers
- **SendGrid**: Configure with SendGrid SMTP settings
- **Mailgun**: Use Mailgun SMTP credentials
- **Amazon SES**: Set up AWS SES SMTP

### Apply Configuration
If you cached the configuration, run `php artisan config:cache` again.

## Online Payment (SSLCommerz)

Drivers pay through the SSLCommerz checkout. In sandbox mode no real money moves.

1. Register a free test store at [developer.sslcommerz.com/registration](https://developer.sslcommerz.com/registration/). The store ID and password arrive by email.
2. Add them to `.env`:
   ```env
   SSLCOMMERZ_STORE_ID=your-store-id
   SSLCOMMERZ_STORE_PASSWORD=your-store-password
   SSLCOMMERZ_SANDBOX=true
   ```
3. Set `APP_URL` to the real address of the site, with `https`. SSLCommerz sends drivers back to it.

To try it, book a garage, press **Pay**, choose **Mobile banking**, then **bKash**. The test page has **Success** and **Failed** buttons. Any OTP works.

Without a store ID, drivers enter a transaction ID by hand and nothing checks it.

SSLCommerz also reports payments straight to `/payment/ipn`, which only works on a public server, not on localhost.

## Google OAuth Setup

Enable Google Sign-In for seamless authentication:

### 1. Create Google API Project
1. Go to [Google Developers Console](https://console.developers.google.com/)
2. Create a new project or select existing
3. Enable **Google+ API** for your project

### 2. Configure OAuth Credentials
1. Navigate to **Credentials** → **Create Credentials** → **OAuth 2.0 Client IDs**
2. Set **Application Type**: Web Application
3. **Authorized JavaScript Origins**:
   ```
   http://localhost:8000
   https://your-domain.com
   ```
4. **Authorized Redirect URIs**:
   ```
   http://localhost:8000/auth/google/callback
   https://your-domain.com/auth/google/callback
   ```

### 3. Environment Configuration
Add to your `.env` file:
```env
GOOGLE_CLIENT_ID=your-google-client-id
GOOGLE_CLIENT_SECRET=your-google-client-secret
GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
```

### 4. Test Integration
```bash
# Clear config cache
php artisan config:clear

# Test Google login at
# http://localhost:8000/signin → "Sign in with Google"
```


## Troubleshooting

### Common Issues & Solutions

#### Cache Path Error
```bash
# Clear all caches
php artisan cache:clear
php artisan config:clear
php artisan view:clear
php artisan route:clear
```

#### Permission Denied (Linux/macOS)
```bash
# Fix storage permissions
sudo chmod -R 775 storage bootstrap/cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

#### Missing PHP Extensions
```bash
# Ubuntu/Debian
sudo apt install php8.4-mbstring php8.4-xml php8.4-curl \
                 php8.4-zip php8.4-sqlite3 php8.4-gd

# macOS (Homebrew)
brew install php@8.4
```

#### Composer Issues
```bash
# Clear Composer cache
composer clear-cache
composer install --no-cache

# Update dependencies
composer update
```

#### Database Migration Errors
```bash
# Fresh migration ( Deletes all data)
php artisan migrate:fresh

# Reset migrations
php artisan migrate:reset
php artisan migrate
```

#### Application Key Error
```bash
# Generate new key
php artisan key:generate
```

#### Vite Build Issues
```bash
# Clear node modules
rm -rf node_modules package-lock.json
npm install

# Build for production
npm run build
```

### Performance Tips

- **Enable caching** in production:
  ```bash
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
  ```

- **Optimize autoloader**:
  ```bash
  composer install --optimize-autoloader --no-dev
  ```

- **Use PostgreSQL** for production instead of SQLite

### Getting Help

1. **Check logs**: `storage/logs/laravel.log`
2. **Enable debug mode**: Set `APP_DEBUG=true` in `.env`
3. **Verify environment**: Run `php artisan about`
4. **Database connection**: Run `php artisan migrate:status`

## Tests

```bash
php artisan test
```

The tests use an in-memory SQLite database, so PHP needs the `pdo_sqlite` extension.

## Contributing

We welcome contributions! Please follow these steps:

1. **Fork** the repository
2. **Create** a feature branch: `git checkout -b feature-name`
3. **Commit** changes: `git commit -m 'Add feature'`
4. **Push** to branch: `git push origin feature-name`
5. **Submit** a Pull Request

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

---

<div align="center">
  <p>⭐ Star this repo if you found it helpful!</p>
</div>

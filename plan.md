# ParkIt: audit and improvement plan

Audit of the whole codebase at commit `5e7ab36`. **Fixed** items are done on the `redesign-and-fixes` branch. **Open** items are not started, mostly because they need a product decision.

## Do these when you deploy

1. **Set `ADMIN_EMAIL` and `ADMIN_PASSWORD`, then run `php artisan migrate --force` and `php artisan db:seed --force`.** The old built-in admin login no longer works, so there is no admin until you do this.
2. **Set `APP_URL` to the real site address, with https.** Password reset links and the return from payment are built from it.
3. **Set `SSLCOMMERZ_STORE_ID` and `SSLCOMMERZ_STORE_PASSWORD`** from a free sandbox store. Without them drivers type a transaction ID that nothing checks.
4. **Load the demo data** with `php artisan db:seed --class=DemoSeeder --force`, and run `php artisan storage:link` so the photos show.
5. **Check for accounts that made themselves admin:** `select id, email from users where type = 'admin'`.

Old uploads and logs hold identity numbers, photos and bank details. The owner confirmed these are all fake, so they can stay. Clear `storage/app/public/uploads/` (except `garage_photos/`) and `storage/logs/` before real people use the site.

## Security

| Problem | Status |
|---|---|
| Admin login `admin` / `admin123` was written in the code and published in the README | Fixed. Admin is a normal account created from `.env` |
| Sign-up accepted `type=admin`, so anyone could become admin | Fixed |
| Registering `admin@gmail.com` gave admin rights | Fixed |
| Any visitor could open any booking by its number, and overwrite its transaction ID | Fixed. Only the person who booked can |
| NID, bill and passport photos were stored publicly | Fixed for new uploads. The old ones are fake |
| Full registration forms, including NID and bank details, were written to the log | Fixed |
| Deleting garage photos accepted any path, so an owner could delete other files on the server | Fixed |
| "Forgot password" changed the password of any email typed in, then sent the new one as plain text from a non-secure random generator | Fixed. Sends a one-hour reset link |
| The same form revealed which emails have accounts | Fixed |
| No limit on sign-in attempts | Fixed. Five a minute per account and address |
| Session ID was kept after sign-in; sign-out worked by plain link | Fixed |
| Deleted or demoted users kept access until they signed out | Fixed. The account is reloaded on each private page |
| Known vulnerabilities in locked Composer and npm packages | Fixed. Both audits report none |
| Sign-up and reset forms have no rate limit per visitor | Open. Needs trusted proxy settings for Render first, or all visitors share one limit |
| Email addresses are not verified at sign-up | Open |

## Bugs

| Problem | Status |
|---|---|
| With two bookings on one date, the calendar only blocked the hours of the last one | Fixed |
| Two people booking at the same moment could both get the same hour | Fixed with a row lock. Not load tested |
| Booking accepted past dates, closed hours, no hours and a signed-out user | Fixed |
| A booking with invalid hours could crash the owner and admin pages | Fixed |
| Changing the rent changed the price of past bookings and past earnings | Fixed. Uses the price agreed at booking |
| "Total earnings" included bookings nobody had paid for | Fixed. Shown as two sums |
| Admin "Delete booking" saved the booking instead, because its form was inside another form | Fixed |
| Admin booking edit always changed the vehicle to "car" | Fixed |
| Admin garage page nested one full page inside another; its photo and delete buttons never worked | Fixed. Admins and owners share one page |
| Garages priced 401 to 500 matched no price filter | Fixed |
| The vehicle filter, page-size box and sort arrows did nothing | Removed |
| New NID, bill and passport photos on the edit page were ignored | Fixed |
| Photo paths for identity documents were never saved | Fixed |
| Error messages from redirects were never displayed | Fixed |
| Changing your email to one already in use crashed | Fixed |
| Dates in the booking tables were never recorded, so "newest first" was random | Fixed for new rows |
| Times used UTC instead of Bangladesh time | Fixed |
| Migrations failed on MySQL | Fixed. Suite run on MariaDB 11 |
| `/auth/google/signup/callback` called a method that does not exist | Removed. Nothing linked to it |
| Deleting an owner left garages that could be booked but had no owner | Fixed. Hidden from drivers, visible to admin |
| Any text typed as a transaction ID counted as payment | Fixed once SSLCommerz keys are set. Each payment is checked with SSLCommerz. Failed, successful and high-risk payments were tried on the real sandbox with bKash |
| A payment that arrives after someone else took the hours | Kept and shown to the driver and admin as a refund due. Refunds are made by hand |
| The order page said "confirmed" before payment, and "booked for 10 minutes" with no such limit | Fixed. Unpaid bookings now hold their hours for 30 minutes |

## Speed

| Item | Before | Now |
|---|---|---|
| JavaScript | 86 KB (29 KB compressed) | 1.2 KB (0.6 KB) |
| CSS | 22 KB (4.8 KB compressed) | 13 KB (3.8 KB) |
| Home page photos | 696 KB of stock photos | None. Only the listed garages' own photos, about 30 KB each in the demo |
| Web font | None. The site fell back to Times New Roman | 44 KB |
| Search results | Every garage at once | 12 a page |
| Admin and owner lists | Every row at once, plus a hidden form per booking | 20 or 25 a page |
| Booking and garage lookups | No indexes | Indexed |

Axios, Flatpickr and Tailwind were loaded but not used, so they are gone. Sizes come from the build output; page speed on the live server was not measured.

## Design

The old site had no working stylesheet base: Tailwind 3 commands under Tailwind 4 did nothing. Every page also had its styles written inline.

- One stylesheet and shared form, hour picker and photo components replace the inline styles.
- Colors come from Dhaka streets: CNG green, asphalt, white bay paint, kerb yellow. The typeface is Anek Bangla, which includes the ৳ sign.
- Hours are shown as parking bays. A parked car means taken, stripes mean closed, a yellow car is your choice.
- Pages work on phones, by keyboard, and with labels and errors beside each field.
- Removed: the auto-playing slider, the "safety deposit" and "first in Bangladesh" claims, dead footer links, and a stock photo with a visible Dreamstime watermark.
- The customer reviews are samples and are labelled that way on the page.

## Open: needs your decision

1. **Payments marked high risk are accepted.** SSLCommerz flags some valid payments as risky. For real money, hold those for an admin to review.
2. **Drivers cannot cancel a booking.** Needs a refund rule.
3. **Admins cannot view identity documents.** They are now saved privately, but need an admin-only page to review them, and listings go live without approval.
4. **Google sign-in only works for existing accounts.** Decide whether it should create one.
5. **Only three areas and two divisions exist.** They are in `config/parkit.php`. Areas are not tied to a division.
6. **Deleting a garage deletes its booking history,** including paid bookings. Nobody can do it while bookings or money are unsettled. (Deleting a driver now keeps their paid bookings.)

## Open: technical

1. Create smaller copies of uploaded garage photos. Originals up to 5 MB are shown in small slots. Needs the PHP GD extension.
2. Configure trusted proxies for Render, then confirm links and assets use https.
3. Render's free disk is temporary, so uploads can disappear on redeploy. Use S3-style storage.
4. Replace the custom session login with Laravel's own `Auth`.
5. Drop unused database parts: table `usr_user`, `bookings.tranx_id`, `parking_details.start_time` and `end_time`.
6. Add a unique rule for phone numbers in the database, after cleaning up duplicates.
7. Run the tests automatically on each push.

## Second pass: corner cases (24 December 2026)

Each item below was reproduced first, then fixed. `tests/Feature/CornerCaseTest.php` covers most of them.

**Bookings and payments**
- Two people booking at the same moment never got the same hour, but on SQLite some of the losers saw a crash page. The booking is now retried.
- Unpaid hours that were already over could still be paid for.
- Payment notices were processed even with no gateway set up.
- An owner could delete a garage, or their account, while drivers had paid for upcoming hours there. Admins still can.
- Admins had no way to mark a refund as sent.
- A double click sent a form twice.
- Late in the evening the booking page opened on a day with no hours left. It now opens on tomorrow.
- Bookings could be made for the year 9999. The limit is now one year ahead.

**Accounts**
- `Nadia@x.com` and `nadia@x.com` counted as two people, and so did `+880 1711-223344` and `01711223344`.
- Any text was accepted as a phone number.
- Changing a password left other devices signed in.
- An admin could remove their own admin role or delete their own account.
- With the mail server down, the forgotten password page crashed only for real accounts, which revealed who has one.

**Pages**
- Lists sent where text was expected crashed sign-in, sign-up, password reset and the payment return.
- A bad admin search could redirect to itself forever.
- A page number past the end said "no garages", and an enormous one could crash.
- Saving or deleting a user or booking that no longer exists claimed success.
- Behind an https proxy, links could point to http.
- Errors showed the framework's plain pages. They now say what happened and what to do.

## Third pass: removing what is not needed (24 December 2026)

- Seven settings files that matched Laravel's defaults (`auth`, `cache`, `database`, `filesystems`, `logging`, `mail`, `queue`). `app`, `session` and `services` now hold only what ParkIt changes. The effective settings were compared before and after: none lost, none changed. `php artisan config:publish <name>` brings a file back.
- The sample console command, the unused user factory, and the unused packages `laravel/sail` and `fakerphp/faker`. `mockery/mockery` looks unused but Laravel's test tools need it.
- Unused lines in `.env.example`, `phpunit.xml` and `vite.config.js`.
- Kept on purpose: old migrations, because live databases have already run them.

Page times with 5,000 garages, 2,000 drivers and 100,000 bookings on SQLite: 2 to 10 ms each, with at most 5 queries.

## Fourth pass (24 December 2026)

- An admin email with capitals in `.env` created an account that could not sign in. Fixed.
- A payment already refunded could be reported again and show "refund due" a second time. The refunded reference is now kept in `bookings.refunded_ref`.
- The README called `npm install` optional, but every page fails without the built styles. Corrected, along with the missing step that creates the SQLite file.
- Checked: upgrading a PostgreSQL database made by the original code, all roles in a browser, and a full sandbox payment.

## Package upgrade

- Laravel 12 to 13, Symfony 7 to 8, PHPUnit 11 to 13, Vite 6 to 8, laravel-vite-plugin 1 to 3. The project now needs PHP 8.4 or newer and Node 20.19+ or 22.12+.
- Removed `laravel/tinker`, `laravel/pail` and `concurrently`, along with the `composer dev` shortcut that used the last two. Nothing else used them.
- Laravel 13 renamed the page-number template `pagination::default` to `pagination::bootstrap-3`; `AppServiceProvider` uses the new name.
- The Dockerfile on the `deploy` branch has PHP 8.2.7 and cannot run this version. This branch has its own, see the next section.

## Fifth pass (24 December 2026)

Each bug was reproduced before it was fixed. `tests/Feature/CornerCaseTest.php` covers all but the last three listed under Pages.

**Money**
- With three or more payments for one booking, each new refund reference replaced the last, so a refund could be forgotten. All are now kept.
- An admin saving a booking form opened before the driver paid erased the payment. The save is now refused with an explanation.
- An owner could delete a garage or account while a driver was paying, or while a refund was due. A driver could delete their account, and with it the record of their own refund.
- Drivers whose email is longer than 50 characters could never open the checkout, because SSLCommerz fails on it.
- "0" was accepted as a transaction ID, then shown as unpaid while still holding the hours.

**Pages**
- Text that is not valid UTF-8 crashed Find parking on PostgreSQL. A password with a null character crashed sign-up everywhere.
- A badly formed photo list crashed photo deletion.
- Garage search with "Any" ignored the search text and listed everything.
- Behind an https proxy, page-number links pointed to http.
- With no Google keys set, the Google address still sent people to a broken Google page.
- On SQLite, several people signing in at once could see a crash page (5 of 72 tries before, none of 144 after).
- After a search opened in a new tab, or a stopped request, the button on the old page did nothing.
- iPhone photos could be refused as HEIC. The photo fields now ask for JPEG, PNG or WebP, which iPhones convert to. Not tried on a real iPhone.

## Sixth pass: open issues (24 December 2026)

This settles several points from the two "Open" lists above.

- **Unpaid bookings:** a driver can have three at most. They can release hours early, which frees a place.
- **High-risk payments** still confirm the booking, but admins see a warning until they tick that they checked it.
- **Identity documents:** admins open them from the garage's edit page. Nobody else can.
- **Sign-up and password reset** allow ten tries a minute per visitor.
- **Photos** go to Cloudinary when its keys are set, resized for the page. Identity documents go there as private files. Photo addresses saved by the live site keep working.
- **Deployment:** a new Dockerfile on PHP 8.5. Rehearsed on a PostgreSQL database made by the `deploy` branch's own migrations. See "Deploying to Render" in the README.
- **Tests** run on GitHub at every push, once this branch is there.

Still open, because they need a decision or your data:

1. Refund rule for drivers who cancel a paid booking.
2. Whether an admin must approve new garages before drivers see them.
3. Whether Google sign-in should create accounts.
4. Email verification, which needs a working mail server.
5. Unused database parts (`usr_user`, `bookings.tranx_id`, `start_time` and `end_time`) and duplicate phone numbers. Removing them deletes live data, so take a backup first.

## Seventh pass (24 December 2026)

About 36,000 junk requests were sent to every address except the start of Google sign-in, as a visitor, driver, owner and admin, on SQLite and PostgreSQL. A clean checkout was installed and tested the way GitHub does it.

- The payment return page crashed for booking 0.
- Deleting a garage, or replacing its documents, left the ID photos the live site had put on Cloudinary, where anyone with the link can open them. They are now deleted too.
- A garage could be listed in "Badda, Chittagong". Areas now belong to a division, and Chittagong has Agrabad, Halishahar and Nasirabad. Edit the list in `config/parkit.php`.
- One test passed only on a computer with a Google key in `.env`, so the automatic tests on GitHub would have failed.
- Checked: a container that cannot update its database stops instead of opening the site.

## Eighth pass (24 December 2026)

Every feature was checked again. Each bug below failed a test before it was fixed, except the rent limit, which comes from the gateway's documentation.

- A new password with a space at either end was saved without it, so the person could not sign in again.
- An admin could mark an ended booking as paid after another driver had booked the same hours.
- After a hold ended, a driver could still pay for a garage whose owner had left, or for hours the owner had since closed.
- Releasing a booking that was already paid answered that its hours were free, although nothing had changed.
- An admin could turn an owner with garages into a driver. Drivers could still book those garages, but the owner could no longer open them.
- Rent went up to ৳99,999 an hour, and SSLCommerz refuses totals over ৳500,000. The highest rent is now ৳20,000.
- On a phone-sized Chrome window, the booking calendar opened only from its small icon. It now opens from anywhere in the field.

## Approval, email confirmation and refunds (24 December 2026)

- **New garages** stay hidden until an admin opens them from the garage list, checks the documents and approves them. Existing garages count as approved. An approved garage stays approved when its owner edits it.
- **Email confirmation:** a new account, or one with a changed email, must open an emailed link before it can book or list. It applies only when `MAIL_MAILER` is something other than `log`. Existing accounts count as confirmed.
- **Cancelling a paid booking** gives a full refund until the first hour starts. The hours are free at once, and admins see "Refund due". Sending the money through SSLCommerz is still done by hand.

This settles points 1, 2 and 4 of the open list in the sixth pass.

## Owner earnings and payouts (25 December 2026)

- A paid booking counts as earned the day after it happens. Before that it is shown as "Paid for coming days".
- Admins record payments to owners per garage on `/admin/payouts`. If the amount due changed after the page was opened, nothing is recorded. A mistake is undone on the booking's edit page.
- Bookings with an unchecked high-risk payment are left out of payouts until an admin checks them.
- Deleting a driver used to delete their paid bookings, and with them the owner's earnings. Those bookings now stay, without the driver's details.
- A driver with a paid booking ahead must cancel it, for the refund, before deleting their account.
- Paid bookings from before this change show as due. Record any that were already sent.

## Thorough pass over the new features (25 December 2026)

- One transaction ID can no longer be typed for two bookings, or changed after the owner has been paid.
- Typing a transaction ID while the same booking is being cancelled can no longer mark it paid.
- Admins see how many bookings need a refund or a payment check, and can list only those.
- The Payouts page lists each booking and its transaction ID, so an admin can check the money arrived.
- A garage holds eight photos in all. Before, every edit could add eight more.
- A driver must release an unpaid hold before deleting their account, because a payment may be on its way.
- Speed was measured with 20,000 garages and 200,000 bookings: every page under 0.05 seconds, Payouts 0.23 seconds (was 1.2 with everything unsent).

## Security and unused code (25 December 2026)

- Composer and npm report no known vulnerabilities, and no real keys or passwords were found in the git history.
- Added a Content-Security-Policy, so an injected script does not run and no site can frame ours. It is off while `APP_DEBUG` is true.
- Sign-in also has a limit of 30 tries a minute per visitor. The password reset form has the same limit as the other forms.
- Turned off the web address Laravel adds by default for the private document folder.
- A test now visits every route and fails if a private page is left open.

## New features (25 December 2026)

- **Drivers:** search by date and hours, a map with directions, reviews, "Book again", adding the next hour as a new booking, and a printable receipt.
- **Owners:** a week calendar, closing days to new bookings, a weekend rent and a busy-hours rent, and earnings as a CSV file.
- **Admins:** an overview, turning a garage down with a reason, suspending a user, deleting a review, and a log of every admin change.
- ParkIt keeps `COMMISSION_PERCENT` of each booking, 10 by default. The amount is saved with the booking, so older bookings keep theirs.
- The busy-hours rent counts only when it is higher than that day's rent. Friday and Saturday are the weekend. The rule is in `Garage::price()` and again in `app.js`, for the total on the booking form.
- Closing a day, turning a garage down or suspending its owner stops new bookings. Bookings already made stand.
- Map pictures come from OpenStreetMap's free server, which is meant for light use. A busy site needs a paid map provider.
- Dropped from the database because nothing used them: table `usr_user`, `bookings.tranx_id`, `parking_details.start_time` and `end_time`.
- Not built: emails for bookings, cancellations and reminders.

## Last gaps closed (25 December 2026)

- Deleting an owner's account also deletes their identity documents, numbers, bank details and garage photos.
- Admins, like owners, cannot delete a garage or an owner while bookings, refunds or earnings are unsettled. A paid booking cannot be deleted at all; if the payment was not real, clear its transaction ID first.
- When an owner changes the address, map pin, identity or payment details, or adds photos, the garage needs approval again. Rent, hours and features change at once.
- A suspended person can sign in, but only to see and cancel their own bookings.
- Tested on PostgreSQL with simultaneous requests: closing a day against new bookings, and several people taking the same next hour.


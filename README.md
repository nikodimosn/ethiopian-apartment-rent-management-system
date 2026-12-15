# Esru Apartment and Building Rent Management System

A mobile-friendly PHP + MySQL web app for tracking monthly rent payments.
The owner registers tenants and assigns houses. Tenants log in on their phone, see what they owe, copy the
CBE / telebirr account number, pay, and upload a screenshot with the transaction reference. The owner
approves or rejects each payment, and the tenant gets a receipt.

## Features

**Owner (admin)**
- Dashboard: money collected this Ethiopian month, payments to review, overdue total, occupancy, late tenants
- Buildings and units (houses, apartments, shops, offices…) with monthly rent
- Register tenants (phone, ID, emergency contact, ID photo) and assign a house with a lease (start/end date, rent, deposit, due day)
- Auto-generated temporary password, with Copy / SMS / Telegram share buttons. Tenants must change it on first login
- Review payments: see the screenshot, reference number, amount and months, then **Approve** or **Reject with a reason**
- Fraud checks: a reference number can't be used twice, warnings for reused screenshots and wrong amounts
- Record cash payments manually
- Monthly bills page per Ethiopian month, with **CSV export** (opens in Excel)
- Payment accounts (CBE, telebirr, CBE Birr, other banks) with optional USSD code and app link
- End a lease (unit becomes vacant), reset a tenant password, disable a login
- Staff / manager accounts

**Tenant**
- Home screen showing the amount due, due date and overdue status
- Pay page: choose months (or pay future months **in advance**), copy the account number and the amount, dial the USSD code, upload the screenshot and reference number
- Payment history with status, the reject reason if any, and a printable **receipt** (Print / Save as PDF)
- Notifications for due-soon, due-today and overdue reminders, plus approved/rejected updates

**System**
- **Ethiopian calendar**: rent is billed per Ethiopian month (Meskerem … Nehase; Pagume is not billed), with Gregorian dates shown too
- Overpayments are kept as credit and used automatically for the next months
- Daily automatic billing and reminders
- Optional SMS through any Ethiopian SMS gateway that has an HTTP API
- Installable on the phone home screen (PWA)
- Security: password hashing, CSRF protection, login rate-limit, and screenshots that only the owner and that tenant can see

## Requirements
- PHP 8.1 or newer (with the pdo_mysql and fileinfo extensions, which most hosts have)
- MySQL 5.7+ or MariaDB 10.3+
- Apache (the included `.htaccess` files protect the uploads), or Nginx (see below)

## Install on your computer (XAMPP / WAMP)
1. Copy the `esru` folder into `C:\xampp\htdocs\`.
2. Open **phpMyAdmin**, create a database called `esru_rent` (collation `utf8mb4_general_ci`).
3. Select it, go to **Import**, and import `install.sql`.
4. Open `config.php` and set:
   - `'base_url' => '/esru'` (the folder name)
   - the database user and password (XAMPP default: user `root`, empty password)
5. Open http://localhost/esru in your browser.

## Install on hosting (cPanel)
1. Upload the files to `public_html` (or a sub-folder) with File Manager, and extract them.
2. In **MySQL Databases**, create a database and a user, and give the user ALL privileges on it.
3. Import `install.sql` with phpMyAdmin.
4. Edit `config.php` with the database name, user and password, and set `base_url` (`''` if at the domain root).
5. Make sure the `uploads` folder is writable (permission 755 or 775).
6. *(Recommended)* **Cron Jobs**: add a daily job:
   `php /home/YOURUSER/public_html/cron/daily.php`
   Without it, billing still runs once a day when anyone opens the app.
7. Use **HTTPS** (free SSL in cPanel). It is needed for "Add to Home screen" and for safety.

## First login
- Phone: **0911000000**
- Password: **admin123**

You will be asked to change the password straight away. Then:
1. **Settings**: set your business name and contact phone.
2. **More → Payment accounts**: put in your real CBE account number, telebirr number and so on.
3. **Units**: add your building and its houses/units with the monthly rent.
4. **Tenants → Register tenant**: enter their details, pick the house, set the rent and due day, and share the login details.

## How billing works
- Each active lease gets one bill per Ethiopian month, starting from the lease start date.
- The due date is the "due day" of each Ethiopian month (for example, Tahsas 5).
- The next month's bill appears 10 days before it is due.
- Reminders go out X days before (set in Settings), on the due day, and 1, 7, 14 and 30 days late.
- When a payment is approved, the money pays the selected months first, then the oldest unpaid months. Anything left over becomes credit.

## SMS (optional)
In `config.php` set `sms.enabled => true` and fill in your provider's API URL, token and sender name.
The app sends a JSON POST like `{"to": "09…", "message": "…"}` with a Bearer token. Change `to_field` /
`msg_field` if your provider uses other names, or adjust `send_sms()` in `includes/functions.php`.
While SMS is disabled, messages are written to `uploads/sms.log` (passwords are masked).

## Nginx
Add these rules so private files can't be downloaded directly:
```
location ^~ /uploads/  { deny all; }
location ^~ /includes/ { deny all; }
location ^~ /cron/     { deny all; }
location ~ /(config\.php|install\.sql)$ { deny all; }
```

## Folder structure
```
admin/        owner pages (dashboard, payments, tenants, units, bills, accounts, settings)
tenant/       tenant pages (home, pay, history)
includes/     database, helpers, Ethiopian calendar, billing engine, layout
assets/       CSS, JavaScript, icon
cron/         daily.php for the cron job
uploads/      screenshots and ID photos (not publicly accessible)
receipt.php   printable receipt          file.php   secure file viewer
install.sql   database                   config.php settings
```

## Ideas for the next version
- Automatic payment confirmation through a payment gateway (Chapa, SantimPay, ArifPay…) instead of screenshots
- Amharic language interface
- Late fees, utility bills (water, electricity), maintenance requests
- SMS login codes (OTP) instead of passwords

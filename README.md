# Cash Flow Empire — IONOS PHP/MySQL MVP

This is a deployable starter application for an existing IONOS Web Hosting account.
It provides:
- Customer registration and login
- Individualized credit-dispute letter drafting from facts supplied by the customer
- Business funding application intake
- A manually maintained lender directory and basic criteria matching
- Admin view of users, credit cases, funding applications, and lender records

## Important scope and compliance limits

This is an MVP foundation, not a licensed lending system or a production credit-repair operation.
It does NOT make credit decisions, approve/deny loans, pull credit reports, submit disputes, transmit
applications to lenders, collect payments, or service loans. Do not advertise those functions as live.
Do not accept Social Security numbers, full account numbers, bank credentials, or full credit reports
until you have completed a security/privacy review and implemented appropriate secure document handling.
The dispute writer only uses facts the customer enters. It must not invent inaccuracies, identity theft,
legal violations, dates, balances, or supporting evidence.

Before offering credit-repair services, consumer lending, brokering, or lender referrals, obtain legal
and compliance advice about applicable federal/state licensing, CROA, FCRA, GLBA/Safeguards Rule,
ECOA/FCRA adverse-action, privacy, advertising, fee, and referral requirements.

## Requirements

- IONOS Web Hosting with PHP 8.1+ (8.2+ recommended)
- MySQL/MariaDB database
- PHP extensions: PDO MySQL, cURL, OpenSSL, mbstring
- HTTPS enabled for the app hostname

## Deployment outline

1. Create a MySQL database in IONOS.
2. Upload the contents of `public/` to the document root assigned to your app hostname.
3. Upload `app/` and `config/` OUTSIDE the public document root if your IONOS package allows it.
   If not, deny web access to those directories using the supplied `.htaccess` files.
4. Copy `config/config.example.php` to `config/config.php` and enter database credentials.
5. Set a long random `APP_KEY` and optionally an OpenAI API key.
6. Import `database/schema.sql` using phpMyAdmin.
7. Update the paths in `public/index.php` if you placed `app/` or `config/` elsewhere.
8. Visit `https://your-app-domain/install-check.php` to verify PHP configuration, then DELETE that file.
9. Register your own account. In phpMyAdmin, promote it to admin:
   `UPDATE users SET role='admin' WHERE email='YOUR_EMAIL';`
10. Delete `install-check.php`, change the database password if it was shared, and test with fake data.

## OpenAI configuration

Set `OPENAI_API_KEY` in `config/config.php`. Never put the key in JavaScript, HTML, GitHub, or a public file.
If no API key is configured, the app displays a safe configuration message and the rest of the portal still works.

## Folder layout

- `public/` — web-accessible files
- `app/` — PHP application logic
- `config/` — private configuration
- `database/` — SQL schema

## Before production

Have a qualified developer perform a security review. Add secure private file storage, rate limiting,
email verification, password reset, backups, audit logging, consent records, retention/deletion workflows,
and payment-provider integration only after the applicable legal review.

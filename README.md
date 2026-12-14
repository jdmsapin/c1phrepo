# C1PH Registration

All-in-one WordPress registration plugin for **LEVEL XIV: C1PH 2027 Year Starter**.

## What it does

- **Registration form** via the shortcode `[c1ph_registration]` (add `header="yes"` to also show the event title block): EID, personal email, first name, last name, attendance (Onsite at Marriott Grand Ballroom / Virtual via Zoom) and the Data Privacy consent checkbox.
- **Validation**: all fields required, EID must be exactly 3 capital letters + 3 numbers (e.g. ABC123), valid email, and no duplicate EID or email.
- **Thank-you page** shown on the same page after a successful registration.
- **Confirmation email** sent to the registrant (subject and body from the spec, editable), plus an optional notice to admins.
- **Closing message** shown instead of the form when registration is closed, either by a switch or automatically at a set date and time.
- **Admin screen** (wp-admin → C1PH Registrations): counts (total / onsite / virtual), search, filters, sorting, bulk mark verified / pending / rejected, delete, and CSV export (opens cleanly in Excel).
- **Spam protection**: nonce, hidden honeypot field, a limit on failed attempts per IP, and optional invisible Google reCAPTCHA v3 (keys go in Settings, never in this repo).
- The page holding the form is sent with no-cache headers so page caches don't serve a stale form.

All text (event header, thank-you, closing message, email) is editable under **C1PH Registrations → Settings**.

Email placeholders: `{first_name}`, `{last_name}`, `{full_name}`, `{eid}`, `{email}`, `{attendance}`, `{reg_code}`.

### Online ticket

Verified onsite attendees have a ticket page at `https://your-site/?c1ph_ticket=<registration code>` showing their name, EID and a QR code of their registration code, with **Download as PNG** and **Print / Save as PDF** buttons. Put `{ticket_url}` in an email to send each person their link. Pending registrations and virtual attendees see a message instead (editable in Settings → Online ticket, along with the background and logo images). The QR code is drawn in the browser by a bundled library (`assets/vendor`), so the code is never sent to another service. Admins get a **View ticket** link in the registrations list.

### Ticket email

When an **onsite** registration is marked **Verified** (bulk action in the admin list), the attendee automatically gets a ticket email with their QR code and a "View my ticket" button (once per person; "Send / resend ticket email" sends again). The QR in the email is built on the server (`includes/class-c1ph-qr.php`) as an HTML table, so it shows in email apps without images or scripts. Subject and body are editable in Settings → Ticket email; `{qr_code}` and `{ticket_button}` mark where they go.

### Registration code (for QR codes)

Every registration gets a **registration code**: 32 random hex characters (128 bits from PHP's secure `random_bytes`), stored in the `reg_code` column with a unique index. It is not based on the EID, email, row number or time, so it can't be guessed. It is the value to put in the onsite QR code. It shows in the admin list and in the CSV export, and `C1PH_DB::find_by_code( $code )` looks a registration up by it. Registrations saved before this column existed get a code automatically on upgrade.

### Privacy Policy page styling

On the Privacy Policy page (the page set under Settings > Privacy, or any page with the slug `privacy-policy`), the plugin adds the body class `c1ph-privacy` and loads `assets/css/privacy.css`. The text block is shown on a dark glass card with a gold "Data Privacy Notice" title and numbered gold badges. The text itself is still edited in Elementor. Use the `c1ph_is_privacy_page` filter to change which page gets it.

## Install on Cloudways (Deployment via Git)

The repository root **is** the plugin folder.

1. Cloudways → your application → **Deployment via Git**. Add the SSH key it shows to this GitHub repo as a deploy key (read-only).
2. Git remote address: `git@github.com:jdmsapin/c1phrepo.git`
3. Branch: `main`
4. Deployment path: `public_html/wp-content/plugins/c1ph-registration`
5. Click **Start Deployment**, then in wp-admin → Plugins activate **C1PH Registration**.
6. Create a page (e.g. "Register") with the shortcode `[c1ph_registration]`.
7. Under C1PH Registrations → Settings, set the Data Privacy Statement link and, if you want, admin notification emails.

### Automatic deploys

`.github/workflows/deploy-cloudways.yml` asks Cloudways to pull every time `main` changes, so you don't have to click **Pull**. Add these secrets once under GitHub → c1phrepo → Settings → Secrets and variables → Actions:

| Secret | Where to find it |
| --- | --- |
| `CLOUDWAYS_EMAIL` | The email you log in to Cloudways with |
| `CLOUDWAYS_API_KEY` | Cloudways → Account → API Integration |
| `CLOUDWAYS_SERVER_ID` | The number after `/server/` in the app's URL in the Cloudways panel |
| `CLOUDWAYS_APP_ID` | The number after `/access_detail/` in that same URL |

You can also run it by hand from the Actions tab (**Deploy to Cloudways → Run workflow**). Database changes are applied automatically on the next page load. The `.github` folder is copied to the server with the plugin; it only holds this workflow file and is never run by WordPress.

### Caching (Breeze / Varnish)

The plugin sends no-cache headers on the registration page. To be safe, also exclude the registration page URL in **Breeze → Advanced Options → Never Cache the following pages** and in Cloudways **Application Settings → Varnish → Exclusions**.

### Email delivery

WordPress emails go out through the server's mail by default, which often lands in spam. Set up an SMTP add-on (Cloudways Elastic Email add-on, or an SMTP plugin with SendGrid / Mailgun / Google Workspace) and set **From email** in Settings to an address on that domain.

## Data and uninstall

Registrations are stored in the `{prefix}c1ph_registrations` table. Deactivating or deleting the plugin keeps the data. To also drop the table when deleting the plugin, add `define( 'C1PH_REG_DELETE_DATA', true );` to `wp-config.php` first.

## Developer hooks

- `do_action( 'c1ph_registration_created', $id, $data )` fires after each successful registration.

# Debre Hail — Pending Work

Running list of things decided but not yet done. Each item has enough context
to pick up cold in a new session — no need to re-derive the reasoning.
Add new to-dos here as they come up; check one off (or delete it) once it's
actually deployed/confirmed working, not just coded.

## Process notes (not a to-do — how we've agreed to work)

- **Adding people to ChurchCRM**: a handful at a time → add manually via
  People → Add Person (this is how the first deacons/priests were added).
  For a **bulk batch** going forward → use the built-in CSV importer
  (Admin → Set Up Your Data → Import Data → Import People) instead of manual
  entry or any direct DB/API access. Claude has no production access and
  won't be given admin credentials for this — the agreed flow is: give
  Claude the list (names, emails, roles), Claude builds the CSV, the admin
  reviews and uploads it themselves through the official importer (handles
  de-duplication, has an undo/batch history).
  ⚠️ When building that CSV, the **FamilyRole** column must be mapped and
  filled with a valid role (e.g. "Head of Household") for every row —
  otherwise imported people land with family role 0 ("no role"), which
  silently blocks them from ever receiving a portal sign-in email (same
  root cause as the sign-in bug debugged earlier in this project).

## ChurchCRM — Member Portal registration

- [ ] **Build a portal theme to simplify self-registration fields.**
  Override only `register/index.html.twig` via a custom theme (theme files
  shadow the default theme's files at the same relative path — no core files
  touched, upgrade-safe). Changes:
  - Remove `required` from Address1, City, Zip (family-level fields) — make optional.
  - Add `required` to the Email field (currently optional everywhere).
  - Add a small inline nonce'd `<script>` (CSP-compliant, same nonce pattern
    already used in the default template) to keep `FamilyRegister.js`'s
    client-side validators in sync with the new required/optional set —
    that JS file is a shared asset loaded via `asset()`, not `themeAsset()`,
    so it can't be overridden per-theme directly.
  - **Explicitly out of scope**: real server-side enforcement that email is
    required (rejecting a request with no email in
    `src/api/routes/public/public-register.php`). No plugin hook or config
    seam exists for that; it would need a direct core-file edit that breaks
    on every ChurchCRM upgrade. Decided to skip this — client-side-only is
    an acceptable risk for a small internal church portal.
  - Where the new theme lives and how it's activated (admin picks it as the
    active portal theme) still needs checking against `ThemeManager.php`
    when this is picked up.

## ChurchCRM — Member Sign-in Rule

- [ ] Decide on and set an explicit **Minimum Age** value for the Member
  Sign-in Rule (Admin → Settings → Member Portal → "Who may sign in").
  Currently left at whatever the default is — never explicitly decided.

## Employee Attendance plugin — deployment

- [ ] **Deploy the Employee Attendance plugin (Phase 1 + Phase 2) to the VM.**
  Code is written, committed and pushed to `master` (admin check-in/absence
  with reason, plus member self-check-in with required admin approval via
  the Member Portal). Deployment steps were given to the user but not yet
  confirmed done:
  1. SSH to the VM, `git pull` in the deploy directory.
  2. `docker compose up -d` (picks up the new plugin volume mount).
  3. Activate the plugin in Admin → Plugins.
  4. Set the "employees" Group and tracked Event Type(s) under
     `/plugins/employee-attendance/settings`.
  5. Confirm staff dashboard and member self-check-in page both work end to end.

## Infrastructure

- [ ] **Set up automatic database backups** (cron `mysqldump`, or the core
  `external-backup` plugin discovered earlier as a possible path). Not done yet.
- [ ] **Register/assign the backup Kiosk tablet device.**
- [ ] **Switch `SITE_DOMAIN`** from the current free sslip.io hostname to a
  real subdomain of `eotcgbg.org`, now that the user has confirmed one.com
  domain admin access for the church's real domain.

## Website / WordPress (eotcgbg.org)

- [ ] **Fix the "Sticky Social Link" plugin XSS vulnerability** on
  `www.eotcgbg.org` — deactivate & delete it via `wp-admin` → Plugins.
  Guidance given, not yet confirmed done.

## Deferred (lower priority, explicitly parked by the user)

- [ ] Member Portal theming/branding — colors + hero background photo.
- [ ] Research/design Swish or other Swedish bank-transfer payment integration.

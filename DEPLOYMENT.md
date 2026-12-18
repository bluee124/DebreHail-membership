# Deploying the membership/attendance pilot (ChurchCRM)

This is the step-by-step for getting a real, live ChurchCRM instance running
for Debre Hail's pilot month — on a free Oracle Cloud VM, with a free HTTPS
address, no domain access required to start.

**How it fits together:** Oracle Cloud gives you a free always-on Linux VM.
On it, Docker runs three containers: the ChurchCRM database (MariaDB), the
ChurchCRM app itself, and Caddy, a reverse proxy that gets you real, free,
auto-renewing HTTPS using [sslip.io](https://sslip.io) (a service that turns
any IP address into a working hostname — e.g. `140.238.12.34` becomes
`churchcrm.140-238-12-34.sslip.io`) — no domain purchase or DNS access
needed. Only Caddy is reachable from the internet; the database and app
containers are not.

When domain access to `eotcgbg.org` becomes available later, switching to a
nicer address like `members.eotcgbg.org` is a one-line change (see the end
of this doc) — nothing else about the setup changes.

---

## 1. Create the Oracle Cloud VM

1. Sign up at [oracle.com/cloud/free](https://www.oracle.com/cloud/free/).
   You'll need an email, phone number, and a card for identity verification
   only — Always Free resources are never charged.
2. Pick a home region close to Sweden (Germany Central/Frankfurt or Sweden
   Central if offered). This can't be changed later without a new account.
3. **Compute → Instances → Create Instance**:
   - Name: `debrehail-membership`
   - Image: **Ubuntu 24.04**
   - Shape: "Change shape" → **Ampere (ARM)** → `VM.Standard.A1.Flex` →
     **2 OCPUs / 12 GB RAM** (well inside the Always Free 4 OCPU/24GB total)
   - Add your SSH public key (`ssh-keygen` on your own machine if you don't
     have one yet)
   - Note the **public IP** once it's created
4. In the VM's attached **Security List** (under its VCN), add ingress rules
   for TCP ports **80** and **443** from `0.0.0.0/0`. Port 22 (SSH) should
   already be open by default — keep it restricted to your own IP if you
   can, for safety.
5. Ubuntu's own firewall can also block ports even when Oracle's security
   list allows them — once connected (step 2 below) run:
   ```bash
   sudo ufw allow 22/tcp && sudo ufw allow 80/tcp && sudo ufw allow 443/tcp && sudo ufw --force enable
   ```

## 2. Install Docker on the VM

SSH in (`ssh ubuntu@<the-public-ip>`), then:

```bash
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
newgrp docker
docker compose version   # confirms Docker Compose v2 is present
```

## 3. Get the deploy files onto the VM

```bash
git clone https://github.com/bluee124/debrehail-membership.git
cd debrehail-membership/deploy
```

## 4. Configure

```bash
cp .env.example .env
nano .env
```

Fill in:
- `SITE_DOMAIN` — `churchcrm.<your-vm-ip-with-dashes-instead-of-dots>.sslip.io`
  (e.g. IP `140.238.12.34` → `churchcrm.140-238-12-34.sslip.io`)
- `CHURCHCRM_DB_PASSWORD` and `CHURCHCRM_DB_ROOT_PASSWORD` — generate each
  with `openssl rand -hex 24`, two different values
- `CHURCHCRM_ADMIN_PASSWORD` — a strong password for the initial
  Administrator account (you'll use this to log in the first time)

```bash
chmod 600 .env
```

## 5. Launch

```bash
docker compose up -d
docker compose ps   # wait until all three show "healthy"/"running"
```

Open `https://<SITE_DOMAIN>/admin/` in a browser. Caddy issues the HTTPS
certificate automatically on first request — this can take a few seconds.

## 6. First login

Sign in as `admin` with the `CHURCHCRM_ADMIN_PASSWORD` you set. Complete the
**Set Up Your Data → Set Up Your Church** flow (not the demo data option —
that's only for evaluation) with the real church name, address, and contact
details.

**Change the admin password immediately** after first login (Admin →
your profile → change password), then treat `CHURCHCRM_ADMIN_PASSWORD` in
`.env` as no longer the real password.

## 7. Configure email (required before creating other accounts)

ChurchCRM needs outbound email for two things the pilot depends on: sending
new staff accounts their sign-in details, and sending members their
passwordless portal sign-in links. Until this is set up, new accounts show
"Email is disabled" and get no welcome email.

Go to **Admin → Email** and enter SMTP settings. Two good free options:

- **If the church already has email hosting** (e.g. Google Workspace on
  `eotcgbg.org`), use that mailbox's SMTP: host `smtp.gmail.com`, port 587,
  an **App Password** (not the normal login password) generated from that
  Google account's security settings.
- **If not**, [Brevo](https://www.brevo.com) has a free tier (300
  emails/day, no cost, no card required) built for exactly this — sign up,
  verify a sender address, and its SMTP & API page gives you a host, login,
  and key to paste in here.

Send a test email from the same Admin → Email page to confirm it works
before moving on.

## 8. Create staff/admin accounts

For each admin or usher:

1. Find or add their person record under **People**
2. Open their profile → **Make User**
3. Set the **Login Name** (defaults to their email — fine to leave as is)
4. Choose an **Access level**:
   - **Administrator** — full access, for the 1-2 people running the system
   - **Custom** — for ushers who only need to run check-in, enable just
     **Manage Events** (leave everything else off)
5. Save — they'll get a welcome email (now that SMTP is set up) with how to
   sign in.

Members don't need this step — anyone with an email on their People record
can sign into the member portal on their own, using the passwordless
email-link/code flow, without an admin creating anything for them.

## 9. Set up the weekly service as an event

**Events → Add Church Event** — create "Sunday Worship Service" (or your
actual service name) as a **recurring weekly** event. This is what staff
check attendance against, and what the Kiosk gets assigned to.

## 10. Attendance — staff check-in (primary)

Any account with Edit Records / Manage Events access can go to
**Events → Check-in and Check-out**, pick the current week's service, and
search-and-tap each person's name as they arrive. Works from a phone or
laptop, no extra hardware.

## 11. Attendance — Kiosk tablet (backup)

For the redundant self-service option:

1. **Groups → Admin → Kiosk Manager**
2. Toggle **Register New Device** on — this opens a 2-minute window
3. On the tablet's browser, go to `https://<SITE_DOMAIN>/kiosk` within that
   window to pair it
4. Back in Kiosk Manager, assign the newly-registered device to the Sunday
   service event (and pick **General Attendance Kiosk** or **Self Check-in
   Kiosk** as its type — these let anyone check themselves in, not just a
   pre-set class roster)

Mount the tablet at the entrance. Members tap/search their own name.

## 12. Backups

Data lives in Docker volumes on the VM. A simple daily backup:

```bash
# Add to crontab -e on the VM:
0 3 * * * cd ~/debrehail-membership/deploy && docker compose exec -T db \
  mariadb-dump -u root -p"$(grep CHURCHCRM_DB_ROOT_PASSWORD .env | cut -d= -f2)" \
  churchcrm | gzip > ~/backups/churchcrm-$(date +\%F).sql.gz
```
(create `~/backups` first, and consider copying these off the VM
periodically — e.g. to Oracle's free Object Storage tier.)

## Later: switching to members.eotcgbg.org

Once you have access to change DNS for `eotcgbg.org`:

1. Add an **A record**: `members` → the VM's public IP (simplest — keeps
   Caddy's automatic HTTPS working exactly as now, no Cloudflare required)
2. In `.env`, change `SITE_DOMAIN` to `members.eotcgbg.org`
3. `docker compose up -d` — Caddy will request a new certificate for the
   new hostname automatically

No other changes needed.

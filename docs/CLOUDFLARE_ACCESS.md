# Put the staff CMS behind Cloudflare Access

`https://marla-cms.lore-club.org` (Providence) is reachable by anyone on the internet;
only the Providence login stands in the way. Cloudflare Access adds a second gate in
front of it: before the login page loads, a visitor must prove they own an allowed
email address, with a one-time code sent to that address. Nothing changes on the
server, and the public catalog (`marla.lore-club.org`) is not affected.

This cannot be bypassed around Cloudflare. The containers listen on 127.0.0.1 only,
so the tunnel is the only way in from outside.

Cloudflare renames dashboard menus from time to time; if a label below has moved,
look for the same thing nearby.

## 1. Turn on one-time PIN login (once per account)

1. Open the Cloudflare dashboard and go to **Zero Trust**. On first use it asks for a
   team name and a plan: the **Free** plan covers up to 50 users.
2. **Settings → Authentication → Login methods → Add new → One-time PIN**. Save.

## 2. Protect the CMS hostname

1. **Access → Applications → Add an application → Self-hosted**.
2. Application name: `MARLA staff CMS`. Session duration: `24 hours`.
3. Add a public hostname: subdomain `marla-cms`, domain `lore-club.org`, path empty.
4. Identity providers: tick **One-time PIN** (and turn on *Instant Auth* if it is the
   only one, so staff go straight to the code form).
5. Add a policy:
   - Name: `MARLA staff`
   - Action: **Allow**
   - Include → **Emails ending in** → `@iu.edu`
     (to restrict to named people, use **Emails** and list each address instead)
6. Save the application.

## 3. Check it

1. In a private browser window, open `https://marla-cms.lore-club.org`. A Cloudflare
   page should ask for an email address.
2. Enter an `@iu.edu` address, then the code from the email. The Providence login page
   loads, and the usual Providence login still applies.
3. Enter a non-IU address. No code arrives, and access is refused.
4. Open `https://marla.lore-club.org`. The public catalog must still load with no
   Cloudflare prompt.
5. In Providence, open *New > Objects > Intake Workflow* and type a title. Search
   results should appear. (The intake screen's background requests carry the Access
   cookie, so they need no exception.)

## Undo

Zero Trust → Access → Applications → `MARLA staff CMS` → Delete. The CMS is public again
immediately.

## Later

If the lab gets an IU Entra ID (Azure AD) app registration, add it as a login method and
use it instead of one-time PINs. Staff then sign in with IU single sign-on and Duo.

# cjs_advert_checks

Annual advert checks for the Training Directory and the Volunteer Directory.

Once a year CJS ask every free advertiser to confirm their listings are still
right. That used to be a CSV export mail-merged in Outlook — which works, but
leaves nothing behind: no record that a check went out, no way to tell who
replied, and so no way to send a reminder that skips the people who already
did.

This app is that record. Each advertiser gets one email and a page showing
only the adverts being checked, with a confirm button against each. The state
it keeps is what makes a round of checks finishable.

`SPEC.md`, beside this file, is the design and the reasoning. This file is how
to run it.

## What it does not do

- **It never deletes an advert.** The worst it does on its own is set
  `advertStatus` to suspended (Training Directory) or archived (Volunteer
  Directory), recording the previous value so it can be put straight back.
- **It never sends without being told to.** Every stage is a button somebody
  presses. Cron only drains the queue.
- **It never decides the deadline has passed.** Taking unconfirmed adverts out
  of view is a reviewed action on a list, which is what CJS asked for.

## Files

| File | What it is |
| --- | --- |
| `CJS_Advert_Checks.class.php` | Tables, tokens, the two shared quirks (`doNotContact`, email normalising) |
| `CJS_Advert_Checks.Sections.class.php` | **The file to read first.** What each of the seven sections is made of |
| `CJS_Advert_Checks.Campaign.class.php` | Selection, build, and every state change |
| `CJS_Advert_Checks.Templates.class.php` | The editable copy and its placeholders |
| `CJS_Advert_Checks.Mailer.class.php` | Queue, Brevo transactional send, bounces |
| `runtime.php` | `cjs_advert_check_page()` — the whole public page |
| `cron.php` | Drains the send queue. Server cron calls this |
| `bounce.php` | Brevo's bounce webhook |
| `check.php` | Diagnostics. Run this before the first campaign |
| `modes/`, `campaigns/`, `templates/` | The admin screens |
| `modes/_ui.php` | The bits of Perch's admin markup these screens repeat |

## A note on the admin screens

They use Perch's own helpers and classes, because the first version invented
its own and looked like it. The things worth knowing before editing them:

- **`.quiet` does not exist.** Neither in `perch/core/assets/css/styles.css`
  nor in the site's own CSS. The first draft used it for every caption and
  aside, so none of them were muted and the screens had no hierarchy. Use
  `cjs_ac_muted()` in the admin (`.inline-help`) and `p.help` on the public
  check page.
- **Field help goes through `$Form->hint('...')` before the field**, not a
  paragraph after it. `field_end()` picks it up and puts it inside the field
  wrapper where Perch styles it.
- **`$HTML->para()` is a bare `<p>`** with no margin, so it sits flush against
  the panel edge while every field is indented. Wrap prose in
  `cjs_ac_instructions()`.
- `checkbox_set()` for a multi-choice field, `PerchSmartbar` for tabs and
  breadcrumbs, `.field-group` for a titled panel, `.badge` (success / info /
  warning / alert, and nothing else) for a status pill, `.button-group` to
  stop small buttons wrapping in a narrow cell.
- Icons are `core/<id>` from `perch/core/assets/svg/core.svg` — check the id
  is in there before using it.

## How a campaign runs

1. **Campaigns → Start a campaign.** Pick the directory, tick the sections,
   give the check-date window and a deadline. Nothing is selected yet.
2. **Build.** Resolves the window into people and adverts and shows you the
   counts, including who cannot be emailed and why. Sends nothing. Safe to run
   again — anything already confirmed keeps its state.
3. **Queue the first email.** Writes the queue and marks the campaign open.
   Cron sends it.
4. **Queue a reminder**, later, to non-responders only.
5. **After the deadline**: take the unconfirmed adverts out of view, then queue
   the follow-up so the email is true when it says they have been removed.
6. **Close** when the stragglers are dealt with. Every check link stops
   working.

A campaign that has never sent anything can be **deleted** from the list — for
a draft built with the wrong dates. Once an email has gone out there is no
delete, only close: the campaign is the record of what was asked and what came
back, and that is worth more than a tidy list. Deleting never changes an
advert, so a check date already rolled forward by a confirmation stays rolled
forward.

A reply at any point counts. Confirming on the page is automatic; for a reply
that arrives by email, open the campaign and press **Confirm** against that
advert — same effect, recorded as having come from staff.

## Test mode: sending everything to one inbox

While CJS are checking the app works, every message it sends can be diverted
to a single address instead of going to advertisers. In `perch/config`:

```php
define('CJS_ADVERT_CHECKS_REDIRECT_TO', 'ranger@countryside-jobs.com');
```

It is a config constant rather than an admin setting on purpose. Turning it
off is the most important step before a real campaign, so it should take a
deployment rather than a mis-click — and nobody should be able to turn it
*on* by accident once real checks are running.

**The dangerous failure is not test mail reaching an advertiser. It is this
being left on, a campaign going out, and everyone believing the advertisers
were asked.** So while it is on:

- every admin screen carries a red warning block;
- the send buttons say where the mail is going — "Queue the first email to 35
  people (all to ranger@countryside-jobs.com)";
- each subject line is prefixed `[TEST → the.advertiser@example.com]`;
- each email carries a banner naming the intended recipient and campaign;
- the send log badges every diverted row and shows both addresses;
- `check.php` reports it near the top.

Amendment notices from the check page are diverted too, so everything about a
trial lands in one place.

### Testing does not use up the real send

A send queued while the redirect is on is stored under a prefixed stage —
`test:initial` rather than `initial`. Without that, testing a campaign would
make it permanently unsendable: the `one_per_stage` unique key would already
hold a row for `initial`, so the genuine email would be skipped as a
duplicate, and the campaign could not be deleted and rebuilt either because
`can_delete()` refuses a campaign that has sent anything.

So the sequence works: test the campaign, check what arrives, remove the
constant, queue the stage again, and the real emails go out. A test send also
does not set the recipient's `sentInitial` / `sentReminder` / `sentFollowup`
timestamps, because nobody was written to.

A row queued as a test will **never** fall back to the advertiser. If the
constant is removed while test rows are still queued, those rows fail with an
explanation rather than being delivered.

### Turning it off

Remove the line from `perch/config` on the server and run `check.php` to
confirm it reports `test redirect — off`. Note that `config.php` switches on
`$_SERVER['SERVER_NAME']`, and the `cjs:8890` case never matches, so both this
development box and production load `config.production.php`; the constant has
been added to both files here. `perch/config` is gitignored, so deploying the
code neither adds nor removes it — it is a by-hand change on each server.

## Deploying

Three steps, two of them easy to forget.

### 1. Register the app

Add `'cjs_advert_checks'` to `$apps_list` in `perch/config/apps.php`.

That file is **not in the repository** (`perch/config` is excluded — see
`.gitignore`), so deploying the code does not add the line. Until it is added
the app does not appear in the menu and nothing else changes.

### 2. Create the two pages

In Perch: Pages → Add Page, one per directory.

| Page | Template | Path |
| --- | --- | --- |
| Training advert check | `advert_check_training.php` | `/training/advert-check/*` |
| Volunteers advert check | `advert_check_volunteers.php` | `/volunteers/advert-check/*` |

The token arrives as a route variable, read as `perch_get('token')`. The route
is **not** set on the page: in Runway it goes on the *master page*
(Pages → Master pages → Advert Check Training), in the "pattern" box:

```text
training/advert-check/[slug:token]
```

Use `[slug:token]`, not `[a:token]`. In this Perch build `a` compiles to
`[a-z]+` — letters only — so a 32-character hex token never matches and the
URL 404s. `slug` is `[a-z0-9\-%\+]+`, which it does match. (`find_token()`
validates the shape properly anyway, so a permissive route costs nothing.)

One more thing the Master Pages screen gets wrong for this: a route saved
there binds to the *master page* (`templateID` set, `pageID` 0), and Perch then
resolves no page record for the request — so the routed URL renders with an
empty `<title>` and ignores the page's `navgroup`. The route row wants
`pageID` set and `templateID` 0, the way the existing provider route is. Both
routes on the dev site have been corrected to that shape.

Both pages and both routes already exist on the dev site (pages 810 and 811,
routes 104 and 105). On production they still need creating.

As a fallback the page also accepts `?token=...`, which is handy for testing
before a route exists.

Set each page's **navgroup** page attribute — `training` or `volunteers` — or
the page renders in the default chrome with no section menu. This is the
attribute from the page's own `default.html` attribute template, stored in
`pageAttributes`, and is *not* the "Navigation groups" checkboxes on the page
settings screen, which are a different Perch feature. The sibling pages
(`/training`, `/volunteers`) carry the same value; both check pages on the dev
site have it set.

Do not use `header.training.php` or `header.volunteers.php` — they are stale
copies of `header.php`. The standard layout plus the navgroup attribute is the
right combination, and the green and blue listing styling comes from the
display templates themselves.

### 3. No republish needed

Worth stating, because it is the opposite of the usual Perch rule and an
earlier draft of this file got it wrong: the per-advert anchors added to
`display_vol_orgs.html`, `display_vol_orgs_2.html` and `display_providers.html`
appear immediately.

`regionHTML` caches `perch_content()` regions. These listings are not regions —
they are rendered at request time by the apps' own runtime functions through
`$Template->render()`, so a template change is live on the next page load.
Verified on the dev site: 94 provider anchors and 12 voluntary organisation
anchors, with nothing republished.

### Then: cron, the webhook, and DNS

Server cron, every five minutes. Either form works:

```
*/5 * * * * /usr/local/bin/php /home/cjsjobs/public_html/perch/addons/apps/cjs_advert_checks/cron.php secret=SECRET
```

```
*/5 * * * * curl -s "https://www.countryside-jobs.com/perch/addons/apps/cjs_advert_checks/cron.php?secret=SECRET" > /dev/null
```

**On the command line the secret is an argument — `cron.php secret=SECRET`,
with a space.** Appending `?secret=...` to the filename does *not* work:

```
php .../cron.php?secret=SECRET      # WRONG
Could not open input file: .../cron.php?secret=SECRET
```

PHP's CLI reads the whole string, query and all, as a filename. The script
never runs, nothing is sent, and a hosting panel will usually show the job as
having completed. That is a quiet way to lose a fortnight, which is why
`cron.php` records a heartbeat on every run and the admin reports when it last
fired.

Run without a secret on the command line and it prints the usage rather than
failing silently. Over HTTP a missing or wrong secret is a 404, because that
one is a public URL.

Prefer the command-line form where the host offers it: it does not put the
secret in the webserver's access log on every run, and it is not subject to
PHP-FPM request timeouts.

`SECRET` is `PERCH_SCHEDULE_SECRET` from `perch/config` (or
`PERCH_LICENSE_KEY` if that is not set).

Register the same URL with `bounce.php` in place of `cron.php` in Brevo,
against the `hard_bounce`, `soft_bounce` and `blocked` transactional events.

**The DNS work is not optional and must happen before the first send.** The
From address is `training@countryside-jobs.com`. That domain is the Google
Workspace one, it runs DMARC `p=quarantine`, and Brevo is currently
authenticated for `countrysidejobs.com` — the *other* domain. Sending through
Brevo as `countryside-jobs.com` without authenticating it there means every
check email arrives signed by nothing and goes to junk.

On the `countryside-jobs.com` Cloudflare zone:

1. Brevo's DKIM records for this domain (`brevo1._domainkey`,
   `brevo2._domainkey`). The existing pair are for the other domain and do not
   carry over.
2. `include:spf.brevo.com` added to the existing SPF, keeping
   `include:_spf.google.com` for staff mail.
3. Verify in Brevo, then send a test and read the headers for `dkim=pass` with
   `d=countryside-jobs.com`.

Add the underscore-prefixed records **by hand and check them afterwards**. The
November 2026 migration of this zone silently dropped `google._domainkey` and
a staff member's mail was quarantined as a result; Cloudflare's zone import
misses underscore-prefixed and long TXT records.

## "I queued the emails and nothing arrived"

Queueing and sending are separate steps: the admin writes the queue, cron
drains it. So nothing arriving usually means one of three things, and the
campaign screen now tells you which.

### Is cron actually firing?

`cron.php` records every run, including the ones that find an empty queue, so
this is a fact rather than a guess. Both the campaign screen and `check.php`
report it: *"cron has run 2 minutes ago"*, *"cron last ran 40 minutes ago —
expected every 5"*, or *"never — nothing has called cron.php on this server"*.

A heartbeat only on *working* runs would be no use: "cron ran and had nothing
to do" and "cron has never run" would look identical, and that is exactly the
question being asked.

**Open the campaign.** If there is a queue, it shows either:

- *"N queued, none attempted yet"* — nothing has tried to send them. Cron has
  not run since you queued (it runs every five minutes) or it is not reaching
  `cron.php`. The **Send 5 now** button on that panel sends a few from the
  admin request itself: if they go, the app is fine and the cron entry is the
  problem.
- *"Sending is failing"* — with the mail server's own words, and what to do
  about the common ones.

Failures seen for real:

| What it says | What it means |
| --- | --- |
| `unrecognised IP address …` | Brevo has authorised-IP security on and this server is not on the list. Add it at Brevo → Security → Authorised IPs. It may be an **IPv6** address even where the IPv4 one is already listed. |
| `CJS_BREVO_API_KEY is not defined` | The key is missing from `perch/config` on that server. It is the same one CJS Daily uses. |
| `sender is not valid` | Brevo will not send from that address until the domain is authenticated — see the DNS section above. |
| `curl: …` | The server cannot reach Brevo at all: network or firewall. |

The send log lists every attempt with its status, how many tries it has had
and how many are left.

## Checking it works

```
/perch/addons/apps/cjs_advert_checks/check.php?secret=SECRET
```

Reports, for *this* server: whether the app is registered, whether the tables
exist, whether the Brevo key is present, and what each section's selection
returns right now. Add `&send=you@example.com` to send one real message — the
only way to tell a wiring problem from a delivery problem.

Every send attempt writes one line to the PHP error log prefixed
`[cjs_advert_checks]`. Silence there means nothing was attempted, which is a
different problem from something that failed.

There is also a standalone test for the parts that need neither Perch nor a
database — the two data quirks, the live-URL builder, the placeholders and the
date arithmetic behind "another year online":

```bash
php perch/addons/apps/cjs_advert_checks/tests/logic.php
```

It stubs the handful of Perch classes it touches, so it runs anywhere PHP does,
and it refuses to run over the web. Worth running after any change to the
section registry.

## Two things that will bite you

Both were got wrong first time from reading the classes rather than the data,
and both live in `CJS_Advert_Checks.Sections.class.php` now.

**`advertStatus` is not spelled the same way everywhere.** `perch3_workdays`
stores `Published` / `Suspended` / `Pending`; every other table stores `pub` /
`sus` / `pen`. A query filtering `advertStatus='pub'` finds no work days at
all. `CJS_Workdays_Vol_Orgs::get_vol_orgs()` has a matching
`advertStatus="Published"` leftover from the same split.

**`freeAd` is stale on two sections.** Every *published* voluntary
organisation is `freeAd='0'` and every `freeAd='1'` one is suspended, while
`advertCost` on all 130 published rows is empty or `0.00` — they are all free
and the flag simply was not kept up. Published surveys split between `'1'` and
`''`, so `freeAd='1'` silently drops over half. Hence `paid_filter` is per
section, and is `false` for `vol_orgs`.

This is why the admin screen says voluntary organisations and surveys are
included whatever the "include paid adverts" box is set to.

## Volume

Smaller than it sounds: about 870 adverts, 385 recipients and 1,155 messages
across a whole year. The largest single campaign measured is 129 recipients;
the largest single check page is 70 adverts, for one distance-learning
advertiser. Batches of 25 every five minutes clear the biggest campaign in
under half an hour.

The figures come from a database dump taken April 2025. `check.php` reports the
live ones.

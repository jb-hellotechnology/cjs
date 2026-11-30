# cjs_advert_checks — build spec

Annual advert checks for the Training Directory and the Volunteer Directory:
one email and one check page per advertiser, replacing the eight CSV exports
that are mail-merged by hand today.

Derived from *CJS Annual Advert Checks — Spec & Open Questions* (22 Oct 2026)
plus the answers to its eight open questions, with every remaining decision
closed against measured data (§12, §13). Nothing here is built yet.

---

## 1. What this replaces

Today a check is a CSV export filtered on `checkDate`, merged into Outlook or
Word. Eight screens do it:

| Screen | Section |
| --- | --- |
| `cjs_training/emails/` | Long courses |
| `cjs_training/emails/distance_courses/` | Distance courses |
| `cjs_training/emails/providers/` | Providers |
| `cjs_training/emails/short_courses/` | Short courses |
| `cjs_training/emails/paid_adverts/` | Paid ads (out of scope) |
| `cjs_workdays/send_emails/` | Volunteering organisations |
| `cjs_workdays/send_emails/surveys/` | Citizen science and surveys |
| `cjs_workdays/send_emails/work_days/` | Work days |
| `cjs_workdays/send_emails/all_advertisers/` | Whole-list export (not a check) |

**None of these screens are removed.** Short course reminders stay a CSV
export because the copy is rewritten each time, the paid-ad and whole-list
exports are still wanted, and keeping them means the new app can be switched
off without taking the old process with it.

`checkDate` stays the selector. What is new is everything after the export:
sending from the admin, recording per-advert state, and knowing who replied.

---

## 2. Decisions this spec is built on

From the brief:

- One email and one page per advertiser, not one per category. The page shows
  **only the adverts being checked**, not everything they have.
- Two separate check pages, one per directory, in site chrome.
- Confirming rolls `checkDate` forward one year, automatically.
- Nothing is auto-deleted. At the deadline unconfirmed adverts are **removed
  from view** as a reviewed, actioned list. The follow-up email goes out after
  that, and a reply to it relists the advert.
- The alternating keep-or-delete sentence applies only to the volunteering and
  surveys sections, not to the Training Directory.
- The system works out the long-courses spring/autumn split. Anything posted or
  updated within two months of the check date is skipped until next year.
- Email replies remain an acceptable way to request an amendment, provided the
  advert references are clear on the page.
- The editable volunteering types are the search drivers and must write back.
- Katie runs the Training Directory sends, Amy the volunteering and surveys
  ones, Jack covers.

From the eight answers:

1. The check email goes to the **advert's** `contactEmail`, not the
   organisation's. See §4 — this decides how advertisers are grouped.
2. Staff can tick a box to confirm an advert, for replies that arrive by email.
3. Columns may be added to the advert tables. See §6.2 — as it turns out,
   almost nothing needs adding.
4. Sending is a cron job using Brevo's transactional API.
5. From address is `training@countryside-jobs.com`; DNS may be changed to suit.
6. Per-advert confirmation, not one button for the lot.
7. Work days is included.
8. Where an advert has no canonical URL, add one, or use an on-page anchor.

---

## 3. Scope: seven sections

| Key | Directory | Table | ID | Extra filter |
| --- | --- | --- | --- | --- |
| `long_courses` | training | `perch3_long_courses` | `longID` | `categoryOne <> 'distance-learning'` |
| `distance_courses` | training | `perch3_long_courses` | `longID` | `categoryOne = 'distance-learning'` |
| `short_courses` | training | `perch3_short_courses` | `shortID` | — |
| `providers` | training | `perch3_providers` | `providerID` | — |
| `vol_orgs` | volunteers | `perch3_vorganisations_wd` | `vorganisationID` | — |
| `surveys` | volunteers | `perch3_surveys` | `surveyID` | — |
| `workdays` | volunteers | `perch3_workdays` | `workdayID` | — |

Distance courses are a *category* of long courses, not a table of their own, so
"section" is a filter rather than a table name. The registry in
`CJS_Advert_Checks.Sections.class.php` is the single place that knows this.

Organisation records: `perch3_organisations_t` for training,
`perch3_organisations_wd` for volunteers. Both carry `doNotContact` and
`master_organisationID`. Separate systems, separate records, never joined.

Events and webinars (`perch3_events`) have a `checkDate` but get no checks.
Paid ads are sent direct. Neither is in scope.

### 3.1 Per-section display and anchors

Every section already has a Perch display template, and the check page reuses
it, so an advertiser sees their listing exactly as the site renders it —
including the green/blue section styling, which is baked into these templates
(`class="listing green"` / `class="listing blue"`).

| Key | Display template | Public anchor |
| --- | --- | --- |
| `long_courses` | `cjs_training/display_long_courses.html` | `#lc_<longID>` — exists |
| `distance_courses` | `cjs_training/display_long_courses.html` | `#lc_<longID>` — exists |
| `short_courses` | `cjs_training/display_short_courses.html` | `#course_<shortID>` — exists |
| `providers` | `cjs_training/display_providers.html` | `/training/centres-and-providers/all-adverts/<providerID>` — own page |
| `vol_orgs` | `cjs_workdays/display_vol_orgs.html` | **to add** `#vo_<vorganisationID>` |
| `surveys` | `cjs_workdays/display_surveys.html` | `#S<surveyID>` — exists |
| `workdays` | `cjs_workdays/display_practical_workdays.html` | **to add** `#wd_<workdayID>` |

Three of the five existing anchors are already there; two need adding. That is
the whole of answer 8 — no new canonical URLs are required, because the check
page renders the advert itself and the anchor is only for the optional "see it
on the site" link.

Render idiom, copied from `cjs_training/runtime.php`:

```php
$Template = $API->get('Template');
$Template->set('cjs_training/display_long_courses.html', 'cjs');
$fields = PerchUtil::json_safe_decode($item['longDynamicFields'], true);
$item   = array_merge($fields, $item);
$html   = $Template->render($item, true);
```

---

## 4. Who gets the email

Answer 1 makes the advert's own `contactEmail` the address. That decides the
grouping, and the consequence is worth stating plainly:

> **An advertiser is a distinct email address within one directory, not an
> organisation.**

A recipient is `(campaignID, lower(trim(contactEmail)))`. Their page shows
every advert in the campaign carrying that address. So an organisation whose 50
listings were entered by four different people gets four emails, each covering
that person's own listings.

**Measured, this barely happens.** The ratio of distinct advert emails to
distinct organisations is 1.03 for long courses, 1.04 for distance courses,
0.99 for providers, 1.00 for surveys, and 1.18 for short courses — the only
section where it bites, and 19% of its organisations carry more than one
address. So the concern behind this question is real but small: the choice adds
a handful of extra emails a year, not a flood. Worth telling CJS as a number
rather than leaving it as a worry.

There is a bigger consequence in the other direction. On two sections the
advert-level `contactEmail` is mostly empty, so the fallback below is doing
nearly all the work:

- **work days**: 122 of 126 adverts in the November check fall back to the
  organisation's address.
- **short courses**: 67% of published free adverts have no advert-level address
  at all.

So on those two sections answer 1 is nearly inoperative and the behaviour is
per-organisation whatever the rule says. That is fine — it just means the
fallback is a main path, not an edge case, and needs to be as well tested as
the primary one.

Resolution order per advert:

1. `contactEmail` on the advert row, if non-empty and valid.
2. Otherwise `contactEmail` on the organisation row.
3. Otherwise no recipient: the advert goes on the **exceptions list**.

Exclusions, all landing on the exceptions list rather than silently vanishing:

- organisation marked do-not-contact — cannot be emailed, so staff chase by
  phone or post. Recorded as `do_not_contact`.
- no usable address — `no_email`.
- address bounced on an earlier stage of the same campaign — `bounced`.

**`doNotContact` is stored differently in the two directories, and one of them
is truncated.** Measured values:

| Table | Values |
| --- | --- |
| `perch3_organisations_t` | `'1'` (97), `'0'` (696), `''` (245) |
| `perch3_organisations_wd` | `'No'` (656), `'0'` (20), `'Ye'` (2) |

The Volunteer Directory column holds words, and `'Ye'` is a `'Yes'` truncated
by the column width — so `doNotContact = '1'` matches nothing there, and
`doNotContact = 'Yes'` matches nothing either. Test it as a set:

```php
in_array(strtolower(trim($v)), ['1', 'y', 'ye', 'yes', 'true'], true)
```

Suppression is the one rule where a silent miss emails someone who asked not to
be emailed, so it does not get a clever one-liner. Normalising the two columns
to a consistent `TINYINT(1)` is the better fix and worth doing separately —
it touches the organisation admin screens in both apps, which is outside this
build.

In the October short-course check, 14 organisations are do-not-contact and 10
adverts have no address at all, out of 65 — so the exceptions list is a real
working screen, not a formality.

Organisations are still recorded against each recipient and item, for the
admin lists and for the do-not-contact lookup. `master_organisationID` is
followed when checking it, so suppressing a master office suppresses its
branches.

---

## 5. How a campaign runs

A campaign covers **one directory** and one or more sections. Per-section
timing is expressed by which sections you tick and which check-date window you
give, so an advertiser with adverts in several sections falling in the same
window gets one email.

Keep the multi-section capability — it is what makes "one email per advertiser"
literally true, and it is a `WHERE` clause, not a feature — but do not let it
drive the design. Measured, **it currently merges nothing.** Each section's
check sits in its own month (§13), and in the two cases where two training
sections do share one (long courses and short courses in October, long and
distance courses in April) the recipient sets do not intersect at all: 12 + 10
emails in October stay 22 either way. So in practice a campaign is per-section,
and the merging is insurance for a year when the calendar changes.

```
draft ──build──▶ open ──queue initial──▶ sending
                   │
                   ├── queue reminder   (non-responders only)
                   ├── [deadline]
                   ├── remove unconfirmed from view   (reviewed, actioned)
                   ├── queue follow-up  ("your advert has been removed")
                   └── close ──▶ closed    tokens stop working
```

Every stage is a button someone presses. Cron only drains the send queue; it
never decides to send, never removes an advert from view, and never closes a
campaign. That follows from "Katie runs the TD ones, Amy the volunteering and
surveys" and from "a reviewed list would work".

Per-advert states:

| State | Means |
| --- | --- |
| `pending` | checked, nothing back yet |
| `confirmed` | confirmed on the page, or ticked by staff after an email reply |
| `amend` | advertiser asked for a change; note recorded |
| `removed` | deadline passed with no response; taken out of view |
| `relisted` | removed, then the advertiser got in touch; restored |
| `withdrawn` | advertiser said to drop it |

Confirming an advert, by either route:

- sets `itemState = 'confirmed'`, `confirmedAt`, `confirmedVia` (`page` or
  `staff`), and `confirmedBy` for staff;
- records `checkDateWas`, then writes `checkDate = checkDateWas + 12 months`
  back to the advert row;
- rolls `displayUntil` forward to the new `checkDate` **only if it is set and
  falls earlier than that date**. Settled from the data (§13): `displayUntil`
  is set on 0–13% of published rows, so this affects very little either way.
  The conditional rule keeps a deliberate far-future end date intact while
  stopping a just-confirmed advert from expiring before its next check.

Rolling from the *old* check date rather than from today keeps the annual cycle
on the same date however late the advertiser replies.

`amend` does **not** roll the check date. The advert stays in the campaign as
outstanding until staff action the change and tick it confirmed.

Removal at the deadline records `statusWas` before changing the advert's
`advertStatus`, so relisting restores exactly what was there:

- Training Directory → `sus`. **There is no `arc` status in the Training
  Directory** — `perch3_long_courses`, `perch3_short_courses` and
  `perch3_providers` offer only `pub`, `pen`, `sus`.
- Volunteer Directory → `arc`, which exists on all three of its tables.

### 5.1 Selection rules

An advert enters a campaign when all of these hold:

```sql
checkDate BETWEEN :checkDateFrom AND :checkDateTo
AND advertStatus IN (:publishedStatus)       -- per section, see below
AND :paidFilter                              -- per section, see below
AND (displayUntil >= CURDATE() OR displayUntil = '0000-00-00' OR displayUntil IS NULL)
AND COALESCE(NULLIF(dateUpdated,'0000-00-00'), firstOnline)
      < DATE_SUB(:checkDateTo, INTERVAL :graceMonths MONTH)
```

The last line is the grace rule: an advert posted or updated within two months
of the check date is not checked again until the following year. `graceMonths`
is a campaign field defaulting to 2. The `COALESCE`/`NULLIF` is what makes it
work at all — see §6.2, `dateUpdated` is 0–31% populated on the training
sections, while `firstOnline` is 80–100% everywhere.

**Two filters cannot be written once and shared.** Both were measured wrong in
the first draft of this spec, and either would have made the first live
campaign select the wrong set:

`publishedStatus` — `perch3_workdays` does not use the three-letter codes.
Its values are `Published` / `Suspended` / `Pending`, where every other table
uses `pub` / `sus` / `pen` (`arc` additionally in the Volunteer Directory).
`CJS_Workdays_Vol_Orgs::get_vol_orgs()` carries a matching `advertStatus=
"Published"` leftover. A plain `advertStatus='pub'` returns **zero** work days.

`paidFilter` — `freeAd` is not maintained consistently, so a shared
`freeAd='1'` is wrong in two sections:

| Section | Published rows | Filter to use | Why |
| --- | --- | --- | --- |
| `long_courses` | 132 | `freeAd = '1'` | reliable, 301/318 of all published |
| `distance_courses` | 186 | `freeAd = '1'` | reliable |
| `short_courses` | 17302 | `freeAd = '1'` | reliable |
| `providers` | 94 | `freeAd = '1'` | reliable |
| `vol_orgs` | 130 | **no filter** | every published row is `freeAd='0'`; every `freeAd='1'` row is suspended. `advertCost` is `''` or `'0.00'` on all 130, so they are all substantively free and the flag is simply stale |
| `surveys` | 45 | `freeAd <> '0'` | published rows split 21 × `'1'` and 24 × `''`; `='1'` would silently drop over half |
| `workdays` | 325 | `freeAd = '1'` | reliable, 323/325 |

`perch3_workdays` has no `displayUntil` column; the registry omits that clause
for it.

Both values live in `CJS_Advert_Checks.Sections.class.php` alongside the table
and ID, so there is exactly one place where a section's idea of "published and
free" is written down.

`perch3_short_courses` also holds three junk rows whose values are the CSV
header names (`advertStatus = 'advertStatus'`, `freeAd = 'freeAd'`), from a
bad import. They fail the filters above and so never reach a campaign, but
they are worth deleting while in there.

---

## 6. Schema

### 6.1 New tables

Five tables, all prefixed `PERCH_DB_PREFIX` (`perch3_` on this install).

Created by an idempotent `install()` called from `admin.php`, not from
`activate.php` — same reason as `cjs_feed_keys`: the app is switched on by hand
in `perch/config/apps.php` and Perch never runs an installer for it.

```sql
CREATE TABLE IF NOT EXISTS perch3_advert_check_campaigns (
    campaignID        INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    campaignLabel     VARCHAR(255) NOT NULL DEFAULT '',   -- "Long courses, autumn 2026"
    campaignDirectory VARCHAR(16)  NOT NULL DEFAULT '',   -- training | volunteers
    campaignSections  VARCHAR(255) NOT NULL DEFAULT '',   -- comma list of section keys
    checkDateFrom     DATE DEFAULT NULL,
    checkDateTo       DATE DEFAULT NULL,
    graceMonths       TINYINT(3) UNSIGNED NOT NULL DEFAULT 2,
    includePaid       TINYINT(1) NOT NULL DEFAULT 0,      -- 0 = apply the section's paidFilter
    campaignDeadline  DATE DEFAULT NULL,                  -- fills into the copy
    noResponseRule    VARCHAR(8)   NOT NULL DEFAULT 'keep', -- keep | delete
    fromEmail         VARCHAR(255) NOT NULL DEFAULT '',
    fromName          VARCHAR(255) NOT NULL DEFAULT '',
    replyToEmail      VARCHAR(255) NOT NULL DEFAULT '',
    campaignStatus    VARCHAR(16)  NOT NULL DEFAULT 'draft', -- draft|open|closed
    campaignCreated   DATETIME DEFAULT NULL,
    campaignCreatedBy VARCHAR(255) NOT NULL DEFAULT '',
    campaignOpened    DATETIME DEFAULT NULL,
    campaignClosed    DATETIME DEFAULT NULL,
    PRIMARY KEY (campaignID),
    KEY campaignStatus (campaignStatus)
) DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS perch3_advert_check_recipients (
    recipientID      INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    campaignID       INT(10) UNSIGNED NOT NULL DEFAULT 0,
    recipientToken   VARCHAR(64)  NOT NULL DEFAULT '',
    recipientEmail   VARCHAR(255) NOT NULL DEFAULT '',    -- normalised, lowercase
    recipientName    VARCHAR(255) NOT NULL DEFAULT '',
    organisationID   INT(10) UNSIGNED NOT NULL DEFAULT 0,
    organisationName VARCHAR(255) NOT NULL DEFAULT '',
    itemCount        SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
    sentInitial      DATETIME DEFAULT NULL,
    sentReminder     DATETIME DEFAULT NULL,
    sentFollowup     DATETIME DEFAULT NULL,
    firstViewed      DATETIME DEFAULT NULL,
    lastViewed       DATETIME DEFAULT NULL,
    viewCount        INT(10) UNSIGNED NOT NULL DEFAULT 0,
    respondedAt      DATETIME DEFAULT NULL,
    excludedReason   VARCHAR(32) NOT NULL DEFAULT '',     -- ''|no_email|do_not_contact|bounced
    PRIMARY KEY (recipientID),
    UNIQUE KEY campaign_email (campaignID, recipientEmail),
    UNIQUE KEY recipientToken (recipientToken),
    KEY campaignID (campaignID)
) DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS perch3_advert_check_items (
    itemID         INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    campaignID     INT(10) UNSIGNED NOT NULL DEFAULT 0,
    recipientID    INT(10) UNSIGNED NOT NULL DEFAULT 0,
    itemSection    VARCHAR(32)  NOT NULL DEFAULT '',
    advertID       INT(10) UNSIGNED NOT NULL DEFAULT 0,
    advertTitle    VARCHAR(255) NOT NULL DEFAULT '',      -- snapshot, for admin lists
    organisationID INT(10) UNSIGNED NOT NULL DEFAULT 0,
    itemState      VARCHAR(16)  NOT NULL DEFAULT 'pending',
    confirmedAt    DATETIME DEFAULT NULL,
    confirmedVia   VARCHAR(16)  NOT NULL DEFAULT '',      -- page | staff
    confirmedBy    VARCHAR(255) NOT NULL DEFAULT '',
    amendNote      TEXT,
    amendAt        DATETIME DEFAULT NULL,
    checkDateWas   DATE DEFAULT NULL,
    checkDateNow   DATE DEFAULT NULL,
    statusWas      VARCHAR(8)   NOT NULL DEFAULT '',
    removedAt      DATETIME DEFAULT NULL,
    relistedAt     DATETIME DEFAULT NULL,
    PRIMARY KEY (itemID),
    UNIQUE KEY campaign_advert (campaignID, itemSection, advertID),
    KEY recipientID (recipientID),
    KEY itemState (itemState)
) DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS perch3_advert_check_templates (
    templateID        INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    templateDirectory VARCHAR(16)  NOT NULL DEFAULT '',
    templateStage     VARCHAR(16)  NOT NULL DEFAULT '',   -- see vocabulary below
    templateSection   VARCHAR(32)  NOT NULL DEFAULT '',   -- '' = all; set for page_block
    templateSubject   VARCHAR(255) NOT NULL DEFAULT '',
    templateBody      TEXT,
    templateUpdated   DATETIME DEFAULT NULL,
    templateUpdatedBy VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (templateID),
    UNIQUE KEY slot (templateDirectory, templateStage, templateSection)
) DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS perch3_advert_check_sends (
    sendID         INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    campaignID     INT(10) UNSIGNED NOT NULL DEFAULT 0,
    recipientID    INT(10) UNSIGNED NOT NULL DEFAULT 0,
    sendStage      VARCHAR(16)  NOT NULL DEFAULT '',
    sendTo         VARCHAR(255) NOT NULL DEFAULT '',
    sendStatus     VARCHAR(16)  NOT NULL DEFAULT 'queued', -- queued|sent|failed|bounced|skipped
    sendAttempts   TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
    sendQueuedAt   DATETIME DEFAULT NULL,
    sendSentAt     DATETIME DEFAULT NULL,
    sendError      TEXT,
    brevoMessageID VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (sendID),
    UNIQUE KEY one_per_stage (campaignID, recipientID, sendStage),
    KEY sendStatus (sendStatus)
) DEFAULT CHARSET=utf8;
```

`one_per_stage` is the thing that stops a double-click, a cron overlap or a
retry sending the same stage twice to the same person. It is the only
protection that matters here, so it belongs in the schema and not in the
application code.

Template stage vocabulary: `initial`, `reminder`, `followup` (emails);
`page_intro` (the page's own wording); `page_block` (per-section standing
content, keyed by `templateSection` — the short-course bulk-upload invitation
and anything similar). Seed 2 directories × 3 email stages + 2 `page_intro`
= 8 rows on install, with the current copy as the default.

### 6.2 Changes to existing tables

**None.** This is the correction to answer 3: `dateUpdated` already exists on
all seven advert tables, as does `firstOnline`. The gap was in the admin forms,
not the database.

`dateUpdated` is missing from `$static_fields` on three classes, so it is
neither shown nor written there:

| File | Change |
| --- | --- |
| `cjs_training/CJS_Training.Short_Courses.class.php` | add `'dateUpdated'` to `$static_fields` |
| `cjs_training/CJS_Training.Providers.class.php` | add `'dateUpdated'` to `$static_fields` |
| `cjs_workdays/CJS_Workdays.Vol_Orgs.class.php` | add `'dateUpdated'` and `'cSurveys'` to `$static_fields` |

And it is a hand-typed datepicker everywhere it does appear, not a timestamp —
so the grace rule depends on staff discipline. It has not had it. Measured
coverage across published rows (§13):

| Section | `firstOnline` | `checkDate` | `dateUpdated` | `displayUntil` |
| --- | --- | --- | --- | --- |
| `long_courses` | 100% | 94% | 31% | 3% |
| `distance_courses` | 100% | 88% | 10% | 13% |
| `short_courses` | 99% | 1% | 0% | 0% |
| `providers` | 100% | 98% | 0% | 0% |
| `vol_orgs` | 81% | 100% | 91% | 0% |
| `surveys` | 80% | 95% | 71% | 6% |
| `workdays` | 85% | 48% | 0% | n/a |

So the "or updated" half of the grace rule is effectively unavailable on the
four training sections and on work days, and is good only on the two Amy
maintains. `firstOnline` carries it everywhere, which is why the `COALESCE`
is not a nicety.

Fix the cause while here, but only where there is nothing to preserve. As
built:

- **providers and short courses** get `$data['dateUpdated'] = date('Y-m-d')`
  in their save paths. Neither form has ever had the field, which is exactly
  why both sit at 0%.
- **voluntary organisations and long courses** are left alone. Both forms
  already carry a `dateUpdated` datepicker, both are being filled in (91% and
  31%), and auto-stamping would take away the back-dating staff are evidently
  using.

That improves next year's checks, not this year's — every row already in the
database keeps whatever it has.

`checkDate` coverage is the one to watch on **work days (48%) and short
courses (1%)**. A campaign selects on `checkDate`, so an advert without one is
invisible to it. For short courses that is correct and expected — the section
is ad hoc, and only the 183 rows that carry a check date are on an annual
cycle. For work days it means roughly half the published adverts would never
be checked; see §13.

Re-run before building the selection query, since these figures come from a
dump taken 11 April 2025:

```sql
SELECT 'short_courses' section, COUNT(*) published,
       SUM(firstOnline  NOT IN ('0000-00-00','')) AS has_firstOnline,
       SUM(checkDate    NOT IN ('0000-00-00','')) AS has_checkDate,
       SUM(dateUpdated  NOT IN ('0000-00-00','')) AS has_dateUpdated
  FROM perch3_short_courses WHERE advertStatus = 'pub';
```

### 6.3 The editable volunteering types

Five columns on `perch3_vorganisations_wd`, not three — the admin form shows
only the first three. Usage across all 210 rows:

| Column | Label | Set on |
| --- | --- | --- |
| `cVolOpps` | Volunteering Opps (Regular) | 166 |
| `cWorkDays` | Work Days | 154 |
| `cVolPlace` | Volunteer Placements | 99 |
| `cSurveys` | Surveys | 79 |
| `cFromHome` | From Home | **1** |

**Settled: put four on the check page and leave `cFromHome` off.** It is set on
a single record out of 210, so it is either abandoned or was never adopted —
either way it is not a real search facet, and offering it to advertisers would
start populating a column nothing is built around.

*Corrected during the build:* an earlier draft said `cSurveys` was missing from
the admin form and had to be added. It is not — `add_new_vol_org.post.php`
already offers `cSurveys` and `cFromHome` alongside the other three. The only
change made was adding both to `$static_fields`, which is hygiene rather than a
fix: that list is read by `fields_from_template()` to decide which Perch
template fields are already handled as real columns, and is not what gates the
database write.

These drive which searches a listing appears in, which is why the brief wants
them editable. Writing them is a direct `UPDATE` on the four columns. Every
change appends a line to the item's `amendNote` — which types before, which
after, when — so a page that writes to live data leaves an audit trail.

---

## 7. Sending

### 7.1 Brevo transactional, not campaigns

`POST https://api.brevo.com/v3/smtp/email`, one call per recipient, because
every message carries that recipient's own link. This is a different endpoint
from the `v3/emailCampaigns` one that CJS Daily uses in
`cjs_daily/modes/add_new_email.pre.php`; copy the cURL idiom from there,
including the `defined('CJS_BREVO_API_KEY')` guard.

```php
'sender'      => ['name' => $campaign['fromName'], 'email' => $campaign['fromEmail']],
'to'          => [['email' => $recipient['recipientEmail'], 'name' => $recipient['recipientName']]],
'replyTo'     => ['email' => $campaign['replyToEmail']],
'subject'     => $subject,
'htmlContent' => $html,
'textContent' => $text,
'tags'        => ['advert-checks', 'campaign-'.$campaign['campaignID'], $stage],
```

Store the returned `messageId` on the send row. The tags are what make a
campaign findable in Brevo's own logs when someone says they never got it.

Bounces: register Brevo's webhook against a `bounce.php` in this app, guarded
by `PERCH_SCHEDULE_SECRET` the same way `cron.php` is. A hard bounce sets
`sendStatus = 'bounced'` and the recipient's `excludedReason = 'bounced'`, so
the reminder and follow-up skip them and they appear on the exceptions list for
a human to chase. This is the main thing the Brevo route buys over SMTP.

### 7.2 Queue and cron

Pressing a stage button writes `queued` rows and returns. Nothing is sent in
the admin request — a campaign can be hundreds of recipients and a Perch screen
runs in one PHP process.

`cron.php` drains the queue: claim a batch of 25, send, record, exit, run every
five minutes. Sized against the measured volume (§13): the largest campaign is
129 recipients, the whole year is about 385 recipients and ~1,155 messages
across three stages. A batch of 25 every five minutes clears the biggest
campaign in under half an hour and the entire year's sending in a few hours of
wall-clock time spread across twelve months. There is no case for anything
more elaborate — and at that volume Brevo's transactional rate limits are
nowhere near.

Called by server cron with the secret in the query string, following
`cjs_organisations/modes/cron.php` for shape and `cjs_form_ack/check.php` for
the secret check:

```
/perch/addons/apps/cjs_advert_checks/cron.php?secret=PERCH_SCHEDULE_SECRET
```

Claim rows with a conditional update before sending, so two overlapping cron
runs cannot both take the same row:

```sql
UPDATE perch3_advert_check_sends
   SET sendStatus='sending', sendAttempts=sendAttempts+1
 WHERE sendStatus='queued' AND sendAttempts < 3
 ORDER BY sendID LIMIT 50;
```

Three attempts, then `failed` with the error text kept on the row.

### 7.3 DNS — do this before the first send

Answer 5 puts the From address on `training@countryside-jobs.com`. That domain
is the Google Workspace one, now on Cloudflare, and it runs DMARC
`p=quarantine`. Sending it through Brevo without authenticating Brevo for that
domain means every check email is quarantined.

Required on the `countryside-jobs.com` Cloudflare zone, before anything is
sent:

1. Brevo's DKIM records (`brevo1._domainkey`, `brevo2._domainkey`) for this
   domain — the existing pair authenticate `countrysidejobs.com`, the other
   domain, and do not carry over.
2. `include:spf.brevo.com` added to the existing SPF, keeping
   `include:_spf.google.com` for staff mail.
3. Verify in Brevo, then send one real test and read the headers for
   `dkim=pass` with `d=countryside-jobs.com` — DKIM alignment is what satisfies
   `p=quarantine`.

**Add the underscore-prefixed records by hand and check them afterwards.** The
November 2026 migration of this zone silently dropped `google._domainkey` and a
staff member's mail was quarantined as a result; Cloudflare's zone import
misses underscore-prefixed and long TXT records.

Amy's sections want their own From address (`amy@countryside-jobs.com`), which
the same DKIM record covers since it is domain-wide. `fromEmail` is therefore a
per-campaign field, validated against an allow-list of addresses on
Brevo-authenticated domains — not a free text box, or someone will eventually
type an address that silently fails authentication.

### 7.4 Placeholders

Substituted into the stored copy at send time:

| Placeholder | Value |
| --- | --- |
| `{{name}}` | recipient's contact name |
| `{{organisation}}` | organisation name |
| `{{count}}` | number of adverts being checked |
| `{{deadline}}` | `campaignDeadline`, formatted long |
| `{{link}}` | the check page URL with the token |
| `{{no_response}}` | the keep-or-delete sentence, from `noResponseRule` |
| `{{reply_to}}` | reply-to address, for the body text |

`{{count}}` is the one merge field worth keeping from the old templates —
"your 7 adverts" tells someone at a glance whether the link is worth clicking.

---

## 8. The check page

Two Perch pages, one per directory, each a page template plus an entry in
Perch's Pages admin:

```
/training/advert-check/<token>
/volunteers/advert-check/<token>
```

Both use the standard `perch_layout('header')`. **Do not use
`header.training.php` or `header.volunteers.php`** — they are stale copies of
`header.php` with an older logo, older cache-busting and no `og_description`
support, used by two pages only. The section nav comes from the page's
`navgroup` attribute, set in the Pages admin, and the green/blue listing
styling comes from the display templates. That is Kerryn's requirement met
without a new layout.

The page:

1. Looks up the token. Unknown, or campaign `closed` → a friendly "this link
   has expired, please contact us" page with the reply-to address. Never a 404
   and never a bare error.
2. Records the view (`firstViewed`, `lastViewed`, `viewCount`).
3. Renders the campaign's `page_intro` copy and any `page_block` for the
   sections present.
4. Renders each advert through its own display template, with its reference
   shown (section plus ID, matching what staff search on) and a "see it on the
   site" link to the anchor.
5. Per advert: **Confirm** / **Needs changing**. A "confirm all" button is not
   a convenience but a requirement: the measured worst case is **70 adverts on
   one page** (one distance-learning advertiser, June), above the "one to 50"
   Kerryn allowed for. Design the page for 70+ — paginate nothing, but make
   the per-advert actions sticky or repeated so someone is never scrolling
   back to the top. The state written stays per-advert either way.
6. For `vol_orgs`, the volunteering types as editable checkboxes.
7. "Needs changing" opens a note box, submits, and emails the reply-to address
   with the advert reference in the subject — so the request arrives already
   tied to the advert rather than needing matching by hand.
8. Shows what has already been done on return visits: confirmed adverts stay
   visible, marked confirmed, not hidden.

The token is a bearer secret in a URL, the same model as `cjs_feed_keys`:
32 hex characters from `random_bytes(16)`, one per recipient per campaign,
unguessable enough for a once-a-year link and revocable by closing the
campaign. It scopes to one campaign in one directory, so it exposes only the
adverts being checked — which is the brief's "only those being checked and not
everything".

A forwarded link lets whoever has it confirm those adverts. For this data —
adverts already public on the site — that is an acceptable trade against making
advertisers log in. Worth stating to CJS rather than leaving implicit.

No CSRF token on the confirm action: the token in the URL already is one.
Do rate-limit by token to stop a crawler walking the confirm links; a `POST`
requirement handles most of it.

---

## 9. Admin screens

Under one new top-level item, "Advert Checks", so Katie and Amy are not
hunting through two apps for the same job.

| Screen | Does |
| --- | --- |
| Campaigns | List, with status and counts: recipients, confirmed, amend, outstanding |
| New / edit campaign | Directory, sections, check-date window, grace months, free/paid, deadline, keep-or-delete, from and reply-to, template preview |
| Campaign detail | The work screen. Build and preview recipients before sending; per-recipient rows expanding to per-advert rows; the stage buttons |
| Per advert | Mark confirmed (answer 2), read the amendment note, relist a removed advert |
| Exceptions | No address, do-not-contact, bounced — the list staff chase by hand |
| Templates | The stored copy, editable by Katie and Amy with no developer |
| Send log | Queue depth, failures, Brevo message IDs |

The campaign detail screen is where this is won or lost. Before anything is
sent it must answer: how many people, how many adverts, who is excluded and
why. "Build" is separate from "send" for exactly that reason, and building
twice is safe — `campaign_advert` and `campaign_email` are unique keys, so a
rebuild updates rather than duplicating.

Stage buttons name their effect and their count: "Queue reminder to 48
non-responders", not "Send reminder". Each asks for confirmation. "Remove 23
unconfirmed adverts from view" shows the list first.

Follow the existing `modes/*.pre.php` + `modes/*.post.php` convention, the
`$HTML`/`$Form`/`$Template` API objects, and `modes/_subnav.php` for the tabs.

---

## 10. File list

New app:

```
perch/addons/apps/cjs_advert_checks/
  README.md                              how it works, how to deploy, how to check it
  SPEC.md                                this file
  CJS_Advert_Checks.class.php            install(), token generate/find, shared helpers
  CJS_Advert_Checks.Sections.class.php   the section registry: table, id, template, anchor,
                                         publishedStatus and paidFilter (§5.1 — per section,
                                         because no two directories agree on either)
  CJS_Advert_Checks.Campaign.class.php   build, stage queueing, state transitions, roll-forward
  CJS_Advert_Checks.Mailer.class.php     Brevo transactional, retries, logging
  CJS_Advert_Checks.Templates.class.php  stored copy, seeds, placeholder substitution
  admin.php                              Perch menu registration; calls install()
  index.php                              redirect to campaigns
  runtime.php                            cjs_advert_check_page() and friends
  cron.php                               queue drain, secret-guarded
  bounce.php                             Brevo webhook, secret-guarded
  check.php                              diagnostics, in the cjs_form_ack style
  lang/en-gb.txt
  campaigns/index.php
  campaigns/add_new/index.php
  campaigns/view/index.php
  campaigns/exceptions/index.php
  templates/index.php
  modes/_subnav.php
  modes/campaigns.{pre,post}.php
  modes/add_new_campaign.{pre,post}.php
  modes/view_campaign.{pre,post}.php
  modes/exceptions.{pre,post}.php
  modes/templates.{pre,post}.php
```

New Perch templates:

```
perch/templates/cjs_advert_checks/
  check_page.html          page shell and intro
  check_item.html          per-advert wrapper: reference, actions, status
  confirm_form.html
  amend_form.html
  types_form.html          the volunteering checkboxes
perch/templates/emails/
  cjs-advert-check.html    email shell; the body comes from the DB template
perch/templates/pages/
  advert_check_training.php
  advert_check_volunteers.php
```

Changes to existing files:

```
perch/templates/cjs_workdays/display_vol_orgs.html          add id="vo_<vorganisationID>"
perch/templates/cjs_workdays/display_practical_workdays.html add id="wd_<workdayID>"
perch/addons/apps/cjs_training/CJS_Training.Short_Courses.class.php   + 'dateUpdated'
perch/addons/apps/cjs_training/CJS_Training.Providers.class.php       + 'dateUpdated'
perch/addons/apps/cjs_workdays/CJS_Workdays.Vol_Orgs.class.php        + 'dateUpdated'
perch/addons/apps/cjs_training/modes/add_short_course.{pre,post}.php  maintain dateUpdated
perch/addons/apps/cjs_training/modes/add_new_provider.{pre,post}.php  maintain dateUpdated
perch/addons/apps/cjs_workdays/modes/add_new_vol_org.{pre,post}.php   maintain dateUpdated
```

Not in the repository, so by hand on each server:

```
perch/config/apps.php          add 'cjs_advert_checks' to $apps_list
perch/config/config.local.php  CJS_BREVO_API_KEY and PERCH_SCHEDULE_SECRET already present
```

---

## 11. Deployment

1. Deploy the code.
2. Add `'cjs_advert_checks'` to `$apps_list` in `perch/config/apps.php` on the
   server. `perch/config` is gitignored, so deploying does not do this. Until
   it is added the app simply does not appear and nothing else changes.
3. Open the app's admin page once; `install()` creates the five tables and
   seeds the templates.
4. Create the two pages in Perch's Pages admin, with the `navgroup` attribute
   set for each directory.
5. **Republish all pages.** Perch serves a rendered snapshot of every region
   from `regionHTML`, so the two added display-template anchors do not appear
   on the site until the regions are republished. Pages → Republish →
   Republish all pages.
6. Do the DNS work in §7.3 and verify it.
7. Add the server cron entry for `cron.php`.
8. Register the Brevo bounce webhook against `bounce.php`.
9. Run `check.php` and confirm it reports green before the first real campaign.
10. First live run: the **providers** campaign in February — 93 adverts, 92
    recipients, one advert per page (§13). It exercises the whole pipeline
    (build, queue, cron, send, token, page, confirm, roll-forward) with the
    simplest possible check page, and `providers` is the one section whose
    `freeAd` and `advertStatus` conventions are both reliable. Run it with
    Katie watching.

---

## 12. Settled

All eight items from the previous draft, closed. Six were measurable and are
now decided against the data in §13; two are statements to make rather than
decisions to take. Nothing in this section is still open.

1. **`displayUntil` on confirm** → roll it forward only when set and earlier
   than the new check date (§5). Set on 0–13% of published rows, so the
   conditional rule is cheap insurance rather than a real fork.
2. **Grouping by email address** (§4) → keep it, and tell CJS the number: a
   ratio of 0.99–1.18 emails per organisation, so it adds a handful of extra
   messages a year. The genuine finding ran the other way: on work days and
   short courses the advert-level address is mostly empty, so the
   organisation-level fallback is a main path and needs equal testing.
3. **Three volunteering types or five** → **four.** `cFromHome` is set on 1 row
   of 210 and stays off the page; `cSurveys`, at 79 rows, goes on the page and
   into the admin form it is currently missing from (§6.3).
4. **How sparse `dateUpdated` is** → sparse enough to matter: 0% on providers,
   short courses and work days, 31% and 10% on the two long-course sections,
   91% and 71% on Amy's two. `firstOnline` is 80–100% everywhere and carries
   the grace rule. Auto-maintain `dateUpdated` from now on (§6.2); it helps
   next year, not this one.
5. **Work days cadence** → it has one, in **November** (126 of 156 dated
   adverts), so answer 7 was right to include it. But only 48% of published
   work days carry a check date at all; see §13 for the one thing this leaves
   for CJS.
6. **Forwarded tokens** → acceptable for data already public on the site.
   Stated in §8; no change to the build.
7. **Batch size and cron interval** → 25 every five minutes (§7.2). The whole
   year is ~385 recipients and ~1,155 messages. This is transactional volume,
   not bulk, which is worth remembering when §7.3's DNS work feels heavy for
   what it is.
8. **Amendment email routing** → the campaign's reply-to, falling back to the
   directory default (`training@countryside-jobs.com` for the Training
   Directory, `amy@countryside-jobs.com` for the Volunteer Directory) if a
   campaign is saved without one. Campaigns never span directories, so the
   conflict cannot arise; the fallback exists so a half-configured campaign
   cannot send a change request nowhere.

Two things found while measuring have been folded into the spec rather than
listed here, because they are defects rather than decisions: the per-section
`publishedStatus` and `paidFilter` in §5.1, and the two spellings of
`doNotContact` in §4. Both would have made the first live campaign act on the
wrong set of adverts.

---

## 13. Measured baseline

From `adminer.sql`, dumped **11 April 2025**, parsed offline. Proportions and
cadence should hold; absolute counts are about nineteen months stale. Re-run
the §6.2 query before the first campaign. There is no MySQL client on the
development machine, so these came from the dump rather than a live query —
worth repeating against production once.

Published adverts, their check month, and what a campaign on that month
produces:

| Section | Published | Check month | Adverts | Recipients | Most on one page |
| --- | --- | --- | --- | --- | --- |
| `long_courses` | 132 | **Apr** / Oct | 98 / 27 | 28 / 12 | 16 |
| `distance_courses` | 186 | **Jun** | 159 | 20 | **70** |
| `short_courses` | 17302 | **May** / Oct | 106 / 65 | 26 / 9 | 28 |
| `providers` | 94 | **Feb** | 93 | 92 | 2 |
| `vol_orgs` | 130 | **Aug** | 130 | 129 | 2 |
| `surveys` | 45 | **Apr** | 43 | 28 | 8 |
| `workdays` | 325 | **Nov** / Jun | 126 / 21 | 23 / 16 | 25 |

**~871 adverts, ~385 recipients, ~1,155 messages a year** at three stages.

Three things this tells us that the brief could not:

- **The long-courses spring/autumn split is visible in the data** — 98 adverts
  dated April against 27 dated October. The system can indeed work it out, as
  answer 7 to the brief assumed, because the check dates already encode it.
  No special-casing needed: it falls out of the check-date window.
- **Every section has exactly one annual check month**, which is why the
  multi-section merging in §5 currently merges nothing.
- **`providers` and `vol_orgs` are one-advert-per-advertiser sections** (93
  adverts → 92 recipients; 130 → 129). Those two campaigns are almost pure
  email volume with a one-item page each, so they will be the fastest to build
  and the best choice for the first live run (§11, step 10) — a 92-recipient
  February providers campaign exercises the whole pipeline with the simplest
  possible page.

### One thing left for CJS

Not a build decision, but they should know before the first work days campaign:
**169 of 325 published work days have no check date**, so a campaign would
reach roughly half the section and the rest would never be checked. For short
courses the same gap is correct and expected — the section is ad hoc and only
the 183 dated rows are on a cycle. For work days it looks like an omission
rather than a policy. Ask whether the undated ones should be checked, and if so
have someone set their check dates before the November run.

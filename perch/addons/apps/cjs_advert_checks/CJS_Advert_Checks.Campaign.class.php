<?php

/*
 * Building a campaign and moving its adverts through the states.
 *
 * build() is separate from any sending on purpose. Someone should be able to
 * see how many people a campaign will email, how many adverts that covers and
 * who is excluded and why, before a single message leaves. Building twice is
 * safe: the unique keys on recipients and items mean a rebuild updates what is
 * there rather than duplicating it.
 */
class CJS_Advert_Checks_Campaign
{
    /* ------------------------------------------------------------ selection */

    /*
     * The adverts a campaign covers.
     *
     * The grace rule is the COALESCE/NULLIF line: an advert posted or updated
     * within graceMonths of the check date is left until next year. It leans
     * on firstOnline rather than dateUpdated because dateUpdated is 0%
     * populated on providers, short courses and work days and only 31% and 10%
     * on the two long-course sections, while firstOnline is 80-100% on all
     * seven. Auto-maintaining dateUpdated from now on (see the training and
     * workdays apps) improves next year's checks, not this year's.
     */
    /*
     * The filters a campaign applies, in the order they narrow things down,
     * each with a label so a build that finds nothing can say which one did
     * it. select_adverts() and explain() both read this, so the two can never
     * drift apart and describe different queries.
     */
    public static function filters($campaign, $section)
    {
        $DB = PerchDB::fetch();

        $filters = [
            ['label' => 'published',  'sql' => CJS_Advert_Checks_Sections::status_sql($section)],
        ];

        if ($section['extra_filter']) {
            $filters[] = ['label' => 'in this section', 'sql' => $section['extra_filter']];
        }

        if (!$campaign['includePaid'] && $section['paid_filter']) {
            $filters[] = ['label' => 'free (not paid)', 'sql' => $section['paid_filter']];
        }

        if ($section['has_display_until']) {
            $filters[] = ['label' => 'not past its display-until date',
                          'sql'   => '(displayUntil >= CURDATE() OR displayUntil = "0000-00-00" '
                                    .'OR displayUntil IS NULL)'];
        }

        $filters[] = ['label' => 'check date in range',
                      'sql'   => '(checkDate >= '.$DB->pdb($campaign['checkDateFrom'])
                                .' AND checkDate <= '.$DB->pdb($campaign['checkDateTo']).')'];

        $grace = (int) $campaign['graceMonths'];

        $filters[] = ['label' => 'not posted or updated in the last '.$grace.' months',
                      'sql'   => 'COALESCE(NULLIF(dateUpdated, "0000-00-00"), firstOnline)
                                    < DATE_SUB('.$DB->pdb($campaign['checkDateTo']).', INTERVAL '.$grace.' MONTH)'];

        return $filters;
    }

    public static function select_adverts($campaign, $section_key)
    {
        $DB      = PerchDB::fetch();
        $section = CJS_Advert_Checks_Sections::get($section_key);

        if (!$section) return [];

        $where = [];

        foreach (self::filters($campaign, $section) as $filter) {
            $where[] = $filter['sql'];
        }

        $sql = 'SELECT * FROM '.$section['table'].'
                 WHERE '.implode("\n   AND ", $where).'
                 ORDER BY '.$section['id'].' ASC';

        $rows = $DB->get_rows($sql);

        /*
         * Perch's get_rows() catches the PDO exception itself and returns
         * false, so a broken query and a query that genuinely matches nothing
         * both arrive here as "no adverts". That is indistinguishable to
         * whoever pressed Build, so say which it was.
         */
        if ($rows === false) {
            CJS_Advert_Checks::log('selection query FAILED for section '.$section_key.' - '
                                  .'the campaign will look as though it found nothing. SQL: '
                                  .preg_replace('/\s+/', ' ', $sql));

            throw new Exception('The query for '.$section['label'].' failed. The database said: '
                               .($DB->error_msg ? $DB->error_msg : 'no reason given')
                               .'. Check that '.$section['table'].' exists and has the expected columns.');
        }

        return (array) $rows;
    }

    /*
     * Why a campaign found what it found: for each section, how many rows the
     * table holds and how many survive each filter in turn. Built for the
     * case where Build returns nothing and the screen has no way to say
     * whether that is correct, a date range that matches no adverts, or a
     * table that is not there at all.
     */
    public static function explain($campaign)
    {
        $DB  = PerchDB::fetch();
        $out = [];

        foreach (CJS_Advert_Checks_Sections::from_campaign($campaign) as $key => $section) {

            $row = ['section' => $section['label'], 'table' => $section['table'],
                    'error' => false, 'total' => 0, 'steps' => []];

            $total = $DB->get_value('SELECT COUNT(*) FROM '.$section['table']);

            if ($total === false || $total === null) {
                $row['error'] = 'Cannot read '.$section['table'].'. '
                              . ($DB->error_msg ? $DB->error_msg : 'The table may not exist on this server.');
                $out[$key]    = $row;
                continue;
            }

            $row['total'] = (int) $total;

            $where = [];

            foreach (self::filters($campaign, $section) as $filter) {

                $where[] = $filter['sql'];

                $n = $DB->get_value('SELECT COUNT(*) FROM '.$section['table'].'
                                      WHERE '.implode(' AND ', $where));

                if ($n === false || $n === null) {
                    $row['error'] = 'The "'.$filter['label'].'" filter failed. '
                                  . ($DB->error_msg ? $DB->error_msg : 'no reason given');
                    break;
                }

                $row['steps'][] = ['label' => $filter['label'], 'count' => (int) $n];
            }

            $out[$key] = $row;
        }

        return $out;
    }

    /*
     * Who an advert's check email goes to.
     *
     * The advert's own contactEmail first, as decided, then the
     * organisation's. On work days and short courses the advert-level address
     * is mostly empty - 122 of 126 work days in the November check fall back -
     * so the fallback is a main path here, not an edge case.
     */
    private static function resolve_recipient($section, $row, &$orgs)
    {
        $orgID = isset($row['organisationID']) ? (int) $row['organisationID'] : 0;

        if ($orgID && !isset($orgs[$orgID])) {
            $DB = PerchDB::fetch();
            $orgs[$orgID] = $DB->get_row('SELECT * FROM '.$section['org_table'].'
                                           WHERE organisationID = '.$orgID.' LIMIT 1');
        }

        $org = $orgID && is_array($orgs[$orgID]) ? $orgs[$orgID] : [];

        if (CJS_Advert_Checks::is_do_not_contact(isset($org['doNotContact']) ? $org['doNotContact'] : '')) {
            return ['email' => '', 'reason' => 'do_not_contact', 'org' => $org];
        }

        /* A branch office suppressed through its master. */
        if (!empty($org['master_organisationID'])) {
            $masterID = (int) $org['master_organisationID'];

            if ($masterID && $masterID !== $orgID) {
                $DB     = PerchDB::fetch();
                $master = $DB->get_row('SELECT doNotContact FROM '.$section['org_table'].'
                                         WHERE organisationID = '.$masterID.' LIMIT 1');

                if (is_array($master) && CJS_Advert_Checks::is_do_not_contact($master['doNotContact'])) {
                    return ['email' => '', 'reason' => 'do_not_contact', 'org' => $org];
                }
            }
        }

        $email = CJS_Advert_Checks::normalise_email(isset($row['contactEmail']) ? $row['contactEmail'] : '');

        if ($email === '') {
            $email = CJS_Advert_Checks::normalise_email(isset($org['contactEmail']) ? $org['contactEmail'] : '');
        }

        if ($email === '') return ['email' => '', 'reason' => 'no_email', 'org' => $org];

        return ['email' => $email, 'reason' => '', 'org' => $org];
    }

    /* ---------------------------------------------------------------- build */

    /*
     * Resolve the campaign into recipients and items. Returns a summary for
     * the admin screen. Safe to run again: existing rows are updated, items
     * that have left 'pending' are not touched, and anything that has dropped
     * out of the selection since the last build is removed only if nothing has
     * happened to it yet.
     */
    public static function build($campaignID)
    {
        $DB       = PerchDB::fetch();
        $campaign = CJS_Advert_Checks::campaign($campaignID);

        if (!is_array($campaign)) return false;

        $sections = CJS_Advert_Checks_Sections::from_campaign($campaign);
        $orgs     = [];
        $seen     = [];
        $summary  = ['adverts' => 0, 'recipients' => 0, 'excluded' => 0, 'skipped' => 0, 'errors' => []];

        /* A campaign with no sections selects nothing however good its dates
           are, and the screen would otherwise just report nothing found. */
        if (!count($sections)) {
            $summary['errors'][] = 'This campaign has no sections ticked, so there is nothing for it to '
                                 . 'look at. Edit the settings and choose at least one section from the '
                                 . $campaign['campaignDirectory'].' directory.';

            return $summary;
        }

        foreach ($sections as $key => $section) {

            try {
                $found = self::select_adverts($campaign, $key);
            } catch (Exception $e) {
                $summary['errors'][] = $e->getMessage();
                continue;
            }

            foreach ($found as $row) {

                $summary['adverts']++;

                $who = self::resolve_recipient($section, $row, $orgs);

                $email = $who['email'] !== ''
                            ? $who['email']
                            /* Excluded recipients still get a row, keyed on
                               something stable, so the exceptions screen can
                               list the adverts nobody can be emailed about
                               rather than them vanishing from the campaign. */
                            : '!'.$who['reason'].'-org'.(int) $row['organisationID'];

                $recipientID = self::upsert_recipient($campaignID, $email, $who, $row, $section);

                $title = isset($row[$section['title']]) ? $row[$section['title']] : '';

                self::upsert_item($campaignID, $recipientID, $key, $row, $section, $title);

                $seen[$key][] = (int) $row[$section['id']];
            }
        }

        /* Items that have fallen out of the selection. Only the untouched ones
           go: an advert already confirmed or removed stays on the campaign as
           the record of what happened to it. */
        foreach ($sections as $key => $section) {
            $keep = isset($seen[$key]) ? $seen[$key] : [];

            $sql = 'DELETE FROM '.CJS_Advert_Checks::table('items').'
                     WHERE campaignID = '.(int) $campaignID.'
                       AND itemSection = '.$DB->pdb($key).'
                       AND itemState = "pending"';

            if (count($keep)) {
                $sql .= ' AND advertID NOT IN ('.implode(',', array_map('intval', $keep)).')';
            }

            $DB->execute($sql);
        }

        /* Recipients left with no items at all - every advert of theirs has
           gone. Nothing has been sent to them yet or they would not be empty. */
        $DB->execute('DELETE r FROM '.CJS_Advert_Checks::table('recipients').' r
                       LEFT JOIN '.CJS_Advert_Checks::table('items').' i
                              ON i.recipientID = r.recipientID
                           WHERE r.campaignID = '.(int) $campaignID.'
                             AND r.sentInitial IS NULL
                             AND i.itemID IS NULL');

        self::refresh_counts($campaignID);

        $counts                = CJS_Advert_Checks::campaign_counts($campaignID);
        $summary['recipients'] = $counts['recipients'] - $counts['excluded'];
        $summary['excluded']   = $counts['excluded'];

        return $summary;
    }

    private static function upsert_recipient($campaignID, $email, $who, $row, $section)
    {
        $DB = PerchDB::fetch();

        $existing = $DB->get_row('SELECT recipientID FROM '.CJS_Advert_Checks::table('recipients').'
                                   WHERE campaignID = '.(int) $campaignID.'
                                     AND recipientEmail = '.$DB->pdb($email).' LIMIT 1');

        if (is_array($existing)) return (int) $existing['recipientID'];

        $org  = $who['org'];
        $name = '';

        if (isset($row['contactName']) && trim((string) $row['contactName']) !== '') {
            $name = trim((string) $row['contactName']);
        } elseif (isset($org['contactName'])) {
            $name = trim((string) $org['contactName']);
        }

        return (int) $DB->insert(CJS_Advert_Checks::table('recipients'), [
            'campaignID'       => (int) $campaignID,
            'recipientToken'   => CJS_Advert_Checks::generate_token(),
            'recipientEmail'   => $email,
            'recipientName'    => $name,
            'organisationID'   => isset($row['organisationID']) ? (int) $row['organisationID'] : 0,
            'organisationName' => isset($org['name']) ? $org['name'] : '',
            'excludedReason'   => $who['reason'],
        ]);
    }

    private static function upsert_item($campaignID, $recipientID, $key, $row, $section, $title)
    {
        $DB = PerchDB::fetch();

        $existing = $DB->get_row('SELECT itemID, itemState FROM '.CJS_Advert_Checks::table('items').'
                                   WHERE campaignID = '.(int) $campaignID.'
                                     AND itemSection = '.$DB->pdb($key).'
                                     AND advertID = '.(int) $row[$section['id']].' LIMIT 1');

        if (is_array($existing)) {
            /* Only re-point an item nothing has happened to. */
            if ($existing['itemState'] === 'pending') {
                $DB->update(CJS_Advert_Checks::table('items'), [
                    'recipientID' => (int) $recipientID,
                    'advertTitle' => (string) $title,
                ], 'itemID', (int) $existing['itemID']);
            }

            return (int) $existing['itemID'];
        }

        return (int) $DB->insert(CJS_Advert_Checks::table('items'), [
            'campaignID'     => (int) $campaignID,
            'recipientID'    => (int) $recipientID,
            'itemSection'    => $key,
            'advertID'       => (int) $row[$section['id']],
            'advertTitle'    => (string) $title,
            'organisationID' => isset($row['organisationID']) ? (int) $row['organisationID'] : 0,
            'itemState'      => 'pending',
            'checkDateWas'   => CJS_Advert_Checks::is_empty_date(isset($row['checkDate']) ? $row['checkDate'] : null)
                                    ? null : $row['checkDate'],
        ]);
    }

    private static function refresh_counts($campaignID)
    {
        $DB = PerchDB::fetch();

        $DB->execute('UPDATE '.CJS_Advert_Checks::table('recipients').' r
                         SET itemCount = (SELECT COUNT(*) FROM '.CJS_Advert_Checks::table('items').' i
                                           WHERE i.recipientID = r.recipientID)
                       WHERE r.campaignID = '.(int) $campaignID);
    }

    /* ------------------------------------------------------------ recipients */

    public static function recipients($campaignID, $excluded = false)
    {
        $DB  = PerchDB::fetch();
        $sql = 'SELECT * FROM '.CJS_Advert_Checks::table('recipients').'
                 WHERE campaignID = '.(int) $campaignID.'
                   AND excludedReason '.($excluded ? '<> ""' : '= ""').'
                 ORDER BY organisationName ASC, recipientEmail ASC';

        return (array) $DB->get_rows($sql);
    }

    public static function items($campaignID, $recipientID = false)
    {
        $DB  = PerchDB::fetch();
        $sql = 'SELECT * FROM '.CJS_Advert_Checks::table('items').'
                 WHERE campaignID = '.(int) $campaignID;

        if ($recipientID !== false) $sql .= ' AND recipientID = '.(int) $recipientID;

        $sql .= ' ORDER BY itemSection ASC, advertTitle ASC';

        return (array) $DB->get_rows($sql);
    }

    public static function item($itemID)
    {
        $DB = PerchDB::fetch();

        return $DB->get_row('SELECT * FROM '.CJS_Advert_Checks::table('items').'
                              WHERE itemID = '.(int) $itemID.' LIMIT 1');
    }

    /*
     * Non-responders, for the reminder and follow-up stages. A recipient has
     * responded if anything of theirs has moved off 'pending' - confirming one
     * advert and asking for a change to another is still a reply, and chasing
     * them would be the thing the brief most wants to stop.
     */
    public static function non_responders($campaignID)
    {
        $DB = PerchDB::fetch();

        return (array) $DB->get_rows('SELECT r.* FROM '.CJS_Advert_Checks::table('recipients').' r
                                       WHERE r.campaignID = '.(int) $campaignID.'
                                         AND r.excludedReason = ""
                                         AND r.respondedAt IS NULL
                                         AND EXISTS (SELECT 1 FROM '.CJS_Advert_Checks::table('items').' i
                                                      WHERE i.recipientID = r.recipientID
                                                        AND i.itemState = "pending")
                                       ORDER BY r.recipientID ASC');
    }

    /* ------------------------------------------------------- state changes */

    /*
     * Confirm one advert, from the page or from a member of staff ticking it
     * off after an email reply.
     *
     * checkDate rolls from the OLD check date, not from today, so the annual
     * cycle stays on the same date however late the advertiser answers.
     * displayUntil follows only when it is set and would otherwise fall before
     * the new check date - which keeps a deliberate far-future end date intact
     * while stopping a just-confirmed advert expiring before anyone looks at
     * it again.
     */
    public static function confirm($itemID, $via = 'page', $by = '')
    {
        $DB   = PerchDB::fetch();
        $item = self::item($itemID);

        if (!is_array($item))                 return false;
        if ($item['itemState'] === 'confirmed') return true;

        $section = CJS_Advert_Checks_Sections::get($item['itemSection']);

        if (!$section) return false;

        $advert = $DB->get_row('SELECT * FROM '.$section['table'].'
                                 WHERE '.$section['id'].' = '.(int) $item['advertID'].' LIMIT 1');

        if (!is_array($advert)) {
            CJS_Advert_Checks::log('confirm: advert '.$item['itemSection'].'/'.$item['advertID'].' is gone');
            return false;
        }

        $was   = CJS_Advert_Checks::is_empty_date($advert['checkDate']) ? null : $advert['checkDate'];
        $today = date('Y-m-d');
        $year  = date('Y-m-d', strtotime('+12 months'));

        /*
         * Normally the new check date is twelve months on from the OLD one, so
         * the annual cycle stays on the same date however late in the window
         * the advertiser replies.
         *
         * But a backlog breaks that. Found on the dev data: a provider last
         * checked in February 2025, confirmed in November 2026, would roll to
         * February 2026 - a date already gone, so confirming bought it nothing
         * and it would be due again immediately. Where the old date plus a
         * year is still in the past, roll from today instead, which is what
         * "confirmation gives another year online" has to mean for an advert
         * that was overdue.
         */
        $now = $was ? date('Y-m-d', strtotime($was.' +12 months')) : $year;

        if ($now <= $today) $now = $year;

        $update = ['checkDate' => $now];

        if ($section['has_display_until']
            && !CJS_Advert_Checks::is_empty_date($advert['displayUntil'])
            && $advert['displayUntil'] < $now) {

            $update['displayUntil'] = $now;
        }

        /* An advert suspended by this campaign's own deadline step and then
           confirmed is being relisted, so put its status back as well. */
        $state = 'confirmed';

        if ($item['itemState'] === 'removed' && $item['statusWas'] !== '') {
            $update['advertStatus'] = $item['statusWas'];
            $state                  = 'relisted';
        }

        $DB->update($section['table'], $update, $section['id'], (int) $item['advertID']);

        $DB->update(CJS_Advert_Checks::table('items'), [
            'itemState'    => $state,
            'confirmedAt'  => date('Y-m-d H:i:s'),
            'confirmedVia' => $via,
            'confirmedBy'  => (string) $by,
            'checkDateWas' => $was,
            'checkDateNow' => $now,
            'relistedAt'   => $state === 'relisted' ? date('Y-m-d H:i:s') : $item['relistedAt'],
        ], 'itemID', (int) $itemID);

        self::mark_responded($item['recipientID']);

        return true;
    }

    /*
     * A change request. Deliberately does not roll the check date: the advert
     * stays outstanding on the campaign until somebody actions the change and
     * confirms it, which is what stops a "please change this" being filed as
     * a renewal.
     */
    public static function request_amendment($itemID, $note, $via = 'page')
    {
        $DB   = PerchDB::fetch();
        $item = self::item($itemID);

        if (!is_array($item)) return false;

        $existing = (string) $item['amendNote'];
        $stamp    = date('Y-m-d H:i:s');
        $note     = trim((string) $note);

        $DB->update(CJS_Advert_Checks::table('items'), [
            'itemState' => 'amend',
            'amendAt'   => $stamp,
            'amendNote' => trim($existing."\n\n".'['.$stamp.' via '.$via.'] '.$note),
        ], 'itemID', (int) $itemID);

        self::mark_responded($item['recipientID']);

        return true;
    }

    /* Appends a line to the note without changing the state - used for the
       audit trail when an advertiser edits their volunteering types. */
    public static function note($itemID, $line)
    {
        $DB   = PerchDB::fetch();
        $item = self::item($itemID);

        if (!is_array($item)) return false;

        $DB->update(CJS_Advert_Checks::table('items'), [
            'amendNote' => trim((string) $item['amendNote']."\n".'['.date('Y-m-d H:i:s').'] '.$line),
        ], 'itemID', (int) $itemID);

        return true;
    }

    public static function withdraw($itemID, $via = 'page')
    {
        $DB = PerchDB::fetch();

        $item = self::item($itemID);

        if (!is_array($item)) return false;

        $DB->update(CJS_Advert_Checks::table('items'),
                    ['itemState' => 'withdrawn', 'amendAt' => date('Y-m-d H:i:s')],
                    'itemID', (int) $itemID);

        self::mark_responded($item['recipientID']);

        return true;
    }

    private static function mark_responded($recipientID)
    {
        $DB = PerchDB::fetch();

        $DB->execute('UPDATE '.CJS_Advert_Checks::table('recipients').'
                         SET respondedAt = COALESCE(respondedAt, '.$DB->pdb(date('Y-m-d H:i:s')).')
                       WHERE recipientID = '.(int) $recipientID);
    }

    /*
     * The deadline step: take the unconfirmed adverts out of view.
     *
     * Reviewed and actioned by a person, never on a timer, because that is
     * what CJS asked for - "currently any unconfirmed ads are archived /
     * removed from view, we don't auto delete". statusWas is recorded first so
     * relisting restores exactly what was there, and nothing is deleted.
     */
    public static function remove_unconfirmed($campaignID, $itemIDs = false)
    {
        $DB    = PerchDB::fetch();
        $items = self::items($campaignID);
        $done  = 0;

        foreach ($items as $item) {

            if ($item['itemState'] !== 'pending')                                  continue;
            if (is_array($itemIDs) && !in_array((int) $item['itemID'], $itemIDs))   continue;

            $section = CJS_Advert_Checks_Sections::get($item['itemSection']);

            if (!$section) continue;

            $advert = $DB->get_row('SELECT advertStatus FROM '.$section['table'].'
                                     WHERE '.$section['id'].' = '.(int) $item['advertID'].' LIMIT 1');

            if (!is_array($advert)) continue;

            $DB->update($section['table'], ['advertStatus' => $section['suspend_status']],
                        $section['id'], (int) $item['advertID']);

            $DB->update(CJS_Advert_Checks::table('items'), [
                'itemState' => 'removed',
                'statusWas' => $advert['advertStatus'],
                'removedAt' => date('Y-m-d H:i:s'),
            ], 'itemID', (int) $item['itemID']);

            $done++;
        }

        return $done;
    }

    /*
     * Put a removed advert back. Separate from confirm() because staff relist
     * from the admin on the strength of a phone call as often as a reply, and
     * that should not be recorded as the advertiser having confirmed.
     */
    public static function relist($itemID, $by = '')
    {
        $DB   = PerchDB::fetch();
        $item = self::item($itemID);

        if (!is_array($item) || $item['itemState'] !== 'removed') return false;

        $section = CJS_Advert_Checks_Sections::get($item['itemSection']);

        if (!$section) return false;

        $status = $item['statusWas'] !== '' ? $item['statusWas'] : $section['published_status'][0];

        $DB->update($section['table'], ['advertStatus' => $status],
                    $section['id'], (int) $item['advertID']);

        $DB->update(CJS_Advert_Checks::table('items'), [
            'itemState'   => 'relisted',
            'relistedAt'  => date('Y-m-d H:i:s'),
            'confirmedBy' => (string) $by,
        ], 'itemID', (int) $itemID);

        self::mark_responded($item['recipientID']);

        return true;
    }
}

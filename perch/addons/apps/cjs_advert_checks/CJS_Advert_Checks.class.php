<?php

/*
 * Annual advert checks: tables, tokens and the small shared helpers.
 *
 * Once a year CJS asks every free advertiser to confirm their listings are
 * still right. Until now that was a CSV export mail-merged in Outlook, which
 * works but leaves nothing behind: no record that a check went out, no way to
 * tell who replied, and so no way to build a reminder list that skips the
 * people who already did.
 *
 * This app is that record. The email and the page are the visible part; the
 * state in perch3_advert_check_items is the part that makes a campaign
 * finishable.
 *
 * Nothing here deletes an advert. The worst a campaign does on its own is set
 * advertStatus to suspended or archived, keeping the previous value so the
 * change can be undone from the admin when somebody finally replies.
 */
class CJS_Advert_Checks
{
    /*
     * Perch runs no installer for an app switched on by hand in
     * config/apps.php, so the tables are created on first sight of the admin
     * page instead. Idempotent, and cheap enough to call on every request:
     * seven CREATE TABLE IF NOT EXISTS against an existing database is
     * noise next to the rest of a Perch page load.
     */
    private static $installed = false;

    public static function table($name)
    {
        return PERCH_DB_PREFIX.'advert_check_'.$name;
    }

    /*
     * CREATE TABLE IF NOT EXISTS does nothing for a table that already exists,
     * so a column added after the first install needs adding by hand. This is
     * how: idempotent, cheap, and safe to call on every request.
     */
    private static function ensure_column($table, $column, $definition)
    {
        $DB = PerchDB::fetch();

        try {
            $existing = $DB->get_rows('SHOW COLUMNS FROM '.$table.' LIKE '.$DB->pdb($column));

            if (PerchUtil::count($existing)) return;

            $DB->execute('ALTER TABLE '.$table.' ADD COLUMN '.$column.' '.$definition);

            self::log('added column '.$column.' to '.$table);
        } catch (Exception $e) {
            self::log('could not add column '.$column.' to '.$table.': '.$e->getMessage());
        }
    }

    /* ------------------------------------------------------- app state */

    public static function state_set($key, $value)
    {
        $DB = PerchDB::fetch();

        $DB->execute('REPLACE INTO '.self::table('state').' (stateKey, stateValue)
                      VALUES ('.$DB->pdb((string) $key).', '.$DB->pdb((string) $value).')');
    }

    public static function state_get($key)
    {
        $DB  = PerchDB::fetch();
        $row = $DB->get_row('SELECT stateValue FROM '.self::table('state').'
                              WHERE stateKey = '.$DB->pdb((string) $key).' LIMIT 1');

        return is_array($row) ? $row['stateValue'] : false;
    }

    /*
     * Cron records every run, including the ones that find an empty queue.
     *
     * That is the point: without a heartbeat, "cron ran and had nothing to do"
     * and "cron has never run" look exactly the same from the admin, and the
     * first question anybody asks when mail does not arrive is whether the
     * scheduler is firing at all.
     */
    public static function note_cron_run()
    {
        self::state_set('cron_last_run', date('Y-m-d H:i:s'));
    }

    public static function last_cron_run()
    {
        $when = self::state_get('cron_last_run');

        return $when ? $when : false;
    }

    /*
     * How the cron heartbeat reads on screen: never, recent, or stale. The
     * schedule is five minutes, so anything past fifteen has missed at least
     * two runs and is worth flagging.
     */
    public static function cron_health()
    {
        $when = self::last_cron_run();

        if (!$when) {
            return ['state' => 'never', 'when' => false, 'minutes' => false];
        }

        $minutes = (int) floor((time() - strtotime($when)) / 60);

        return [
            'state'   => $minutes > 15 ? 'stale' : 'ok',
            'when'    => $when,
            'minutes' => $minutes,
        ];
    }

    /* ------------------------------------------------------ test redirect */

    /*
     * While CJS are checking the thing works, every message can be sent to one
     * inbox instead of to the advertisers. Define this in perch/config:
     *
     *     define('CJS_ADVERT_CHECKS_REDIRECT_TO', 'ranger@countryside-jobs.com');
     *
     * Deliberately a config constant and not an admin setting. Turning it off
     * is the single most important step before a real campaign, and it should
     * take a deployment rather than a mis-click - and equally, nobody should
     * be able to turn it ON by accident once real checks are running.
     *
     * The dangerous failure here is not test mail reaching an advertiser. It
     * is this being left on, a campaign going out, and everyone believing the
     * advertisers were asked. So every screen that can says so, the subject
     * line says so, and the body of the email says so.
     */
    public static function redirect_to()
    {
        if (!defined('CJS_ADVERT_CHECKS_REDIRECT_TO')) return false;

        $address = self::normalise_email(CJS_ADVERT_CHECKS_REDIRECT_TO);

        return $address === '' ? false : $address;
    }

    /*
     * The warning every admin screen shows while the redirect is on. Returned
     * as a Perch failure block rather than an info block on purpose: this is
     * not a neutral piece of information.
     */
    public static function redirect_warning($HTML)
    {
        $address = self::redirect_to();

        if (!$address) return '';

        return $HTML->failure_block('Test mode: advertisers are NOT being emailed',
            'Every message from this app is going to <strong>'.$HTML->encode($address).'</strong> instead '
            .'of to the advertiser, with the intended address in the subject line. Nothing reaches an '
            .'advertiser while this is on, so a campaign sent now has not actually asked anybody '
            .'anything.<br /><br />'
            .'Turn it off by removing <code>CJS_ADVERT_CHECKS_REDIRECT_TO</code> from '
            .'<code>perch/config</code> on the server, then send the campaign again &mdash; the send log '
            .'records which messages were redirected, so you can tell them apart.');
    }

    public static function install()
    {
        if (self::$installed) return;

        $DB = PerchDB::fetch();

        $DB->execute('CREATE TABLE IF NOT EXISTS '.self::table('campaigns').' (
            campaignID        INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            campaignLabel     VARCHAR(255) NOT NULL DEFAULT "",
            campaignDirectory VARCHAR(16)  NOT NULL DEFAULT "",
            campaignSections  VARCHAR(255) NOT NULL DEFAULT "",
            checkDateFrom     DATE DEFAULT NULL,
            checkDateTo       DATE DEFAULT NULL,
            graceMonths       TINYINT(3) UNSIGNED NOT NULL DEFAULT 2,
            includePaid       TINYINT(1) NOT NULL DEFAULT 0,
            campaignDeadline  DATE DEFAULT NULL,
            noResponseRule    VARCHAR(8)   NOT NULL DEFAULT "keep",
            fromEmail         VARCHAR(255) NOT NULL DEFAULT "",
            fromName          VARCHAR(255) NOT NULL DEFAULT "",
            replyToEmail      VARCHAR(255) NOT NULL DEFAULT "",
            campaignStatus    VARCHAR(16)  NOT NULL DEFAULT "draft",
            campaignCreated   DATETIME DEFAULT NULL,
            campaignCreatedBy VARCHAR(255) NOT NULL DEFAULT "",
            campaignOpened    DATETIME DEFAULT NULL,
            campaignClosed    DATETIME DEFAULT NULL,
            PRIMARY KEY (campaignID),
            KEY campaignStatus (campaignStatus)
        ) DEFAULT CHARSET=utf8');

        $DB->execute('CREATE TABLE IF NOT EXISTS '.self::table('recipients').' (
            recipientID      INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            campaignID       INT(10) UNSIGNED NOT NULL DEFAULT 0,
            recipientToken   VARCHAR(64)  NOT NULL DEFAULT "",
            recipientEmail   VARCHAR(255) NOT NULL DEFAULT "",
            recipientName    VARCHAR(255) NOT NULL DEFAULT "",
            organisationID   INT(10) UNSIGNED NOT NULL DEFAULT 0,
            organisationName VARCHAR(255) NOT NULL DEFAULT "",
            itemCount        SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
            sentInitial      DATETIME DEFAULT NULL,
            sentReminder     DATETIME DEFAULT NULL,
            sentFollowup     DATETIME DEFAULT NULL,
            firstViewed      DATETIME DEFAULT NULL,
            lastViewed       DATETIME DEFAULT NULL,
            viewCount        INT(10) UNSIGNED NOT NULL DEFAULT 0,
            respondedAt      DATETIME DEFAULT NULL,
            excludedReason   VARCHAR(32) NOT NULL DEFAULT "",
            PRIMARY KEY (recipientID),
            UNIQUE KEY campaign_email (campaignID, recipientEmail),
            UNIQUE KEY recipientToken (recipientToken),
            KEY campaignID (campaignID)
        ) DEFAULT CHARSET=utf8');

        $DB->execute('CREATE TABLE IF NOT EXISTS '.self::table('items').' (
            itemID         INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            campaignID     INT(10) UNSIGNED NOT NULL DEFAULT 0,
            recipientID    INT(10) UNSIGNED NOT NULL DEFAULT 0,
            itemSection    VARCHAR(32)  NOT NULL DEFAULT "",
            advertID       INT(10) UNSIGNED NOT NULL DEFAULT 0,
            advertTitle    VARCHAR(255) NOT NULL DEFAULT "",
            organisationID INT(10) UNSIGNED NOT NULL DEFAULT 0,
            itemState      VARCHAR(16)  NOT NULL DEFAULT "pending",
            confirmedAt    DATETIME DEFAULT NULL,
            confirmedVia   VARCHAR(16)  NOT NULL DEFAULT "",
            confirmedBy    VARCHAR(255) NOT NULL DEFAULT "",
            amendNote      TEXT,
            amendAt        DATETIME DEFAULT NULL,
            checkDateWas   DATE DEFAULT NULL,
            checkDateNow   DATE DEFAULT NULL,
            statusWas      VARCHAR(16)  NOT NULL DEFAULT "",
            removedAt      DATETIME DEFAULT NULL,
            relistedAt     DATETIME DEFAULT NULL,
            PRIMARY KEY (itemID),
            UNIQUE KEY campaign_advert (campaignID, itemSection, advertID),
            KEY recipientID (recipientID),
            KEY itemState (itemState)
        ) DEFAULT CHARSET=utf8');

        $DB->execute('CREATE TABLE IF NOT EXISTS '.self::table('templates').' (
            templateID        INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            templateDirectory VARCHAR(16)  NOT NULL DEFAULT "",
            templateStage     VARCHAR(16)  NOT NULL DEFAULT "",
            templateSection   VARCHAR(32)  NOT NULL DEFAULT "",
            templateSubject   VARCHAR(255) NOT NULL DEFAULT "",
            templateBody      TEXT,
            templateUpdated   DATETIME DEFAULT NULL,
            templateUpdatedBy VARCHAR(255) NOT NULL DEFAULT "",
            PRIMARY KEY (templateID),
            UNIQUE KEY slot (templateDirectory, templateStage, templateSection)
        ) DEFAULT CHARSET=utf8');

        /*
         * one_per_stage is the whole of the double-send protection. A second
         * click, two overlapping cron runs or a retry all collide on the
         * unique key and the insert fails, which is the outcome we want. It
         * belongs in the schema rather than in a check-then-insert, because
         * a check-then-insert is exactly the race it has to survive.
         */
        $DB->execute('CREATE TABLE IF NOT EXISTS '.self::table('sends').' (
            sendID         INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            campaignID     INT(10) UNSIGNED NOT NULL DEFAULT 0,
            recipientID    INT(10) UNSIGNED NOT NULL DEFAULT 0,
            sendStage      VARCHAR(16)  NOT NULL DEFAULT "",
            sendTo         VARCHAR(255) NOT NULL DEFAULT "",
            sendStatus     VARCHAR(16)  NOT NULL DEFAULT "queued",
            sendAttempts   TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
            sendQueuedAt   DATETIME DEFAULT NULL,
            sendSentAt     DATETIME DEFAULT NULL,
            sendError      TEXT,
            sendClaim      VARCHAR(64)  NOT NULL DEFAULT "",
            sendRedirectedTo VARCHAR(255) NOT NULL DEFAULT "",
            brevoMessageID VARCHAR(255) NOT NULL DEFAULT "",
            PRIMARY KEY (sendID),
            UNIQUE KEY one_per_stage (campaignID, recipientID, sendStage),
            KEY sendStatus (sendStatus),
            KEY sendClaim (sendClaim)
        ) DEFAULT CHARSET=utf8');

        /*
         * A key/value scratchpad for the app. Just now it holds one thing:
         * when cron last ran. Deliberately its own table rather than Perch's
         * settings, because cron.php boots the front-end runtime and there is
         * no guarantee PerchSettings is autoloaded there - and the one script
         * that must never fatal is the one nobody watches.
         */
        $DB->execute('CREATE TABLE IF NOT EXISTS '.self::table('state').' (
            stateKey   VARCHAR(64)  NOT NULL DEFAULT "",
            stateValue VARCHAR(255) NOT NULL DEFAULT "",
            PRIMARY KEY (stateKey)
        ) DEFAULT CHARSET=utf8');

        /* Added after the first installs, so it needs the migration path
           rather than the CREATE above. Holds where a message actually went
           when the test redirect rewrote it; empty on a normal send. */
        self::ensure_column(self::table('sends'), 'sendRedirectedTo', 'VARCHAR(255) NOT NULL DEFAULT ""');

        self::$installed = true;

        /* install() is called from every entry point, and all of them load the
           whole app - but a future one that forgets should get working tables
           rather than a fatal error over the copy it is not using. */
        if (class_exists('CJS_Advert_Checks_Templates')) {
            CJS_Advert_Checks_Templates::seed();
        }
    }

    /* ---------------------------------------------------------------- tokens */

    /*
     * A bearer secret in a URL, the same model as cjs_feed_keys. 32 hex
     * characters is not meant to be unguessable forever; it is meant to
     * survive a once-a-year email, identify the advertiser without making
     * them quote a reference back, and stop working when the campaign closes.
     *
     * A forwarded link lets whoever holds it confirm those adverts. For data
     * already public on the site that is an acceptable trade against making
     * advertisers hold a password for one visit a year.
     */
    public static function generate_token()
    {
        if (function_exists('random_bytes')) return bin2hex(random_bytes(16));

        return bin2hex(openssl_random_pseudo_bytes(16));
    }

    /*
     * The recipient for a token, with its campaign, or false. Returns false
     * rather than raising for every kind of miss - bad shape, unknown token,
     * closed campaign - so the public page has one path for "this link does
     * not work" and never leaks which kind of miss it was.
     */
    public static function find_token($token)
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/i', $token)) return false;

        $DB = PerchDB::fetch();

        try {
            $sql = 'SELECT r.*, c.campaignLabel, c.campaignDirectory, c.campaignSections,
                           c.campaignDeadline, c.noResponseRule, c.campaignStatus,
                           c.replyToEmail, c.fromEmail, c.fromName
                      FROM '.self::table('recipients').' r
                      JOIN '.self::table('campaigns').' c ON c.campaignID = r.campaignID
                     WHERE r.recipientToken = '.$DB->pdb((string) $token).'
                     LIMIT 1';

            $row = $DB->get_row($sql);
        } catch (Exception $e) {
            error_log('[cjs_advert_checks] token lookup failed: '.$e->getMessage());
            return false;
        }

        if (!is_array($row))                    return false;
        if ($row['campaignStatus'] === 'closed') return false;

        /*
         * A draft campaign's links DO work. Nobody outside CJS has a token
         * until the first email goes out, so there is nothing to protect
         * against - and the campaign screen offers staff a "their check page"
         * link against every recipient, which is the only way to see what an
         * advertiser will get before sending it. Rejecting drafts made every
         * one of those links say "this link has expired".
         */
        return $row;
    }

    public static function record_view($recipientID)
    {
        $DB  = PerchDB::fetch();
        $now = date('Y-m-d H:i:s');

        $DB->execute('UPDATE '.self::table('recipients').'
                         SET viewCount   = viewCount + 1,
                             lastViewed  = '.$DB->pdb($now).',
                             firstViewed = COALESCE(firstViewed, '.$DB->pdb($now).')
                       WHERE recipientID = '.(int) $recipientID);
    }

    /* ------------------------------------------------------- shared helpers */

    /*
     * doNotContact is spelled two ways. The Training Directory stores 1/0/"";
     * the Volunteer Directory stores No/0/Ye - "Ye" being a "Yes" truncated by
     * the column width. So neither = '1' nor = 'Yes' finds everyone, and a
     * miss here emails somebody who asked not to be emailed. Hence a set, and
     * hence no clever one-liner.
     */
    public static function is_do_not_contact($value)
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'y', 'ye', 'yes', 'true'], true);
    }

    /*
     * An address is the advertiser's identity in a campaign, so it has to
     * normalise the same way every time or the unique key stops doing its job.
     */
    public static function normalise_email($email)
    {
        $email = strtolower(trim((string) $email));

        if ($email === '')                                     return '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))        return '';

        return $email;
    }

    public static function is_empty_date($value)
    {
        return $value === null || $value === '' || $value === '0000-00-00';
    }

    /* --------------------------------------------------------- campaign CRUD */

    public static function campaigns($status = false)
    {
        $DB  = PerchDB::fetch();
        $sql = 'SELECT * FROM '.self::table('campaigns');

        if ($status) $sql .= ' WHERE campaignStatus = '.$DB->pdb((string) $status);

        $sql .= ' ORDER BY campaignID DESC';

        return $DB->get_rows($sql);
    }

    public static function campaign($id)
    {
        $DB = PerchDB::fetch();

        return $DB->get_row('SELECT * FROM '.self::table('campaigns').'
                              WHERE campaignID = '.(int) $id.' LIMIT 1');
    }

    public static function create_campaign($data)
    {
        $DB = PerchDB::fetch();

        $data['campaignCreated'] = date('Y-m-d H:i:s');
        $data['campaignStatus']  = 'draft';

        return $DB->insert(self::table('campaigns'), $data);
    }

    public static function update_campaign($id, $data)
    {
        $DB = PerchDB::fetch();

        $DB->update(self::table('campaigns'), $data, 'campaignID', (int) $id);
    }

    /*
     * Whether a campaign can be deleted rather than closed.
     *
     * Only one that has never sent anything. Once an email has gone out the
     * campaign is the record of what was asked and what came back - who
     * confirmed, who asked for a change, whose advert was taken off view and
     * put back - and that is worth more than tidiness. Those get closed.
     *
     * What this leaves deletable is the thing you actually want to delete: a
     * draft built with the wrong dates.
     */
    public static function can_delete($campaignID)
    {
        $DB  = PerchDB::fetch();
        $row = $DB->get_row('SELECT COUNT(*) AS n FROM '.self::table('sends').'
                              WHERE campaignID = '.(int) $campaignID);

        return !is_array($row) || (int) $row['n'] === 0;
    }

    /*
     * Deletes the campaign and its own rows. Never touches an advert: an
     * advert whose check date was rolled forward by a confirmation keeps the
     * new date, because the advertiser did confirm it.
     */
    public static function delete_campaign($id)
    {
        if (!self::can_delete($id)) return false;

        $DB = PerchDB::fetch();
        $id = (int) $id;

        $DB->execute('DELETE FROM '.self::table('items').'      WHERE campaignID = '.$id);
        $DB->execute('DELETE FROM '.self::table('recipients').' WHERE campaignID = '.$id);
        $DB->execute('DELETE FROM '.self::table('sends').'      WHERE campaignID = '.$id);
        $DB->delete(self::table('campaigns'), 'campaignID', $id);

        return true;
    }

    public static function set_campaign_status($id, $status)
    {
        $data = ['campaignStatus' => $status];

        if ($status === 'open')   $data['campaignOpened'] = date('Y-m-d H:i:s');
        if ($status === 'closed') $data['campaignClosed'] = date('Y-m-d H:i:s');

        self::update_campaign($id, $data);
    }

    /*
     * The counts every admin screen wants, in one query rather than one per
     * state. Campaigns are small - the biggest measured is 129 recipients -
     * so this stays cheap however often it is called.
     */
    public static function campaign_counts($campaignID)
    {
        $DB = PerchDB::fetch();

        $counts = [
            'recipients' => 0, 'excluded' => 0, 'items' => 0,
            'pending'    => 0, 'confirmed' => 0, 'amend' => 0,
            'removed'    => 0, 'relisted'  => 0, 'withdrawn' => 0,
            'queued'     => 0, 'sent'      => 0, 'failed' => 0, 'bounced' => 0,
        ];

        $rows = $DB->get_rows('SELECT itemState, COUNT(*) n FROM '.self::table('items').'
                                WHERE campaignID = '.(int) $campaignID.' GROUP BY itemState');

        foreach ((array) $rows as $row) {
            $counts['items'] += (int) $row['n'];
            if (isset($counts[$row['itemState']])) $counts[$row['itemState']] = (int) $row['n'];
        }

        $rows = $DB->get_rows('SELECT excludedReason, COUNT(*) n FROM '.self::table('recipients').'
                                WHERE campaignID = '.(int) $campaignID.' GROUP BY excludedReason');

        foreach ((array) $rows as $row) {
            $counts['recipients'] += (int) $row['n'];
            if ($row['excludedReason'] !== '') $counts['excluded'] += (int) $row['n'];
        }

        $rows = $DB->get_rows('SELECT sendStatus, COUNT(*) n FROM '.self::table('sends').'
                                WHERE campaignID = '.(int) $campaignID.' GROUP BY sendStatus');

        foreach ((array) $rows as $row) {
            if (isset($counts[$row['sendStatus']])) $counts[$row['sendStatus']] = (int) $row['n'];
        }

        return $counts;
    }

    /*
     * The address a change request goes to. The campaign's reply-to, falling
     * back to the directory default - so a campaign saved without one cannot
     * send an advertiser's amendment nowhere.
     */
    public static function amendment_recipient($campaign)
    {
        if (!empty($campaign['replyToEmail'])) return $campaign['replyToEmail'];

        return $campaign['campaignDirectory'] === 'volunteers'
                    ? 'amy@countryside-jobs.com'
                    : 'training@countryside-jobs.com';
    }

    public static function log($message)
    {
        error_log('[cjs_advert_checks] '.$message);
    }
}

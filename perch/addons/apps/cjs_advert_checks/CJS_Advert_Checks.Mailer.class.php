<?php

/*
 * Queueing and sending.
 *
 * Pressing a stage button in the admin writes 'queued' rows and returns.
 * Nothing is sent in that request: cron.php drains the queue. A Perch admin
 * screen runs in one PHP process, and even at the measured volume - the
 * biggest campaign is 129 recipients - there is no reason to make somebody sit
 * and watch a page spin while HTTP calls go out one at a time.
 *
 * Sending is Brevo's transactional endpoint (v3/smtp/email), not the
 * v3/emailCampaigns one CJS Daily uses. Every message here carries that
 * recipient's own link, so there is no campaign to create - and the
 * transactional route gives per-message IDs and bounce webhooks, which is the
 * main thing it buys over Perch's SMTP.
 */
class CJS_Advert_Checks_Mailer
{
    const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    /* How many messages one cron pass sends. 25 every five minutes clears the
       largest campaign in under half an hour. */
    const BATCH = 25;

    const MAX_ATTEMPTS = 3;

    /*
     * A send queued while the test redirect is on is stored under a prefixed
     * stage - test:initial rather than initial.
     *
     * Without this, testing a campaign would make it unsendable for real: the
     * one_per_stage unique key would already hold a row for 'initial', so
     * once the redirect came off, queueing the genuine first email would
     * collide and be skipped. And the campaign could not be deleted and
     * rebuilt either, because can_delete() refuses a campaign that has sent
     * anything. Keeping the two kinds of send in separate slots means a
     * campaign can be tested and then sent properly.
     */
    const TEST_PREFIX = 'test:';

    public static function is_test_stage($stage)
    {
        return strpos((string) $stage, self::TEST_PREFIX) === 0;
    }

    public static function base_stage($stage)
    {
        return self::is_test_stage($stage)
                    ? substr((string) $stage, strlen(self::TEST_PREFIX))
                    : (string) $stage;
    }

    /* ---------------------------------------------------------------- queue */

    /*
     * Queue one stage for everyone it applies to. 'initial' goes to every
     * included recipient; 'reminder' and 'followup' go to non-responders only,
     * which is the thing the CSV exports could never do.
     *
     * Returns [queued, skipped]. The unique key on (campaign, recipient,
     * stage) is what makes a second click harmless: the insert fails and the
     * recipient is counted as skipped.
     */
    public static function queue_stage($campaignID, $stage)
    {
        $DB       = PerchDB::fetch();
        $campaign = CJS_Advert_Checks::campaign($campaignID);

        if (!is_array($campaign)) return [0, 0];

        $recipients = $stage === 'initial'
                        ? CJS_Advert_Checks_Campaign::recipients($campaignID)
                        : CJS_Advert_Checks_Campaign::non_responders($campaignID);

        /* Queued under a test stage while the redirect is on, so a later real
           send is not blocked by these rows. */
        $stored_stage = CJS_Advert_Checks::redirect_to() ? self::TEST_PREFIX.$stage : $stage;

        $queued = 0;
        $skipped = 0;

        foreach ($recipients as $recipient) {

            if ($recipient['excludedReason'] !== '') { $skipped++; continue; }

            /*
             * The insert is allowed to fail: one_per_stage collides when this
             * recipient already has this stage queued or sent, which is how a
             * second click, an overlapping cron run or a rebuild stays
             * harmless.
             *
             * Perch's execute() catches the PDO exception itself and returns
             * false, so this has to be a return-value check - a try/catch here
             * never fires and would count every collision as a fresh send.
             */
            $id = $DB->insert(CJS_Advert_Checks::table('sends'), [
                'campaignID'   => (int) $campaignID,
                'recipientID'  => (int) $recipient['recipientID'],
                'sendStage'    => $stored_stage,
                'sendTo'       => $recipient['recipientEmail'],
                'sendStatus'   => 'queued',
                'sendQueuedAt' => date('Y-m-d H:i:s'),
            ]);

            if ($id) $queued++;
            else     $skipped++;
        }

        return [$queued, $skipped];
    }

    /*
     * The most recent thing that went wrong for this campaign, for the screen
     * to show. Without it, a queue that is failing every attempt looks
     * identical to one cron has simply not reached yet.
     */
    public static function last_error($campaignID)
    {
        $DB = PerchDB::fetch();

        $row = $DB->get_row('SELECT sendError, sendTo, sendAttempts, sendStatus
                               FROM '.CJS_Advert_Checks::table('sends').'
                              WHERE campaignID = '.(int) $campaignID.'
                                AND sendError <> ""
                           ORDER BY sendID DESC LIMIT 1');

        return is_array($row) ? $row : false;
    }

    /*
     * How many of this campaign's queued messages have never been attempted.
     * All of them untouched means nothing is draining the queue - which is a
     * different problem from sending that is failing.
     */
    public static function untried($campaignID)
    {
        $DB = PerchDB::fetch();

        $row = $DB->get_row('SELECT COUNT(*) AS n FROM '.CJS_Advert_Checks::table('sends').'
                              WHERE campaignID = '.(int) $campaignID.'
                                AND sendStatus = "queued" AND sendAttempts = 0');

        return is_array($row) ? (int) $row['n'] : 0;
    }

    public static function queue_depth($campaignID = false)
    {
        $DB  = PerchDB::fetch();
        $sql = 'SELECT COUNT(*) AS n FROM '.CJS_Advert_Checks::table('sends').'
                 WHERE sendStatus IN ("queued", "sending")';

        if ($campaignID !== false) $sql .= ' AND campaignID = '.(int) $campaignID;

        $row = $DB->get_row($sql);

        return is_array($row) ? (int) $row['n'] : 0;
    }

    public static function sends($campaignID, $limit = 200)
    {
        $DB = PerchDB::fetch();

        return (array) $DB->get_rows('SELECT s.*, r.recipientName, r.organisationName
                                        FROM '.CJS_Advert_Checks::table('sends').' s
                                   LEFT JOIN '.CJS_Advert_Checks::table('recipients').' r
                                          ON r.recipientID = s.recipientID
                                       WHERE s.campaignID = '.(int) $campaignID.'
                                    ORDER BY s.sendID DESC
                                       LIMIT '.(int) $limit);
    }

    /* ----------------------------------------------------------------- drain */

    /*
     * Claim a batch, then send it.
     *
     * The claim is a conditional UPDATE before anything is sent, so two
     * overlapping cron runs cannot both take the same row - which is the one
     * failure here that would email somebody twice.
     */
    public static function drain($limit = false)
    {
        $DB    = PerchDB::fetch();
        $limit = $limit ? (int) $limit : self::BATCH;
        $token = CJS_Advert_Checks::generate_token();

        /* Mark this run's batch with a claim of its own, so the rows can be
           read back without a second race. */
        $DB->execute('UPDATE '.CJS_Advert_Checks::table('sends').'
                         SET sendStatus = "sending",
                             sendClaim = '.$DB->pdb($token).',
                             sendAttempts = sendAttempts + 1
                       WHERE sendStatus = "queued"
                         AND sendAttempts < '.self::MAX_ATTEMPTS.'
                    ORDER BY sendID ASC
                       LIMIT '.$limit);

        $rows = (array) $DB->get_rows('SELECT * FROM '.CJS_Advert_Checks::table('sends').'
                                        WHERE sendStatus = "sending"
                                          AND sendClaim = '.$DB->pdb($token).'
                                     ORDER BY sendID ASC');

        $sent = 0;
        $failed = 0;

        foreach ($rows as $row) {
            if (self::send_one($row)) $sent++;
            else                      $failed++;
        }

        /* Anything that ran out of attempts, retired so it stops being picked
           up and shows on the admin screen as needing a person. */
        $DB->execute('UPDATE '.CJS_Advert_Checks::table('sends').'
                         SET sendStatus = "failed"
                       WHERE sendStatus = "queued"
                         AND sendAttempts >= '.self::MAX_ATTEMPTS);

        return ['sent' => $sent, 'failed' => $failed, 'claimed' => count($rows)];
    }

    private static function send_one($send)
    {
        $DB = PerchDB::fetch();

        $campaign  = CJS_Advert_Checks::campaign($send['campaignID']);
        $recipient = $DB->get_row('SELECT * FROM '.CJS_Advert_Checks::table('recipients').'
                                    WHERE recipientID = '.(int) $send['recipientID'].' LIMIT 1');

        if (!is_array($campaign) || !is_array($recipient)) {
            return self::fail($send, 'campaign or recipient missing');
        }

        $stage   = self::base_stage($send['sendStage']);
        $is_test = self::is_test_stage($send['sendStage']);

        $template = CJS_Advert_Checks_Templates::get($campaign['campaignDirectory'], $stage);

        if (!is_array($template)) {
            return self::fail($send, 'no template for '.$campaign['campaignDirectory'].'/'.$stage);
        }

        $link    = self::link($campaign, $recipient);
        $html    = CJS_Advert_Checks_Templates::render($template['templateBody'], $campaign, $recipient, $link);
        $subject = CJS_Advert_Checks_Templates::render($template['templateSubject'], $campaign, $recipient, $link);
        $text    = CJS_Advert_Checks_Templates::to_text($html, $link);

        /*
         * The test redirect. The intended address stays in sendTo so the
         * audit trail is truthful about who this message was FOR; where it
         * actually went is recorded separately.
         */
        $redirect = CJS_Advert_Checks::redirect_to();

        /*
         * A row queued as a test must never go to the advertiser, even if the
         * redirect was removed from config between queueing and cron running.
         * Without an address to send it to there is nothing safe to do, so it
         * fails and says why.
         */
        if ($is_test && !$redirect) {
            return self::fail($send, 'queued as a test send, but CJS_ADVERT_CHECKS_REDIRECT_TO is no longer '
                                    .'set - refusing to send it to the advertiser. Delete these queued rows '
                                    .'or restore the setting.');
        }

        $to = $redirect ? $redirect : $recipient['recipientEmail'];

        if ($redirect) {
            /* Both the subject and the body say so. A redirected message that
               looks exactly like a real one is how somebody ends up forwarding
               it to an advertiser, or concluding the campaign went out. */
            $subject = '[TEST → '.$recipient['recipientEmail'].'] '.$subject;
            $html    = self::test_banner($recipient, $campaign).$html;
            $text    = "*** TEST — this would have gone to ".$recipient['recipientEmail']." ***\n\n".$text;
        }

        $result = self::post([
            'sender'      => [
                'name'  => $campaign['fromName'] !== '' ? $campaign['fromName'] : 'Countryside Jobs Service',
                'email' => $campaign['fromEmail'],
            ],
            'to'          => [[
                'email' => $to,
                'name'  => $recipient['recipientName'] !== '' ? $recipient['recipientName'] : $to,
            ]],
            'replyTo'     => ['email' => CJS_Advert_Checks::amendment_recipient($campaign)],
            'subject'     => strip_tags($subject),
            'htmlContent' => self::wrap($html),
            'textContent' => $text,
            /* The tags are how a campaign is found in Brevo's own logs when
               somebody says they never got it. */
            'tags'        => array_filter(['advert-checks', 'campaign-'.(int) $campaign['campaignID'],
                                           $send['sendStage'], $redirect ? 'test-redirect' : '']),
        ]);

        if (!$result['ok']) return self::fail($send, $result['error']);

        $DB->update(CJS_Advert_Checks::table('sends'), [
            'sendStatus'       => 'sent',
            'sendSentAt'       => date('Y-m-d H:i:s'),
            'sendError'        => '',
            'sendClaim'        => '',
            'sendRedirectedTo' => $redirect ? $redirect : '',
            'brevoMessageID'   => (string) $result['messageId'],
        ], 'sendID', (int) $send['sendID']);

        /* A test send does not mark the advertiser as having been written to,
           because they have not been. */
        $column = ['initial' => 'sentInitial', 'reminder' => 'sentReminder', 'followup' => 'sentFollowup'];

        if (!$is_test && isset($column[$stage])) {
            $DB->update(CJS_Advert_Checks::table('recipients'),
                        [$column[$stage] => date('Y-m-d H:i:s')],
                        'recipientID', (int) $send['recipientID']);
        }

        return true;
    }

    private static function fail($send, $error)
    {
        $DB = PerchDB::fetch();

        /* Back to the queue while attempts remain; drain() retires it once
           they are used up. */
        $status = $send['sendAttempts'] >= self::MAX_ATTEMPTS ? 'failed' : 'queued';

        $DB->update(CJS_Advert_Checks::table('sends'), [
            'sendStatus' => $status,
            'sendClaim'  => '',
            'sendError'  => substr((string) $error, 0, 2000),
        ], 'sendID', (int) $send['sendID']);

        CJS_Advert_Checks::log('send '.$send['sendID'].' failed (attempt '.$send['sendAttempts'].'): '.$error);

        return false;
    }

    private static function post($payload)
    {
        if (!defined('CJS_BREVO_API_KEY') || CJS_BREVO_API_KEY === '') {
            return ['ok' => false, 'error' => 'CJS_BREVO_API_KEY is not defined in perch/config', 'messageId' => ''];
        }

        if (trim((string) $payload['sender']['email']) === '') {
            return ['ok' => false, 'error' => 'campaign has no from address', 'messageId' => ''];
        }

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL            => self::ENDPOINT,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING       => '',
            CURLOPT_MAXREDIRS      => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'api-key: '.CJS_BREVO_API_KEY,
                'content-type: application/json',
            ],
        ]);

        $response = curl_exec($curl);
        $status   = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $err      = curl_error($curl);

        curl_close($curl);

        if ($err !== '') return ['ok' => false, 'error' => 'curl: '.$err, 'messageId' => ''];

        if ($status < 200 || $status > 299) {
            return ['ok' => false, 'error' => 'HTTP '.$status.': '.substr((string) $response, 0, 500), 'messageId' => ''];
        }

        $body = json_decode((string) $response, true);

        return [
            'ok'        => true,
            'error'     => '',
            'messageId' => isset($body['messageId']) ? $body['messageId'] : '',
        ];
    }

    /*
     * The check page URL. Absolute, because it goes in an email, and taken
     * from a constant rather than HTTP_HOST because the link is built at send
     * time - inside cron, where there is no request to read a host from.
     *
     * Define CJS_ADVERT_CHECKS_SITE in perch/config/config.local.php to point
     * a development copy at itself; without it, links go to the live site,
     * which is what production wants and what a dev box emphatically does not.
     */
    const SITE = 'https://www.countryside-jobs.com';

    public static function site()
    {
        if (defined('CJS_ADVERT_CHECKS_SITE') && CJS_ADVERT_CHECKS_SITE !== '') {
            return rtrim(CJS_ADVERT_CHECKS_SITE, '/');
        }

        return self::SITE;
    }

    public static function link($campaign, $recipient)
    {
        $path = $campaign['campaignDirectory'] === 'volunteers'
                    ? '/volunteers/advert-check/'
                    : '/training/advert-check/';

        return self::site().$path.$recipient['recipientToken'];
    }

    /*
     * The band across the top of a redirected message. Inline styles, because
     * an email client will not load a stylesheet, and loud enough that nobody
     * mistakes a test for the real thing or forwards one to an advertiser.
     */
    private static function test_banner($recipient, $campaign)
    {
        return '<div style="margin:0 0 18px 0;padding:12px 14px;background:#fff3cd;'
             . 'border:2px solid #c84043;border-radius:3px;'
             . 'font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.45;color:#5a3d00;">'
             . '<strong style="color:#c84043;">CJS TEST &mdash; not sent to the advertiser</strong><br />'
             . 'This would have gone to <strong>'
             . htmlspecialchars($recipient['recipientEmail'], ENT_QUOTES, 'UTF-8').'</strong>'
             . ($recipient['organisationName'] !== ''
                   ? ' at '.htmlspecialchars($recipient['organisationName'], ENT_QUOTES, 'UTF-8')
                   : '')
             . '.<br />Campaign: '.htmlspecialchars($campaign['campaignLabel'], ENT_QUOTES, 'UTF-8').'. '
             . 'The links below are live and will confirm that advertiser&rsquo;s real adverts, so treat '
             . 'them with care.'
             . '</div>';
    }

    /*
     * A minimal HTML shell. The body comes from the editable template, so this
     * only has to carry the doctype and enough styling that it does not look
     * broken in Outlook.
     */
    private static function wrap($html)
    {
        return '<!doctype html><html><head><meta charset="utf-8" />'
             . '<meta name="viewport" content="width=device-width, initial-scale=1" /></head>'
             . '<body style="margin:0;padding:16px;background:#ffffff;'
             . 'font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#222222;">'
             . '<div style="max-width:600px;margin:0 auto;">'
             . $html
             . '</div></body></html>';
    }

    /*
     * A one-off plain message to CJS themselves - the change request an
     * advertiser types on the check page. Same route as everything else so
     * there is one place to look when mail stops arriving, and so it does not
     * need a Perch email template of its own.
     *
     * Returns true or false; the caller has already recorded the content
     * against the campaign item, so a failure here loses the nudge and never
     * the request.
     */
    public static function notify($from, $to, $reply_to, $subject, $text)
    {
        /* Redirected too. A change request landing in Amy's inbox from a
           campaign nobody outside CJS has seen would be confusing, and during
           a trial everything about the app should arrive in one place. */
        $redirect = CJS_Advert_Checks::redirect_to();

        if ($redirect) {
            $subject = '[TEST → '.$to.'] '.$subject;
            $text    = "*** TEST - this would have gone to ".$to." ***\n\n".$text;
            $to      = $redirect;
        }

        $result = self::post([
            'sender'      => ['name' => 'CJS Advert Checks', 'email' => $from],
            'to'          => [['email' => $to]],
            'replyTo'     => ['email' => $reply_to !== '' ? $reply_to : $to],
            'subject'     => $subject,
            'textContent' => $text,
            'tags'        => array_filter(['advert-checks', 'amendment', $redirect ? 'test-redirect' : '']),
        ]);

        if (!$result['ok']) {
            CJS_Advert_Checks::log('notify to '.$to.' failed: '.$result['error']);
            return false;
        }

        return true;
    }

    /* --------------------------------------------------------------- bounces */

    /*
     * A hard bounce stops the later stages for that address and puts them on
     * the exceptions screen, where somebody can chase by phone. A soft bounce
     * is left alone - the address is probably fine and the next stage is weeks
     * away.
     */
    public static function record_bounce($email, $hard = true)
    {
        $DB    = PerchDB::fetch();
        $email = CJS_Advert_Checks::normalise_email($email);

        if ($email === '') return 0;

        $DB->execute('UPDATE '.CJS_Advert_Checks::table('sends').'
                         SET sendStatus = "bounced"
                       WHERE sendTo = '.$DB->pdb($email).'
                         AND sendStatus = "sent"
                         AND sendSentAt > DATE_SUB(NOW(), INTERVAL 7 DAY)');

        if (!$hard) return 0;

        $DB->execute('UPDATE '.CJS_Advert_Checks::table('recipients').' r
                        JOIN '.CJS_Advert_Checks::table('campaigns').' c ON c.campaignID = r.campaignID
                         SET r.excludedReason = "bounced"
                       WHERE r.recipientEmail = '.$DB->pdb($email).'
                         AND r.excludedReason = ""
                         AND c.campaignStatus = "open"');

        CJS_Advert_Checks::log('hard bounce recorded for '.$email);

        return 1;
    }
}

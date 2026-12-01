<?php

/*
 * Drains the send queue. Called by server cron, every five minutes:
 *
 *   /perch/addons/apps/cjs_advert_checks/cron.php?secret=SECRET
 *
 * SECRET is PERCH_SCHEDULE_SECRET from perch/config (or PERCH_LICENSE_KEY if
 * that is not set on this server). Without it the page 404s, the same way
 * cjs_form_ack's check.php does.
 *
 * Sending happens here rather than in the admin because a Perch screen runs
 * in one PHP process, and because a queue drained in batches is the one shape
 * that survives a timeout, a Brevo hiccup or somebody closing the tab: a
 * message not sent this run is still queued for the next.
 */

    /*
     * perch/runtime.php, not core/inc/api.php.
     *
     * api.php is the ADMIN bootstrap: it pulls in core/inc/auth.php, which
     * redirects anyone who is not a logged-in Perch user to the login page.
     * A script called by cron has no session, so including api.php here meant
     * a 302 to /perch/ and a queue that never drained - found by running this
     * against the dev site. The front-end runtime gives the database, the
     * config constants and the app classes without demanding a login.
     *
     * The secret below is what guards it instead.
     */
    $runtime = dirname(__DIR__, 3).'/runtime.php';

    if (!file_exists($runtime)) {
        http_response_code(500);
        echo 'Cannot find perch/runtime.php relative to '.__DIR__;
        exit;
    }

    include($runtime);

    $expected = defined('PERCH_SCHEDULE_SECRET') && PERCH_SCHEDULE_SECRET !== ''
                    ? PERCH_SCHEDULE_SECRET
                    : (defined('PERCH_LICENSE_KEY') ? PERCH_LICENSE_KEY : '');

    $given = isset($_GET['secret']) ? (string) $_GET['secret'] : '';

    if ($expected === '' || !hash_equals((string) $expected, $given)) {
        http_response_code(404);
        echo 'Not found';
        exit;
    }

    include(__DIR__.'/CJS_Advert_Checks.class.php');
    include(__DIR__.'/CJS_Advert_Checks.Sections.class.php');
    include(__DIR__.'/CJS_Advert_Checks.Campaign.class.php');
    include(__DIR__.'/CJS_Advert_Checks.Templates.class.php');
    include(__DIR__.'/CJS_Advert_Checks.Mailer.class.php');

    CJS_Advert_Checks::install();

    header('Content-Type: text/plain; charset=utf-8');

    /* Recorded before any work, and on every run including the idle ones, so
       the admin can always answer "is cron actually firing?". */
    CJS_Advert_Checks::note_cron_run();

    $before = CJS_Advert_Checks_Mailer::queue_depth();

    if (!$before) {
        echo "Queue empty, nothing to do. (Run recorded.)\n";
        exit;
    }

    $result = CJS_Advert_Checks_Mailer::drain();
    $after  = CJS_Advert_Checks_Mailer::queue_depth();

    $line = sprintf('cron: claimed %d, sent %d, failed %d. Queue %d -> %d.',
                    $result['claimed'], $result['sent'], $result['failed'], $before, $after);

    CJS_Advert_Checks::log($line);

    echo $line."\n";

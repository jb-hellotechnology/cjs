<?php

/*
 * Drains the send queue. Run it every five minutes, either way round:
 *
 *   php /path/to/perch/addons/apps/cjs_advert_checks/cron.php secret=SECRET
 *   curl -s "https://host/perch/addons/apps/cjs_advert_checks/cron.php?secret=SECRET"
 *
 * On the command line the secret is an ARGUMENT. Appending ?secret=... to the
 * filename does not work there - PHP reads the whole string as a filename and
 * says "Could not open input file", so the cron runs nothing at all and says
 * nothing about it. That is a quiet way to lose a fortnight.
 *
 * SECRET is PERCH_SCHEDULE_SECRET from perch/config (or PERCH_LICENSE_KEY if
 * that is not set). Without it this 404s over HTTP, and prints usage on the
 * command line.
 *
 * Sending happens here rather than in the admin because a Perch screen runs
 * in one PHP process, and because a queue drained in batches is the one shape
 * that survives a timeout, a Brevo hiccup or somebody closing the tab: a
 * message not sent this run is still queued for the next.
 */

    include(__DIR__.'/_bootstrap.php');

    if (PHP_SAPI !== 'cli') header('Content-Type: text/plain; charset=utf-8');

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

    /* Non-zero when nothing got through, so a hosting panel that reports cron
       failures actually reports this one. */
    if ($result['claimed'] > 0 && $result['sent'] === 0) exit(1);

<?php

/*
 * Diagnostics, in the style of cjs_form_ack's check.php.
 *
 *   /perch/addons/apps/cjs_advert_checks/check.php?secret=SECRET
 *
 * Reports, for THIS server: whether the app is registered, whether the tables
 * exist, whether the Brevo key is present, what each section's selection
 * actually returns right now, and the last lines from the error log.
 *
 * Add &send=you@example.com to send one real test message through Brevo -
 * the only way to tell a wiring problem from a delivery problem, and the
 * thing to run before the first campaign rather than after it.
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

    header('Content-Type: text/plain; charset=utf-8');

    $DB = PerchDB::fetch();

    function line($label, $ok, $detail = '')
    {
        printf("%-4s %-34s %s\n", $ok ? '[ok]' : '[!!]', $label, $detail);
    }

    echo "cjs_advert_checks - diagnostics\n";
    echo str_repeat('=', 72)."\n\n";

    /* --- registration ---------------------------------------------------- */

    $apps = [];

    if (file_exists(PERCH_PATH.'/config/apps.php')) {
        include(PERCH_PATH.'/config/apps.php');
        $apps = isset($apps_list) ? $apps_list : [];
    }

    line('registered in config/apps.php', in_array('cjs_advert_checks', $apps),
         in_array('cjs_advert_checks', $apps)
            ? ''
            : "add 'cjs_advert_checks' to \$apps_list - perch/config is not in the repository");

    /* --- tables ---------------------------------------------------------- */

    CJS_Advert_Checks::install();

    foreach (['campaigns', 'recipients', 'items', 'templates', 'sends'] as $name) {
        $table = CJS_Advert_Checks::table($name);
        $row   = $DB->get_row('SELECT COUNT(*) AS n FROM '.$table);

        line('table '.$name, is_array($row), is_array($row) ? (int) $row['n'].' rows' : 'missing');
    }

    /* --- copy ------------------------------------------------------------ */

    $templates = CJS_Advert_Checks_Templates::all();

    line('email copy seeded', count($templates) >= 8, count($templates).' stored');

    /* --- sending --------------------------------------------------------- */

    line('CJS_BREVO_API_KEY defined', defined('CJS_BREVO_API_KEY') && CJS_BREVO_API_KEY !== '',
         defined('CJS_BREVO_API_KEY') && CJS_BREVO_API_KEY !== ''
            ? 'present'
            : 'add it to perch/config/config.local.php');

    line('curl available', function_exists('curl_init'));

    /* Reported here because this is the page somebody runs before a real
       campaign, and it is the setting most worth noticing. */
    $redirect = CJS_Advert_Checks::redirect_to();

    if ($redirect) {
        echo "\n";
        line('TEST REDIRECT IS ON', false, 'every message goes to '.$redirect.', NOT to advertisers');
        echo "     Remove CJS_ADVERT_CHECKS_REDIRECT_TO from perch/config before a real campaign.\n";
        echo "     Sends queued while it is on are stored as 'test:<stage>', so turning it off and\n";
        echo "     queueing again sends the genuine emails rather than being skipped as duplicates.\n";
    } else {
        line('test redirect', true, 'off - messages go to the advertisers');
    }

    echo "\n";
    line('queue depth', true, CJS_Advert_Checks_Mailer::queue_depth().' waiting to send');

    /* The first question when mail does not arrive. */
    $cron = CJS_Advert_Checks::cron_health();

    if ($cron['state'] === 'never') {
        line('cron has run', false, 'never - nothing has called cron.php on this server');
        echo "     The queue is only drained by cron. Check the scheduled task: its URL and its secret.\n";
    } elseif ($cron['state'] === 'stale') {
        line('cron has run', false, $cron['minutes'].' minutes ago ('.$cron['when'].') - expected every 5');
    } else {
        line('cron has run', true, $cron['minutes'].' minutes ago ('.$cron['when'].')');
    }

    /* --- what each section would select ---------------------------------- */

    echo "\nSections, as they stand today\n";
    echo str_repeat('-', 72)."\n";
    printf("%-18s %10s %10s %10s\n", 'section', 'published', 'dated', 'no email');

    foreach (CJS_Advert_Checks_Sections::all() as $key => $section) {

        $where = [CJS_Advert_Checks_Sections::status_sql($section)];

        if ($section['extra_filter'])  $where[] = $section['extra_filter'];
        if ($section['paid_filter'])   $where[] = $section['paid_filter'];

        $sql = 'SELECT COUNT(*) AS published,
                       SUM(checkDate NOT IN ("0000-00-00", "")) AS dated,
                       SUM(TRIM(COALESCE(contactEmail, "")) = "") AS noemail
                  FROM '.$section['table'].'
                 WHERE '.implode(' AND ', $where);

        try {
            $row = $DB->get_row($sql);

            printf("%-18s %10d %10d %10d\n", $key,
                   (int) $row['published'], (int) $row['dated'], (int) $row['noemail']);
        } catch (Exception $e) {
            printf("%-18s  query failed: %s\n", $key, $e->getMessage());
        }
    }

    echo "\n'dated' is how many could ever be picked up by a campaign - an advert with no check\n";
    echo "date is invisible to one. 'no email' fall back to the organisation's address.\n";

    /* --- a real send ----------------------------------------------------- */

    if (isset($_GET['send'])) {

        $to   = CJS_Advert_Checks::normalise_email($_GET['send']);
        $from = isset($_GET['from']) ? (string) $_GET['from'] : 'training@countryside-jobs.com';

        echo "\nTest send\n".str_repeat('-', 72)."\n";

        if ($to === '') {

            echo "That is not a valid address.\n";

        } else {

            $ok = CJS_Advert_Checks_Mailer::notify($from, $to, $from,
                      'CJS advert checks: test message',
                      "This is a test from the advert checks app.\n\n"
                     ."If it arrived, Brevo is reachable and the From domain is accepted.\n"
                     ."Check the headers for dkim=pass with d=countryside-jobs.com - without that,\n"
                     ."DMARC p=quarantine on that domain will send real check emails to junk.\n");

            line('sent via Brevo', $ok, $ok ? 'to '.$to.' from '.$from : 'see the log below');
        }
    }

    /* --- the log --------------------------------------------------------- */

    echo "\nRecent log lines\n".str_repeat('-', 72)."\n";

    $log = ini_get('error_log');

    if ($log && is_readable($log)) {
        $lines = [];

        foreach (array_reverse(file($log)) as $entry) {
            if (strpos($entry, '[cjs_advert_checks]') !== false) {
                $lines[] = rtrim($entry);
                if (count($lines) >= 25) break;
            }
        }

        echo $lines ? implode("\n", array_reverse($lines))."\n"
                    : "Nothing yet. Silence here means nothing has been attempted,\n"
                     ."which is a different problem from something that failed.\n";
    } else {
        echo "Cannot read the PHP error log (".($log ? $log : 'not set').").\n";
    }

<?php

/*
 * Shared entry for the three scripts that run outside the Perch admin:
 * cron.php, bounce.php and check.php.
 *
 * It exists because those scripts have to work two ways, and the differences
 * are easy to get wrong:
 *
 *   php .../cron.php secret=SECRET                 (command line, from a
 *                                                   hosting panel's cron)
 *   curl ".../cron.php?secret=SECRET"              (fetched over HTTP)
 *
 * The command-line form is the one that bites. `php cron.php?secret=xxx`
 * does NOT work: PHP treats the whole string, query and all, as a filename
 * and reports "Could not open input file", so the script never runs at all
 * and the cron silently does nothing for ever. The secret has to be a real
 * argument. And $_GET does not exist on the command line, so a script that
 * only reads $_GET would 404 against itself even with the right path.
 */

/*
 * perch/config/config.php switches on $_SERVER['SERVER_NAME'], which the CLI
 * does not set - that is an undefined-key warning and an arbitrary config
 * branch. Give the runtime enough to boot cleanly either way.
 */
if (!isset($_SERVER['SERVER_NAME']))    $_SERVER['SERVER_NAME']    = php_uname('n');
if (!isset($_SERVER['HTTP_HOST']))      $_SERVER['HTTP_HOST']      = $_SERVER['SERVER_NAME'];
if (!isset($_SERVER['REQUEST_URI']))    $_SERVER['REQUEST_URI']    = '/';
if (!isset($_SERVER['REQUEST_METHOD'])) $_SERVER['REQUEST_METHOD'] = 'GET';

$cjs_ac_cli = (PHP_SAPI === 'cli');

$cjs_ac_runtime = dirname(__DIR__, 3).'/runtime.php';

if (!file_exists($cjs_ac_runtime)) {
    if ($cjs_ac_cli) {
        fwrite(STDERR, "Cannot find perch/runtime.php relative to ".__DIR__."\n");
        exit(1);
    }

    http_response_code(500);
    echo 'Cannot find perch/runtime.php relative to '.__DIR__;
    exit;
}

include($cjs_ac_runtime);

include_once(__DIR__.'/CJS_Advert_Checks.class.php');
include_once(__DIR__.'/CJS_Advert_Checks.Sections.class.php');
include_once(__DIR__.'/CJS_Advert_Checks.Campaign.class.php');
include_once(__DIR__.'/CJS_Advert_Checks.Templates.class.php');
include_once(__DIR__.'/CJS_Advert_Checks.Mailer.class.php');

/*
 * The secret, from wherever this was called. Over HTTP it is ?secret=; on the
 * command line it is an argument, accepted in whichever shape somebody
 * reaches for first.
 */
function cjs_ac_given_secret()
{
    if (isset($_GET['secret']) && $_GET['secret'] !== '') return (string) $_GET['secret'];

    if (PHP_SAPI !== 'cli' || !isset($GLOBALS['argv'])) return '';

    foreach (array_slice($GLOBALS['argv'], 1) as $arg) {

        foreach (['--secret=', 'secret=', '?secret='] as $prefix) {
            if (strpos($arg, $prefix) === 0) return substr($arg, strlen($prefix));
        }

        /* A bare argument: php cron.php SECRET */
        if ($arg !== '' && $arg[0] !== '-') return $arg;
    }

    return '';
}

$cjs_ac_expected = defined('PERCH_SCHEDULE_SECRET') && PERCH_SCHEDULE_SECRET !== ''
                        ? PERCH_SCHEDULE_SECRET
                        : (defined('PERCH_LICENSE_KEY') ? PERCH_LICENSE_KEY : '');

$cjs_ac_given = cjs_ac_given_secret();

if ($cjs_ac_expected === '' || !hash_equals((string) $cjs_ac_expected, (string) $cjs_ac_given)) {

    /*
     * Over HTTP this is a 404 and says nothing, because it is a public URL.
     * On the command line it is somebody setting up a cron entry who needs to
     * know what is wrong, so it says.
     */
    if ($cjs_ac_cli) {
        fwrite(STDERR,
            "The secret is missing or wrong, so this did nothing.\n\n"
           ."Usage:\n"
           ."  ".PHP_BINARY." ".$_SERVER['SCRIPT_NAME']." secret=YOUR_SECRET\n\n"
           ."The secret is PERCH_SCHEDULE_SECRET from perch/config (or\n"
           ."PERCH_LICENSE_KEY if that is not set).\n\n"
           ."Note: appending ?secret=... to the filename does NOT work on the command\n"
           ."line. PHP reads the whole thing as a filename and reports \"Could not open\n"
           ."input file\". Pass it as an argument, as above.\n");

        exit(2);
    }

    http_response_code(404);
    echo 'Not found';
    exit;
}

CJS_Advert_Checks::install();

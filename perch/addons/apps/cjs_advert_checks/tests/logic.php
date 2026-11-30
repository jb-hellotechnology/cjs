<?php
/*
 * Exercises the parts of cjs_advert_checks that do not need Perch or a
 * database: the two data quirks, the URL builder, the placeholder rendering
 * and the date arithmetic behind "another year online".
 */


if (php_sapi_name() !== 'cli') { http_response_code(404); echo 'Not found'; exit; }

define('PERCH_DB_PREFIX', 'perch3_');

/* Minimal stubs for the Perch bits these classes touch. */
class PerchDBStub
{
    public function pdb($v) { return "'".addslashes($v)."'"; }
}

class PerchDB
{
    public static function fetch() { static $d; if (!$d) $d = new PerchDBStub; return $d; }
}

class PerchUtil
{
    public static function json_safe_decode($s, $a = true) { return json_decode($s, $a); }
    public static function count($a) { return is_array($a) ? count($a) : 0; }
}

$app = dirname(__DIR__);

require $app.'/CJS_Advert_Checks.class.php';
require $app.'/CJS_Advert_Checks.Sections.class.php';
require $app.'/CJS_Advert_Checks.Templates.class.php';
require $app.'/CJS_Advert_Checks.Mailer.class.php';

$pass = 0;
$fail = 0;

function is_same($label, $got, $want)
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        printf("  ok   %s\n", $label);
    } else {
        $fail++;
        printf("  FAIL %s\n         got  %s\n         want %s\n",
               $label, var_export($got, true), var_export($want, true));
    }
}

echo "doNotContact, both spellings\n";
/* Training stores 1/0/''; volunteers store No/0/Ye - 'Ye' being a truncated
   'Yes'. A miss here emails somebody who asked not to be emailed. */
foreach (['1', 'Yes', 'yes', 'Ye', 'y', 'YE', ' 1 ', 'true'] as $v) {
    is_same("suppressed: ".var_export($v, true), CJS_Advert_Checks::is_do_not_contact($v), true);
}
foreach (['0', '', 'No', 'no', null, 'maybe'] as $v) {
    is_same("contactable: ".var_export($v, true), CJS_Advert_Checks::is_do_not_contact($v), false);
}

echo "\nemail normalising (the recipient unique key depends on it)\n";
is_same('trims and lowercases', CJS_Advert_Checks::normalise_email('  Jo@Example.COM '), 'jo@example.com');
is_same('rejects rubbish',      CJS_Advert_Checks::normalise_email('not an address'),     '');
is_same('rejects empty',        CJS_Advert_Checks::normalise_email(''),                   '');
is_same('rejects null',         CJS_Advert_Checks::normalise_email(null),                 '');

echo "\nempty dates\n";
foreach (['0000-00-00', '', null] as $v) {
    is_same('empty: '.var_export($v, true), CJS_Advert_Checks::is_empty_date($v), true);
}
is_same('real date', CJS_Advert_Checks::is_empty_date('2026-11-25'), false);

echo "\nsections registry\n";
$all = CJS_Advert_Checks_Sections::all();
is_same('seven sections', count($all), 7);

is_same('workdays accepts full-word status',
        CJS_Advert_Checks_Sections::status_sql($all['workdays']),
        'advertStatus IN (\'Published\', \'pub\')');

is_same('long courses use the short code',
        CJS_Advert_Checks_Sections::status_sql($all['long_courses']),
        'advertStatus IN (\'pub\')');

is_same('vol_orgs have no paid filter', $all['vol_orgs']['paid_filter'], false);
is_same('surveys exclude only explicit 0', $all['surveys']['paid_filter'], 'freeAd <> "0"');
is_same('workdays have no displayUntil', $all['workdays']['has_display_until'], false);
is_same('vol_orgs offer four types, not five', array_keys($all['vol_orgs']['types']),
        ['cVolOpps', 'cWorkDays', 'cVolPlace', 'cSurveys']);

echo "\nlive URLs\n";
is_same('long course uses its category and anchor',
        CJS_Advert_Checks_Sections::live_url($all['long_courses'],
            ['longID' => 42, 'categoryOne' => 'ecology']),
        '/training/long-courses/ecology#lc_42');

is_same('short course anchor',
        CJS_Advert_Checks_Sections::live_url($all['short_courses'],
            ['shortID' => 7, 'categoryOne' => 'birds']),
        '/training/short-courses/birds#course_7');

is_same('provider has its own page',
        CJS_Advert_Checks_Sections::live_url($all['providers'], ['providerID' => 9]),
        '/training/centres-and-providers/all-adverts/9');


/* Verified against the running dev site: the bare path is a landing page of
   region links, and the listing with the anchor is one level down. */
is_same('vol org uses a region slug',
        CJS_Advert_Checks_Sections::live_url($all['vol_orgs'],
            ['vorganisationID' => 113, 'region' => 'Scotland']),
        '/volunteers/volunteering-organisations/scotland#vo_113');

is_same('two-word region slugged',
        CJS_Advert_Checks_Sections::live_url($all['vol_orgs'],
            ['vorganisationID' => 7, 'region' => 'South West']),
        '/volunteers/volunteering-organisations/south-west#vo_7');

is_same('no region gives no link',
        CJS_Advert_Checks_Sections::live_url($all['vol_orgs'],
            ['vorganisationID' => 7, 'region' => '']),
        false);

is_same('surveys live under citizen-science',
        CJS_Advert_Checks_Sections::live_url($all['surveys'], ['surveyID' => 45827]),
        '/volunteers/citizen-science#S45827');

/* Work days are in the database but on no page, so there is nowhere to send
   an advertiser and the page offers no link at all. */
is_same('work days have no live URL',
        CJS_Advert_Checks_Sections::live_url($all['workdays'], ['workdayID' => 4]),
        false);

/* The live volunteering-organisations page renders _2, not the unnumbered
   template. Getting this wrong shows the advertiser the wrong markup. */
is_same('vol_orgs use the template the site uses',
        $all['vol_orgs']['template'], 'cjs_workdays/display_vol_orgs_2.html');

is_same('distance course ignores category',
        CJS_Advert_Checks_Sections::live_url($all['distance_courses'],
            ['longID' => 5, 'categoryOne' => 'distance-learning']),
        '/training/distance-learning#lc_5');

/* An advert with no category cannot be linked to a category page. */
is_same('missing category gives no link',
        CJS_Advert_Checks_Sections::live_url($all['long_courses'], ['longID' => 1, 'categoryOne' => '']),
        false);

echo "\ncampaign sections are filtered to the directory\n";
is_same('volunteering section dropped from a training campaign',
        array_keys(CJS_Advert_Checks_Sections::from_campaign([
            'campaignDirectory' => 'training',
            'campaignSections'  => 'long_courses,vol_orgs,providers',
        ])),
        ['long_courses', 'providers']);

is_same('rubbish dropped',
        array_keys(CJS_Advert_Checks_Sections::from_campaign([
            'campaignDirectory' => 'volunteers',
            'campaignSections'  => 'nonsense,,surveys',
        ])),
        ['surveys']);

echo "\nplaceholders\n";
$campaign = [
    'campaignID'        => 3,
    'campaignDirectory' => 'training',
    'campaignDeadline'  => '2027-04-25',
    'noResponseRule'    => 'keep',
    'replyToEmail'      => 'training@countryside-jobs.com',
];

$recipient = [
    'recipientName'    => "Jo O'Brien",
    'organisationName' => 'Wildlife & Co',
    'itemCount'        => 7,
];

$out = CJS_Advert_Checks_Templates::render(
    'Dear {{name}} of {{organisation}}, you have {{count}} adverts. By {{deadline}}. {{no_response}} '
    .'<a href="{{link}}">here</a> {{reply_to}}',
    $campaign, $recipient, 'https://example.com/t/abc');

is_same('name is escaped',        strpos($out, 'Jo O&#039;Brien') !== false, true);
is_same('ampersand is escaped',   strpos($out, 'Wildlife &amp; Co') !== false, true);
is_same('count substituted',      strpos($out, 'you have 7 adverts') !== false, true);
is_same('deadline formatted',     strpos($out, 'By 25 April 2027') !== false, true);
is_same('keep sentence used',     strpos($out, 'run it for another year') !== false, true);
is_same('link substituted',       strpos($out, 'href="https://example.com/t/abc"') !== false, true);
is_same('no placeholder left',    strpos($out, '{{') === false, true);

$campaign['noResponseRule'] = 'delete';
is_same('delete sentence used',
        strpos(CJS_Advert_Checks_Templates::no_response_sentence($campaign), 'take it off the site') !== false,
        true);

/* Falls back through name, then organisation, then a generic. */
is_same('falls back to organisation',
        strpos(CJS_Advert_Checks_Templates::render('{{name}}', $campaign,
            ['recipientName' => '', 'organisationName' => 'Trust', 'itemCount' => 1], ''), 'Trust') !== false,
        true);

is_same('falls back again when both empty',
        CJS_Advert_Checks_Templates::render('{{name}}', $campaign,
            ['recipientName' => '', 'organisationName' => '', 'itemCount' => 1], ''),
        'Advertiser');

is_same('missing deadline reads sensibly',
        strpos(CJS_Advert_Checks_Templates::render('{{deadline}}',
            ['campaignDeadline' => '0000-00-00', 'noResponseRule' => 'keep',
             'campaignDirectory' => 'training', 'replyToEmail' => ''],
            $recipient, ''), 'the date in our email') !== false,
        true);

echo "\nplain text alternative\n";
$text = CJS_Advert_Checks_Templates::to_text(
    '<p>Hello</p><p><a href="https://example.com/t/abc">Check your adverts</a></p><p>Bye</p>', '');

is_same('link becomes label then URL',
        strpos($text, 'Check your adverts: https://example.com/t/abc') !== false, true);
is_same('tags stripped', strpos($text, '<') === false, true);

echo "\nreply-to falls back per directory\n";
is_same('training default',
        CJS_Advert_Checks::amendment_recipient(['campaignDirectory' => 'training', 'replyToEmail' => '']),
        'training@countryside-jobs.com');
is_same('volunteers default',
        CJS_Advert_Checks::amendment_recipient(['campaignDirectory' => 'volunteers', 'replyToEmail' => '']),
        'amy@countryside-jobs.com');
is_same('campaign value wins',
        CJS_Advert_Checks::amendment_recipient(['campaignDirectory' => 'training', 'replyToEmail' => 'k@x.com']),
        'k@x.com');

echo "\ntokens\n";
$t = CJS_Advert_Checks::generate_token();
is_same('32 hex characters', (bool) preg_match('/^[a-f0-9]{32}$/', $t), true);
is_same('two differ', $t === CJS_Advert_Checks::generate_token(), false);

echo "\n'another year online' date arithmetic\n";
/* This is the sum that decides how long an advert stays up, so the rollover
   cases are worth seeing rather than assuming. */
foreach ([
    '2026-10-25' => '2027-10-25',
    '2026-02-28' => '2027-02-28',
    '2026-01-31' => '2027-01-31',
    '2026-12-31' => '2027-12-31',
] as $from => $want) {
    is_same("$from + 12 months", date('Y-m-d', strtotime($from.' +12 months')), $want);
}

/* 29 February has no counterpart, so PHP lands on 1 March. Asserted as the
   real behaviour rather than silently relied on. */
is_same('2024-02-29 + 12 months rolls into March',
        date('Y-m-d', strtotime('2024-02-29 +12 months')), '2025-03-01');

echo "\nconfirm date rule, including the backlog case\n";
/*
 * Mirrors CJS_Advert_Checks_Campaign::confirm(). Normally twelve months on
 * from the old check date, so the cycle holds; but where that is still in the
 * past - an advert overdue by more than a year, which the dev data had plenty
 * of - roll from today instead, or confirming buys the advertiser nothing.
 */
function new_check_date($was, $today)
{
    $year = date('Y-m-d', strtotime($today.' +12 months'));
    $now  = $was ? date('Y-m-d', strtotime($was.' +12 months')) : $year;

    return $now <= $today ? $year : $now;
}

is_same('on-time check rolls from the old date',
        new_check_date('2026-02-01', '2026-01-15'), '2027-02-01');

is_same('slightly late check still rolls from the old date',
        new_check_date('2026-02-01', '2026-03-20'), '2027-02-01');

is_same('a year overdue rolls from today instead',
        new_check_date('2025-02-01', '2026-11-25'), '2027-11-25');

is_same('exactly today rolls from today',
        new_check_date('2025-11-25', '2026-11-25'), '2027-11-25');

is_same('no previous date gives a year from today',
        new_check_date(null, '2026-11-25'), '2027-11-25');

echo "\ntest redirect\n";
/*
 * The redirect is a config constant, so it is off in this harness - which is
 * itself the assertion worth making first.
 */
is_same('off when the constant is not defined', CJS_Advert_Checks::redirect_to(), false);
is_same('no warning when off', CJS_Advert_Checks::redirect_warning(null), '');

/*
 * A send queued during testing is stored under a prefixed stage, so it cannot
 * occupy the real stage's slot in the one_per_stage unique key. Without this,
 * testing a campaign would make it permanently unsendable for real.
 */
is_same('test stage recognised',  CJS_Advert_Checks_Mailer::is_test_stage('test:initial'), true);
is_same('real stage not',         CJS_Advert_Checks_Mailer::is_test_stage('initial'), false);
is_same('base of a test stage',   CJS_Advert_Checks_Mailer::base_stage('test:reminder'), 'reminder');
is_same('base of a real stage',   CJS_Advert_Checks_Mailer::base_stage('followup'), 'followup');
is_same('base is idempotent',
        CJS_Advert_Checks_Mailer::base_stage(CJS_Advert_Checks_Mailer::base_stage('test:initial')),
        'initial');

/* The three real stages and their test twins are distinct keys, so both can
   exist for one recipient. */
$keys = ['initial', 'reminder', 'followup'];
$all  = array_merge($keys, array_map(function ($k) { return 'test:'.$k; }, $keys));
is_same('six distinct stage slots', count(array_unique($all)), 6);

printf("\n%d passed, %d failed\n", $pass, $fail);

exit($fail ? 1 : 0);

<?php

/*
 * The section registry: the one place that knows what a section of the site
 * is made of.
 *
 * Seven sections across two directories, and no two directories agree on how
 * they say "published" or "free". Both of those were got wrong first time
 * round, from reading the classes rather than the data, and either would have
 * made the first live campaign act on the wrong set of adverts:
 *
 *   - perch3_workdays stores Published/Suspended/Pending where every other
 *     table stores pub/sus/pen. advertStatus='pub' finds no work days at all.
 *
 *   - freeAd is stale on two sections. Every published voluntary organisation
 *     is freeAd='0' and every freeAd='1' one is suspended, while advertCost on
 *     all 130 published rows is '' or '0.00' - they are all free and the flag
 *     simply was not kept up. Published surveys split between '1' and '', so
 *     freeAd='1' silently drops over half of them.
 *
 * So published_status and paid_filter are per section, written down once,
 * here. If a section ever starts behaving oddly in a campaign, this is the
 * file to read first.
 */
class CJS_Advert_Checks_Sections
{
    public static function all()
    {
        $t = PERCH_DB_PREFIX;

        return [

            'long_courses' => [
                'label'            => 'Long courses',
                'directory'        => 'training',
                'table'            => $t.'long_courses',
                'id'               => 'longID',
                'title'            => 'longTitle',
                'json'             => 'longDynamicFields',
                'org_table'        => $t.'organisations_t',
                'template'         => 'cjs_training/display_long_courses.html',
                'published_status' => ['pub'],
                'suspend_status'   => 'sus',
                'paid_filter'      => 'freeAd = "1"',
                'extra_filter'     => 'categoryOne <> "distance-learning"',
                'has_display_until'=> true,
                'anchor'           => 'lc_',
                'live_url'         => '/training/long-courses/%categoryOne%',
            ],

            'distance_courses' => [
                'label'            => 'Distance courses',
                'directory'        => 'training',
                'table'            => $t.'long_courses',
                'id'               => 'longID',
                'title'            => 'longTitle',
                'json'             => 'longDynamicFields',
                'org_table'        => $t.'organisations_t',
                'template'         => 'cjs_training/display_long_courses.html',
                'published_status' => ['pub'],
                'suspend_status'   => 'sus',
                'paid_filter'      => 'freeAd = "1"',
                'extra_filter'     => 'categoryOne = "distance-learning"',
                'has_display_until'=> true,
                'anchor'           => 'lc_',
                'live_url'         => '/training/distance-learning',
            ],

            'short_courses' => [
                'label'            => 'Short courses',
                'directory'        => 'training',
                'table'            => $t.'short_courses',
                'id'               => 'shortID',
                'title'            => 'shortTitle',
                'json'             => 'shortDynamicFields',
                'org_table'        => $t.'organisations_t',
                'template'         => 'cjs_training/display_short_courses.html',
                'published_status' => ['pub'],
                'suspend_status'   => 'sus',
                'paid_filter'      => 'freeAd = "1"',
                'extra_filter'     => false,
                'has_display_until'=> true,
                'anchor'           => 'course_',
                'live_url'         => '/training/short-courses/%categoryOne%',
            ],

            'providers' => [
                'label'            => 'Centres and providers',
                'directory'        => 'training',
                'table'            => $t.'providers',
                'id'               => 'providerID',
                'title'            => 'providerName',
                'json'             => 'providerDynamicFields',
                'org_table'        => $t.'organisations_t',
                'template'         => 'cjs_training/display_providers.html',
                'published_status' => ['pub'],
                'suspend_status'   => 'sus',
                'paid_filter'      => 'freeAd = "1"',
                'extra_filter'     => false,
                'has_display_until'=> true,
                'anchor'           => 'pr_',
                'live_url'         => '/training/centres-and-providers/all-adverts/%id%',
            ],

            'vol_orgs' => [
                'label'            => 'Volunteering organisations',
                'directory'        => 'volunteers',
                'table'            => $t.'vorganisations_wd',
                'id'               => 'vorganisationID',
                'title'            => 'vorgName',
                'json'             => 'vorganisationDynamicFields',
                'org_table'        => $t.'organisations_wd',
                /* display_vol_orgs_2.html, not display_vol_orgs.html. The
                   names are misleading: _2 is what the live
                   /volunteers/volunteering-organisations page renders through
                   (volunteers_vol_organisations()), while the unnumbered one
                   is used by the region and work-days pages. Both show
                   voluntary organisations; this is the one an advertiser
                   recognises as their listing. */
                'template'         => 'cjs_workdays/display_vol_orgs_2.html',
                'published_status' => ['pub'],
                'suspend_status'   => 'arc',
                /* No filter: see the note at the top of this file. Every
                   published row is freeAd='0' and is nonetheless free. */
                'paid_filter'      => false,
                'extra_filter'     => false,
                'has_display_until'=> true,
                'anchor'           => 'vo_',
                /* The bare path is a landing page of region links; the
                   listings are one level down, under a slug of the region
                   name ('South West' -> south-west). */
                'live_url'         => '/volunteers/volunteering-organisations/%region%',
                /* The search facets an advertiser may edit on the check page.
                   cFromHome is deliberately absent - set on 1 row of 210, so
                   offering it would start populating a column nothing reads. */
                'types'            => [
                    'cVolOpps'  => 'Volunteering opportunities (regular)',
                    'cWorkDays' => 'Work days',
                    'cVolPlace' => 'Volunteer placements',
                    'cSurveys'  => 'Surveys',
                ],
            ],

            'surveys' => [
                'label'            => 'Citizen science and surveys',
                'directory'        => 'volunteers',
                'table'            => $t.'surveys',
                'id'               => 'surveyID',
                'title'            => 'Title',
                'json'             => 'surveyDynamicFields',
                'org_table'        => $t.'organisations_wd',
                'template'         => 'cjs_workdays/display_surveys.html',
                'published_status' => ['pub'],
                'suspend_status'   => 'arc',
                /* Published rows are '1' or ''; never '0'. */
                'paid_filter'      => 'freeAd <> "0"',
                'extra_filter'     => false,
                'has_display_until'=> true,
                'anchor'           => 'S',
                /* Not /volunteers/surveys, which 404s. */
                'live_url'         => '/volunteers/citizen-science',
            ],

            'workdays' => [
                'label'            => 'Work days',
                'directory'        => 'volunteers',
                'table'            => $t.'workdays',
                'id'               => 'workdayID',
                'title'            => 'Title',
                'json'             => 'workdayDynamicFields',
                'org_table'        => $t.'organisations_wd',
                /* The only template built for work day fields (Title,
                   workdayID, location). Nothing on the public site renders
                   it - see live_url below. */
                'template'         => 'cjs_workdays/display_practical_workdays.html',
                /* Full words, not the three-letter codes. */
                'published_status' => ['Published', 'pub'],
                'suspend_status'   => 'Suspended',
                'paid_filter'      => 'freeAd = "1"',
                'extra_filter'     => false,
                /* No displayUntil column on this table. */
                'has_display_until'=> false,
                'anchor'           => 'wd_',
                /*
                 * No public URL, deliberately: perch3_workdays is not
                 * rendered anywhere on the site. The page named for work days
                 * (volunteers_workdays(), /volunteers/practical-work-days)
                 * actually lists voluntary organisations by region - it calls
                 * vorgs_by_region() - and no function anywhere queries this
                 * table for display.
                 *
                 * So the check page can show an advertiser their work day and
                 * take a confirmation for it, but there is nowhere to send
                 * them to "see it on the site", and no link is offered rather
                 * than one that goes somewhere misleading. Raised with CJS:
                 * 325 rows here are marked Published and carry November check
                 * dates, which makes checking them reasonable to ask for and
                 * odd to explain.
                 */
                'live_url'         => false,
            ],

        ];
    }

    public static function get($key)
    {
        $all = self::all();

        return isset($all[$key]) ? $all[$key] : false;
    }

    public static function for_directory($directory)
    {
        $out = [];

        foreach (self::all() as $key => $section) {
            if ($section['directory'] === $directory) $out[$key] = $section;
        }

        return $out;
    }

    public static function directories()
    {
        return ['training' => 'Training Directory', 'volunteers' => 'Volunteer Directory'];
    }

    /*
     * The section keys on a campaign, as an array. Stored as a comma list
     * because the vocabulary is seven fixed strings and a join table would be
     * three more queries for no gain.
     */
    public static function from_campaign($campaign)
    {
        $keys = array_filter(array_map('trim', explode(',', (string) $campaign['campaignSections'])));
        $all  = self::all();
        $out  = [];

        foreach ($keys as $key) {
            if (isset($all[$key]) && $all[$key]['directory'] === $campaign['campaignDirectory']) {
                $out[$key] = $all[$key];
            }
        }

        return $out;
    }

    /*
     * The status list as a SQL fragment. Values are from this file, never from
     * a request, but they still go through pdb so that adding a status with an
     * apostrophe in it some day cannot break the query.
     */
    public static function status_sql($section)
    {
        $DB  = PerchDB::fetch();
        $out = [];

        foreach ($section['published_status'] as $status) {
            $out[] = $DB->pdb($status);
        }

        return 'advertStatus IN ('.implode(', ', $out).')';
    }

    /*
     * Where an advert can be seen on the live site. Three sections carry a
     * per-advert anchor already (lc_, course_, S); providers have a page of
     * their own; vol_orgs and workdays need anchors adding to their display
     * templates, which this build does.
     */
    public static function live_url($section, $row)
    {
        $url = $section['live_url'];

        /* A section with nowhere to point - work days are in the database but
           on no page. The caller shows no link rather than a wrong one. */
        if ($url === false) return false;

        if (strpos($url, '%id%') !== false) {
            return str_replace('%id%', rawurlencode((string) $row[$section['id']]), $url);
        }

        if (strpos($url, '%categoryOne%') !== false) {
            $cat = isset($row['categoryOne']) ? trim((string) $row['categoryOne']) : '';
            if ($cat === '') return false;
            $url = str_replace('%categoryOne%', rawurlencode($cat), $url);
        }

        /* The region column holds display names ('South West', 'Northern
           Ireland'); the URLs use a slug of them. */
        if (strpos($url, '%region%') !== false) {
            $region = isset($row['region']) ? self::slug($row['region']) : '';
            if ($region === '') return false;
            $url = str_replace('%region%', $region, $url);
        }

        return $url.'#'.$section['anchor'].$row[$section['id']];
    }

    public static function slug($value)
    {
        $slug = strtolower(trim((string) $value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);

        return trim((string) $slug, '-');
    }
}

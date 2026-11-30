<?php

/*
 * The stored email and page copy, and the placeholders that go into it.
 *
 * The copy lives in the database rather than in a file under
 * perch/templates/emails/ because the whole point is that Katie and Amy can
 * change it before a send without a developer. A file would need a deploy.
 *
 * Three things the brief required be variable rather than baked in are
 * placeholders here: the deadline, the alternating keep-or-delete sentence,
 * and the reply-to address.
 */
class CJS_Advert_Checks_Templates
{
    public static function stages()
    {
        return [
            'initial'    => 'First email',
            'reminder'   => 'Reminder',
            'followup'   => 'Follow-up (advert removed)',
            'page_intro' => 'Check page introduction',
        ];
    }

    /*
     * Ordered the way a campaign uses them - first email, reminder,
     * follow-up, then the page copy - rather than alphabetically by stage
     * key, which put the follow-up above the first email and read as if the
     * list were in no order at all.
     */
    public static function all()
    {
        $DB = PerchDB::fetch();

        $rows = (array) $DB->get_rows('SELECT * FROM '.CJS_Advert_Checks::table('templates'));

        $order = array_flip(array_keys(self::stages()));

        usort($rows, function ($a, $b) use ($order) {
            if ($a['templateDirectory'] !== $b['templateDirectory']) {
                return strcmp($a['templateDirectory'], $b['templateDirectory']);
            }

            $pa = isset($order[$a['templateStage']]) ? $order[$a['templateStage']] : 99;
            $pb = isset($order[$b['templateStage']]) ? $order[$b['templateStage']] : 99;

            if ($pa !== $pb) return $pa - $pb;

            /* The generic copy before any section-specific block. */
            return strcmp($a['templateSection'], $b['templateSection']);
        });

        return $rows;
    }

    public static function get($directory, $stage, $section = '')
    {
        $DB = PerchDB::fetch();

        return $DB->get_row('SELECT * FROM '.CJS_Advert_Checks::table('templates').'
                              WHERE templateDirectory = '.$DB->pdb($directory).'
                                AND templateStage = '.$DB->pdb($stage).'
                                AND templateSection = '.$DB->pdb($section).' LIMIT 1');
    }

    public static function save($id, $subject, $body, $by = '')
    {
        $DB = PerchDB::fetch();

        $DB->update(CJS_Advert_Checks::table('templates'), [
            'templateSubject'   => (string) $subject,
            'templateBody'      => (string) $body,
            'templateUpdated'   => date('Y-m-d H:i:s'),
            'templateUpdatedBy' => (string) $by,
        ], 'templateID', (int) $id);
    }

    /*
     * Seeded once, on install, and never overwritten afterwards - otherwise an
     * edit of Amy's would be undone by the next deploy. The wording is taken
     * from the current merge templates with the per-section detail stripped
     * out, since the page now carries that.
     */
    public static function seed()
    {
        $DB = PerchDB::fetch();

        foreach (['training', 'volunteers'] as $directory) {
            foreach (array_keys(self::stages()) as $stage) {

                if (is_array(self::get($directory, $stage))) continue;

                $DB->insert(CJS_Advert_Checks::table('templates'), [
                    'templateDirectory' => $directory,
                    'templateStage'     => $stage,
                    'templateSection'   => '',
                    'templateSubject'   => self::default_subject($directory, $stage),
                    'templateBody'      => self::default_body($directory, $stage),
                    'templateUpdated'   => date('Y-m-d H:i:s'),
                    'templateUpdatedBy' => 'installed',
                ]);
            }
        }

        /* The one per-section block the brief asked be kept: the short-course
           bulk-upload invitation, which is a prompt for new business rather
           than part of the check, so it sits on the page as a standing offer. */
        if (!is_array(self::get('training', 'page_intro', 'short_courses'))) {
            $DB->insert(CJS_Advert_Checks::table('templates'), [
                'templateDirectory' => 'training',
                'templateStage'     => 'page_intro',
                'templateSection'   => 'short_courses',
                'templateSubject'   => 'Adding several courses at once',
                'templateBody'      => "<p>If you have a number of courses to add, you can send them to us as a "
                                     . "spreadsheet rather than filling in the form for each one. Email "
                                     . "{{reply_to}} and we will send you the template to fill in.</p>",
                'templateUpdated'   => date('Y-m-d H:i:s'),
                'templateUpdatedBy' => 'installed',
            ]);
        }
    }

    private static function default_subject($directory, $stage)
    {
        $what = $directory === 'volunteers' ? 'CJS volunteering listings' : 'CJS Training Directory adverts';

        switch ($stage) {
            case 'reminder':   return 'Reminder: please check your '.$what;
            case 'followup':   return 'Your '.$what.' have been removed';
            case 'page_intro': return 'Please check your adverts';
        }

        return 'Please check your '.$what;
    }

    private static function default_body($directory, $stage)
    {
        $team = $directory === 'volunteers' ? 'CJS' : 'the CJS Training Directory';

        if ($stage === 'page_intro') {
            return "<p>Below are the adverts we have for you at the moment. Please check each one and "
                 . "confirm it is still correct, or tell us what needs changing.</p>"
                 . "<p>If an advert is no longer running, let us know and we will take it down.</p>";
        }

        if ($stage === 'reminder') {
            return "<p>Dear {{name}},</p>"
                 . "<p>We wrote recently asking you to check the {{count}} advert(s) we have for you in "
                 . "{$team}. We have not heard back yet, so this is a reminder.</p>"
                 . "<p><a href=\"{{link}}\">Check your adverts here</a></p>"
                 . "<p>Please do this by {{deadline}}. {{no_response}}</p>"
                 . "<p>If anything needs changing you can tell us on that page, or reply to this email.</p>"
                 . "<p>Many thanks,<br />CJS</p>";
        }

        if ($stage === 'followup') {
            return "<p>Dear {{name}},</p>"
                 . "<p>We asked twice whether the {{count}} advert(s) we have for you in {$team} were still "
                 . "correct, and did not hear back, so they have now been taken off the site.</p>"
                 . "<p>If you would like them back, just reply to this email or use the link below and we "
                 . "will put them straight back up.</p>"
                 . "<p><a href=\"{{link}}\">Your adverts</a></p>"
                 . "<p>Many thanks,<br />CJS</p>";
        }

        return "<p>Dear {{name}},</p>"
             . "<p>Once a year we check that the adverts we are running are still correct. We have "
             . "{{count}} advert(s) for you in {$team}.</p>"
             . "<p><a href=\"{{link}}\">Check your adverts here</a></p>"
             . "<p>Please confirm them by {{deadline}}. {{no_response}}</p>"
             . "<p>Everything is on that one page, so there is nothing to quote back to us and no "
             . "reference number to find. If anything needs changing you can say so there, or reply to "
             . "this email.</p>"
             . "<p>Many thanks,<br />CJS</p>";
    }

    /*
     * The keep-or-delete sentence. CJS alternate this each year on Amy's
     * sections, and it is fixed on the Training Directory ones, which is why
     * it is a per-campaign choice rather than part of the copy.
     */
    public static function no_response_sentence($campaign)
    {
        if ($campaign['noResponseRule'] === 'delete') {
            return 'If we do not hear from you by then we will assume the advert is no longer needed '
                 . 'and take it off the site.';
        }

        return 'If we do not hear from you by then we will assume the advert is correct and run it '
             . 'for another year.';
    }

    /*
     * Substitute the placeholders. Everything an advertiser could have put
     * there - their name, their organisation - is escaped, because this goes
     * into an HTML email.
     */
    public static function render($body, $campaign, $recipient, $link)
    {
        $deadline = CJS_Advert_Checks::is_empty_date($campaign['campaignDeadline'])
                        ? 'the date in our email'
                        : date('j F Y', strtotime($campaign['campaignDeadline']));

        $name = trim((string) $recipient['recipientName']);

        if ($name === '') $name = trim((string) $recipient['organisationName']);
        if ($name === '') $name = 'Advertiser';

        $replace = [
            '{{name}}'         => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            '{{organisation}}' => htmlspecialchars((string) $recipient['organisationName'], ENT_QUOTES, 'UTF-8'),
            '{{count}}'        => (int) $recipient['itemCount'],
            '{{deadline}}'     => htmlspecialchars($deadline, ENT_QUOTES, 'UTF-8'),
            '{{link}}'         => htmlspecialchars($link, ENT_QUOTES, 'UTF-8'),
            '{{no_response}}'  => self::no_response_sentence($campaign),
            '{{reply_to}}'     => htmlspecialchars(CJS_Advert_Checks::amendment_recipient($campaign), ENT_QUOTES, 'UTF-8'),
        ];

        return str_replace(array_keys($replace), array_values($replace), (string) $body);
    }

    /*
     * The plain-text alternative. Brevo will generate one, but a hand-made
     * version keeps the link readable instead of hidden behind anchor text,
     * which matters when the whole email is a request to click one link.
     */
    public static function to_text($html, $link)
    {
        $text = preg_replace('{<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>}is', '$2: $1', (string) $html);
        $text = preg_replace('{</(p|div|h[1-6])>}i', "\n\n", $text);
        $text = preg_replace('{<br\s*/?>}i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}

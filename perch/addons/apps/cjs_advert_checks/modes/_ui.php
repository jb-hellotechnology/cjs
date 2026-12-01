<?php

/*
 * The small pieces of Perch's admin markup this app repeats.
 *
 * All of it is lifted from how Perch builds its own screens, because the first
 * version of these screens invented its own classes and looked it. In
 * particular `.quiet`, used throughout the first draft for secondary text,
 * does not exist in perch/core/assets/css/styles.css - so every caption and
 * aside rendered at full weight and the screens had no visual hierarchy at
 * all. The real class is `.inline-help`.
 *
 * Where Perch has a helper, use the helper rather than anything here:
 * $HTML->heading2() for a section divider, $Form->hint() for field help,
 * $HTML->info_block() and friends for notices.
 */

if (!function_exists('cjs_ac_muted')) {

    /* Secondary text. Grey and small, and a block, so it sits under whatever
       it qualifies without needing a <br /> in front of it. */
    function cjs_ac_muted($text, $encode = true)
    {
        if ($text === '' || $text === null) return '';

        return '<span class="inline-help">'.($encode ? PerchUtil::html($text) : $text).'</span>';
    }

    /*
     * A status pill. Perch ships four variants - success, info, warning,
     * alert - and nothing else, so everything here maps onto one of them.
     */
    function cjs_ac_badge($text, $kind = 'info')
    {
        $kinds = ['success', 'info', 'warning', 'alert'];

        if (!in_array($kind, $kinds, true)) $kind = 'info';

        return '<span class="badge '.$kind.'">'.PerchUtil::html($text).'</span>';
    }

    /*
     * What each advert state looks like to a person, and which colour it gets.
     * Confirmed and relisted are the good outcomes; amend wants attention;
     * removed is the one that took an advert off the site.
     */
    function cjs_ac_state_badge($state)
    {
        $map = [
            'pending'   => ['Waiting',        'info'],
            'confirmed' => ['Confirmed',      'success'],
            'relisted'  => ['Back on site',   'success'],
            'amend'     => ['Change asked',   'warning'],
            'withdrawn' => ['Withdrawn',      'alert'],
            'removed'   => ['Off the site',   'alert'],
        ];

        if (!isset($map[$state])) return cjs_ac_badge($state, 'info');

        return cjs_ac_badge($map[$state][0], $map[$state][1]);
    }

    function cjs_ac_campaign_badge($status)
    {
        $map = [
            'draft'  => ['Draft',  'info'],
            'open'   => ['Open',   'success'],
            'closed' => ['Closed', 'warning'],
        ];

        if (!isset($map[$status])) return cjs_ac_badge($status, 'info');

        return cjs_ac_badge($map[$status][0], $map[$status][1]);
    }

    /*
     * Intro prose. $HTML->para() gives a bare <p> with no margin, which sits
     * flush against the panel edge while every field is indented 36px - the
     * single biggest reason the first draft looked ragged. `.instructions`
     * is the class Perch uses for exactly this.
     */
    function cjs_ac_instructions($html)
    {
        return '<div class="instructions"><p>'.$html.'</p></div>';
    }

    /*
     * A collapsible group of fields, the same markup Perch generates for a
     * <perch:fieldgroup> in a template: see PerchContent_Util::start_group().
     */
    function cjs_ac_group_start($label, $collapse = false)
    {
        return '<section class="field-group"'.($collapse ? ' data-collapse' : '').'>'
             . '<h3 class="field-group-label">'.PerchUtil::html($label).'</h3>'
             . '<div class="field-group-fields">';
    }

    function cjs_ac_group_end()
    {
        return '</div></section>';
    }

    /*
     * One action, one form - Perch's submit() is what writes the hidden
     * formaction and CSRF token that $Form->submitted() checks for, so a
     * hand-rolled <button type="submit"> posts and is then ignored.
     *
     * $kind 'alert' marks the one destructive action (taking adverts off the
     * site) so it does not look like the others.
     */
    function cjs_ac_action($Form, $action, $label, $hidden = [], $kind = '')
    {
        $out = $Form->form_start();

        $out .= '<input type="hidden" name="action" value="'.PerchUtil::html($action, true).'" />';

        foreach ($hidden as $key => $value) {
            $out .= '<input type="hidden" name="'.PerchUtil::html($key, true).'" '
                  . 'value="'.PerchUtil::html($value, true).'" />';
        }

        $class = 'button'.($kind !== '' ? ' '.$kind : '');

        $out .= $Form->submit('btnSubmit', $label, $class, false);
        $out .= $Form->form_end();

        return $out;
    }

    /* A tiny inline form for a row action, so it does not get the full
       submit-bar treatment inside a table cell. */
    function cjs_ac_row_action($Form, $action, $label, $itemID, $kind = '')
    {
        return cjs_ac_action($Form, $action, $label, ['itemID' => (int) $itemID], $kind);
    }

    /*
     * What to do about the send failures that actually happen, rather than
     * leaving somebody to read a raw API response. Each of these has been
     * seen for real.
     */
    function cjs_ac_send_error_hint($error)
    {
        $e = strtolower((string) $error);

        if (strpos($e, 'authorised_ips') !== false
            || strpos($e, 'unrecognised ip') !== false
            || strpos($e, 'unrecognized ip') !== false) {

            return 'Brevo is refusing API calls from this server&rsquo;s IP address. Its account has '
                 . 'authorised-IP security switched on, and this server is not on the list. Add it at '
                 . '<strong>Brevo &rarr; Security &rarr; Authorised IPs</strong> &mdash; the address to '
                 . 'add is in the message above. Note it may be an IPv6 address even where the IPv4 one '
                 . 'is already listed.';
        }

        if (strpos($e, 'cjs_brevo_api_key') !== false) {
            return 'The Brevo API key is missing from <code>perch/config</code> on this server. It is the '
                 . 'same <code>CJS_BREVO_API_KEY</code> that CJS Daily uses.';
        }

        if (strpos($e, 'sender') !== false && strpos($e, 'valid') !== false) {
            return 'Brevo will not send from that address. The sending domain has to be authenticated in '
                 . 'Brevo first &mdash; see the DNS section of the app README.';
        }

        if (strpos($e, 'http 401') !== false || strpos($e, 'unauthorized') !== false) {
            return 'Brevo rejected the credentials. Either the API key is wrong, or the account has a '
                 . 'restriction on it such as authorised IPs.';
        }

        if (strpos($e, 'curl') !== false) {
            return 'The server could not reach Brevo at all. That is a network or firewall problem rather '
                 . 'than anything in the app.';
        }

        return '';
    }

    /*
     * The figures a campaign screen leads with. Rendered as a definition-style
     * run of units rather than the two-column table the first draft used,
     * which read like a spreadsheet and buried the numbers that matter.
     */
    function cjs_ac_stats($stats)
    {
        $out = '<div class="instructions"><table><tbody><tr>';

        foreach ($stats as $stat) {
            $emphasis = !empty($stat['emphasis']);

            $out .= '<td style="text-align:center">'
                  . '<span class="'.($emphasis ? 'type-l' : 'type-m').'">'
                  . ($emphasis ? '<strong>'.PerchUtil::html($stat['value']).'</strong>'
                               : PerchUtil::html($stat['value']))
                  . '</span>'
                  . cjs_ac_muted($stat['label'])
                  . '</td>';
        }

        $out .= '</tr></tbody></table></div>';

        return $out;
    }
}

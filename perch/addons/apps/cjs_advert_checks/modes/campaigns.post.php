<?php

    include(__DIR__.'/_ui.php');

    $app = $API->app_path();
    $rel = '/addons/apps/cjs_advert_checks';

    echo $HTML->title_panel([
        'heading' => $Lang->get('Advert Checks'),
        'button'  => ['text' => 'Start a campaign', 'link' => $rel.'/campaigns/add_new/', 'icon' => 'core/plus'],
    ], $CurrentUser);

    /* Filter tabs. Most of the year there is one campaign running and a pile
       of closed ones, so being able to hide the closed ones matters more than
       it looks. */
    if (PerchUtil::count($all_campaigns)) {

        $Smartbar = new PerchSmartbar($CurrentUser, $HTML, $Lang);

        foreach ($filters as $key => $filter) {
            $Smartbar->add_item([
                'active' => $key === $filter_key,
                'title'  => $filter['label'].' ('.$filter['count'].')',
                'link'   => $rel.'/'.($key === 'all' ? '' : '?status='.$key),
                'icon'   => $filter['icon'],
            ]);
        }

        echo $Smartbar->render();
    }

    $HTML->main_panel_start();

    if ($message) echo $message;

    /* Loud, on every screen, while messages are being diverted. */
    echo CJS_Advert_Checks::redirect_warning($HTML);

    if (!PerchUtil::count($all_campaigns)) {

        echo $HTML->info_block('How a campaign works',
            'It picks adverts out by check date, emails each advertiser a link to a page showing only the '
            .'adverts being checked, and records what comes back &mdash; so a reminder can skip the people '
            .'who have already replied.<br /><br />'
            .'Nothing is sent until you press a send button, and nothing is ever deleted: at the deadline '
            .'the adverts nobody confirmed are taken out of view, with their previous status kept so they '
            .'can be put straight back.');

        echo cjs_ac_instructions('<a href="'.$app.'/campaigns/add_new/" class="button">Start the first '
                                .'campaign</a>');

    } elseif (!PerchUtil::count($campaigns)) {

        echo cjs_ac_instructions('No '.PerchUtil::html(strtolower($filters[$filter_key]['label']))
                                .' campaigns. <a href="'.$app.'/">Show all</a>.');

    } else {

        echo '<table>
                <thead>
                  <tr>
                    <th>Campaign</th><th>Check dates</th><th>Deadline</th>
                    <th>People</th><th>Adverts</th><th>Heard back</th><th></th>
                  </tr>
                </thead>
                <tbody>';

        foreach ($campaigns as $campaign) {

            $id = (int) $campaign['campaignID'];
            $c  = $counts[$id];

            $section_labels = [];

            foreach (CJS_Advert_Checks_Sections::from_campaign($campaign) as $section) {
                $section_labels[] = $section['label'];
            }

            $window = CJS_Advert_Checks::is_empty_date($campaign['checkDateFrom'])
                        ? cjs_ac_muted('not set')
                        : PerchUtil::html(date('j M Y', strtotime($campaign['checkDateFrom'])))
                          .cjs_ac_muted('to '.date('j M Y', strtotime($campaign['checkDateTo'])));

            $deadline = CJS_Advert_Checks::is_empty_date($campaign['campaignDeadline'])
                        ? cjs_ac_muted('not set')
                        : PerchUtil::html(date('j M Y', strtotime($campaign['campaignDeadline'])));

            $back  = $c['confirmed'] + $c['relisted'] + $c['amend'] + $c['withdrawn'];
            $items = (int) $c['items'];

            $people = (int) $c['recipients'] - (int) $c['excluded'];

            if ($c['excluded']) $people .= cjs_ac_muted($c['excluded'].' cannot email');

            $progress = $items
                            ? $back.' of '.$items
                              .($back === $items && $items > 0 ? ' '.cjs_ac_badge('all in', 'success') : '')
                            : cjs_ac_muted('not built');

            $notes = '';

            if ($c['queued']) $notes .= cjs_ac_muted($c['queued'].' queued to send');
            if ($c['failed']) $notes .= cjs_ac_badge($c['failed'].' failed', 'alert');

            /* A flex row, so three small buttons stay on one line instead of
               wrapping in a narrow actions column. The delete keeps Perch's
               action-alert class, which is deliberately pale until the row is
               hovered. */
            $actions = '<div class="button-group">'
                     . '<a href="'.$app.'/campaigns/view/?id='.$id.'" class="button button-small">Open</a>';

            $actions .= $campaign['campaignStatus'] === 'closed'
                            ? '<a href="?do=reopen&amp;id='.$id.'" class="button button-small">Reopen</a>'
                            : '<a href="?do=close&amp;id='.$id.'" class="button button-small">Close</a>';

            /* Only a campaign that has never sent anything: see
               CJS_Advert_Checks::can_delete(). */
            if (CJS_Advert_Checks::can_delete($id)) {
                $actions .= '<a href="?do=delete&amp;id='.$id.'" class="button button-small action-alert"'
                          . ' data-delete="confirm"'
                          . ' data-msg="Delete this campaign? No adverts will be changed.">Delete</a>';
            }

            $actions .= '</div>';

            echo '<tr>'
               . '<td><a href="'.$app.'/campaigns/view/?id='.$id.'" class="primary">'
                     .PerchUtil::html($campaign['campaignLabel']).'</a> '
                     .cjs_ac_campaign_badge($campaign['campaignStatus'])
                     .cjs_ac_muted(implode(', ', $section_labels)).$notes.'</td>'
               . '<td>'.$window.'</td>'
               . '<td>'.$deadline.'</td>'
               . '<td>'.$people.'</td>'
               . '<td>'.($items ?: cjs_ac_muted('—', false)).'</td>'
               . '<td>'.$progress.'</td>'
               . '<td class="action last">'.$actions.'</td>'
               . '</tr>';
        }

        echo '</tbody></table>';
    }

    $HTML->main_panel_end();

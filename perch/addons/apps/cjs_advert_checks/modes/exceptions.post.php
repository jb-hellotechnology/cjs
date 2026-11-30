<?php

    include(__DIR__.'/_ui.php');

    $app = $API->app_path();
    $rel = '/addons/apps/cjs_advert_checks';

    echo $HTML->title_panel(['heading' => $Lang->get('Cannot email')], $CurrentUser);

    $Smartbar = new PerchSmartbar($CurrentUser, $HTML, $Lang);
    $Smartbar->add_item([
        'type'  => 'breadcrumb',
        'links' => [
            ['title' => 'Campaigns', 'link' => $rel.'/'],
            ['title' => $campaign['campaignLabel'], 'translate' => false],
        ],
    ]);
    $Smartbar->add_item([
        'active' => false, 'title' => 'Progress',
        'link'   => $rel.'/campaigns/view/?id='.$campaignID, 'icon' => 'core/chart-pie',
    ]);
    $Smartbar->add_item([
        'active' => true,  'title' => 'Cannot email ('.count($excluded).')',
        'link'   => $rel.'/campaigns/exceptions/?id='.$campaignID, 'icon' => 'core/alert',
    ]);
    $Smartbar->add_item([
        'active' => false, 'title' => 'Send log',
        'link'   => $rel.'/campaigns/sends/?id='.$campaignID, 'icon' => 'core/mail',
    ]);
    echo $Smartbar->render();

    $HTML->main_panel_start();

    /* Loud, on every screen, while messages are being diverted. */
    echo CJS_Advert_Checks::redirect_warning($HTML);

    if (!PerchUtil::count($excluded)) {

        echo $HTML->success_block('Everyone can be emailed',
            'Every advert in this campaign has a contactable address behind it.');

    } else {

        echo $HTML->info_block('These need chasing by hand',
            'An advert here is still being checked &mdash; it is in the campaign and will be taken out of '
            .'view at the deadline like any other. It just cannot be emailed about, so somebody has to '
            .'phone or write. Nothing on this list has been or will be sent anything.');

        echo '<table>
                <thead><tr><th>Organisation</th><th>Why</th><th>Adverts</th></tr></thead><tbody>';

        foreach ($excluded as $recipient) {

            $rows = isset($by_recipient[(int) $recipient['recipientID']])
                        ? $by_recipient[(int) $recipient['recipientID']] : [];

            $titles = [];

            foreach ($rows as $item) {
                $titles[] = PerchUtil::html($item['advertTitle'] !== ''
                                ? $item['advertTitle']
                                : $item['itemSection'].' #'.$item['advertID'])
                          . cjs_ac_muted($item['itemSection'].' #'.(int) $item['advertID']);
            }

            $reason = isset($reasons[$recipient['excludedReason']])
                        ? $reasons[$recipient['excludedReason']]
                        : $recipient['excludedReason'];

            $kind = $recipient['excludedReason'] === 'do_not_contact' ? 'warning' : 'alert';

            echo '<tr>'
               . '<td><strong>'.PerchUtil::html($recipient['organisationName'] !== ''
                     ? $recipient['organisationName']
                     : 'Organisation #'.(int) $recipient['organisationID']).'</strong>'
                     .cjs_ac_muted('org #'.(int) $recipient['organisationID']).'</td>'
               . '<td>'.cjs_ac_badge($reason, $kind).'</td>'
               . '<td>'.($titles ? implode('', $titles) : cjs_ac_muted('none')).'</td>'
               . '</tr>';
        }

        echo '</tbody></table>';
    }

    $HTML->main_panel_end();

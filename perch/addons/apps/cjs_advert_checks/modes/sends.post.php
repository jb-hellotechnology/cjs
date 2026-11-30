<?php

    include(__DIR__.'/_ui.php');

    $app = $API->app_path();
    $rel = '/addons/apps/cjs_advert_checks';

    echo $HTML->title_panel(['heading' => $Lang->get('Send log')], $CurrentUser);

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
        'active' => false, 'title' => 'Cannot email',
        'link'   => $rel.'/campaigns/exceptions/?id='.$campaignID, 'icon' => 'core/alert',
    ]);
    $Smartbar->add_item([
        'active' => true,  'title' => 'Send log',
        'link'   => $rel.'/campaigns/sends/?id='.$campaignID, 'icon' => 'core/mail',
    ]);
    echo $Smartbar->render();

    $HTML->main_panel_start();

    /* Loud, on every screen, while messages are being diverted. */
    echo CJS_Advert_Checks::redirect_warning($HTML);

    if ($depth) {
        echo $HTML->info_block($depth.' still to send',
            'Cron sends '.CJS_Advert_Checks_Mailer::BATCH.' every five minutes. If this number is not '
            .'falling, cron is not running &mdash; the diagnostics page, check.php, will say so.');
    }

    if (!PerchUtil::count($sends)) {

        echo cjs_ac_instructions('Nothing sent or queued yet.');

    } else {

        $kinds = ['sent' => 'success', 'queued' => 'info', 'sending' => 'info',
                  'failed' => 'alert', 'bounced' => 'alert', 'skipped' => 'warning'];

        $stages = ['initial' => 'First email', 'reminder' => 'Reminder', 'followup' => 'Follow-up'];

        echo '<table>
                <thead><tr>
                  <th>To</th><th>Stage</th><th>Status</th><th>When</th>
                </tr></thead><tbody>';

        foreach ($sends as $send) {

            $when = $send['sendSentAt']
                        ? PerchUtil::html(date('j M Y H:i', strtotime($send['sendSentAt'])))
                        : ($send['sendQueuedAt']
                              ? cjs_ac_muted('queued '.date('j M Y H:i', strtotime($send['sendQueuedAt'])))
                              : '');

            if ($send['brevoMessageID'] !== '') {
                $when .= cjs_ac_muted('Brevo '.$send['brevoMessageID']);
            }

            $kind  = isset($kinds[$send['sendStatus']]) ? $kinds[$send['sendStatus']] : 'info';
            $label = $send['sendStatus'];

            /* A row that failed goes back to 'queued' until its attempts run
               out. Shown as plain "queued" that looks like a message waiting
               its turn, when it is really one that has already gone wrong -
               so say so, and say how many tries are left. */
            $failed_once = $send['sendStatus'] === 'queued' && $send['sendAttempts'] > 0;

            if ($failed_once) {
                $label = 'retrying';
                $kind  = 'warning';
            }

            $status = cjs_ac_badge($label, $kind);

            if ($send['sendAttempts'] > 0) {
                $left = CJS_Advert_Checks_Mailer::MAX_ATTEMPTS - (int) $send['sendAttempts'];

                $status .= cjs_ac_muted((int) $send['sendAttempts'].' attempt'
                             .((int) $send['sendAttempts'] === 1 ? '' : 's')
                             .($failed_once ? ', '.max($left, 0).' left' : ''));
            }

            if (trim((string) $send['sendError']) !== '') {
                $status .= cjs_ac_muted($send['sendError']);
            }

            /* sendTo is who the message was FOR; sendRedirectedTo is where
               it actually went when test mode diverted it. */
            $addressed = PerchUtil::html($send['sendTo'])
                       . cjs_ac_muted((string) $send['organisationName']);

            if (!empty($send['sendRedirectedTo'])) {
                $addressed .= cjs_ac_badge('sent to '.$send['sendRedirectedTo'], 'warning');
            }

            $stage_key = CJS_Advert_Checks_Mailer::base_stage($send['sendStage']);
            $stage     = isset($stages[$stage_key]) ? $stages[$stage_key] : $stage_key;

            if (CJS_Advert_Checks_Mailer::is_test_stage($send['sendStage'])) {
                $stage = PerchUtil::html($stage).cjs_ac_badge('test', 'warning');
            } else {
                $stage = PerchUtil::html($stage);
            }

            echo '<tr>'
               . '<td>'.$addressed.'</td>'
               . '<td>'.$stage.'</td>'
               . '<td>'.$status.'</td>'
               . '<td>'.$when.'</td>'
               . '</tr>';
        }

        echo '</tbody></table>';
    }

    $HTML->main_panel_end();

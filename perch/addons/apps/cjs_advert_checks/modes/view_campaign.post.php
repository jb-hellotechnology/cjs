<?php

    include(__DIR__.'/_ui.php');

    $app = $API->app_path();
    $rel = '/addons/apps/cjs_advert_checks';   /* Smartbar prepends PERCH_LOGINPATH */

    echo $HTML->title_panel([
        'heading' => $campaign['campaignLabel'],
        'button'  => ['text' => 'Edit settings', 'link' => $rel.'/campaigns/add_new/?id='.$campaignID,
                      'icon' => 'core/pencil'],
    ], $CurrentUser);

    /* The campaign's own tabs, so the three sibling screens are reachable
       from a bar rather than a line of middots. */
    $Smartbar = new PerchSmartbar($CurrentUser, $HTML, $Lang);
    $Smartbar->add_item([
        'type'  => 'breadcrumb',
        'links' => [
            ['title' => 'Campaigns', 'link' => $rel.'/'],
            /* translate false: a campaign name is the user's own words, not a
               string for the language file to look up. */
            ['title' => $campaign['campaignLabel'], 'translate' => false],
        ],
    ]);
    $Smartbar->add_item([
        'active' => true,  'title' => 'Progress',
        'link'   => $rel.'/campaigns/view/?id='.$campaignID, 'icon' => 'core/chart-pie',
    ]);
    $Smartbar->add_item([
        'active' => false, 'title' => 'Cannot email ('.(int) $counts['excluded'].')',
        'link'   => $rel.'/campaigns/exceptions/?id='.$campaignID, 'icon' => 'core/alert',
    ]);
    $Smartbar->add_item([
        'active' => false, 'title' => 'Send log',
        'link'   => $rel.'/campaigns/sends/?id='.$campaignID, 'icon' => 'core/mail',
    ]);
    echo $Smartbar->render();

    $HTML->main_panel_start();

    if ($message) echo $message;

    /* Loud, on every screen, while messages are being diverted. */
    echo CJS_Advert_Checks::redirect_warning($HTML);

    /* ---------------------------------------------- why nothing was found */

    if ($explain) {

        echo $HTML->heading2('Why nothing matched');

        echo cjs_ac_instructions('Each row starts with every advert in that table and applies the '
                                .'campaign&rsquo;s filters one at a time. The first number that drops to '
                                .'zero is the filter that ruled everything out.');

        foreach ($explain as $row) {

            echo $HTML->heading3(PerchUtil::html($row['section']));

            if ($row['error']) {
                echo $HTML->failure_block('Could not read the adverts', PerchUtil::html($row['error']));
                continue;
            }

            echo '<table><thead><tr><th>After this filter</th><th>Adverts left</th></tr></thead><tbody>';

            echo '<tr><td>everything in <code>'.PerchUtil::html($row['table']).'</code></td>'
               . '<td>'.(int) $row['total'].'</td></tr>';

            $previous = (int) $row['total'];

            foreach ($row['steps'] as $step) {

                /* Mark the step that did the damage, so the eye goes to it. */
                $killed = $previous > 0 && $step['count'] === 0;

                echo '<tr><td>'.PerchUtil::html($step['label']).'</td>'
                   . '<td>'.(int) $step['count']
                   . ($killed ? ' '.cjs_ac_badge('ruled them all out', 'alert') : '')
                   . '</td></tr>';

                $previous = (int) $step['count'];
            }

            echo '</tbody></table>';
        }
    }

    /* ------------------------------------------------------------- summary */

    $labels = [];

    foreach ($sections as $section) $labels[] = $section['label'];

    $window = CJS_Advert_Checks::is_empty_date($campaign['checkDateFrom'])
                ? 'no dates set'
                : date('j M Y', strtotime($campaign['checkDateFrom']))
                  .' to '.date('j M Y', strtotime($campaign['checkDateTo']));

    $deadline = CJS_Advert_Checks::is_empty_date($campaign['campaignDeadline'])
                ? '<strong>no deadline set</strong>'
                : PerchUtil::html(date('j F Y', strtotime($campaign['campaignDeadline'])));

    echo cjs_ac_instructions(
          cjs_ac_campaign_badge($campaign['campaignStatus']).' '
         .PerchUtil::html(implode(', ', $labels)).'<br />'
         .'Check dates '.PerchUtil::html($window).', deadline '.$deadline.'.<br />'
         .'From '.PerchUtil::html($campaign['fromEmail'])
         .', replies to '.PerchUtil::html(CJS_Advert_Checks::amendment_recipient($campaign)).'. '
         .'If nobody replies the email says the advert '
         .($campaign['noResponseRule'] === 'delete' ? 'will be taken off the site' : 'will run for another year')
         .'.');

    $to_email = (int) $counts['recipients'] - (int) $counts['excluded'];
    $back     = (int) $counts['confirmed'] + (int) $counts['relisted']
                    + (int) $counts['amend'] + (int) $counts['withdrawn'];

    echo $HTML->heading2('Where it stands');

    echo cjs_ac_stats([
        ['label' => 'people to email',  'value' => $to_email,             'emphasis' => true],
        ['label' => 'adverts checked',  'value' => (int) $counts['items'], 'emphasis' => true],
        ['label' => 'heard back',       'value' => $back,                  'emphasis' => true],
        ['label' => 'still waiting',    'value' => (int) $counts['pending']],
        ['label' => 'confirmed',        'value' => (int) $counts['confirmed']],
        ['label' => 'changes asked',    'value' => (int) $counts['amend']],
        ['label' => 'off the site',     'value' => (int) $counts['removed']],
        ['label' => 'cannot email',     'value' => (int) $counts['excluded']],
    ]);

    if ($counts['queued'] || $counts['sent'] || $counts['failed'] || $counts['bounced']) {
        echo cjs_ac_stats([
            ['label' => 'sent',    'value' => (int) $counts['sent']],
            ['label' => 'queued',  'value' => (int) $counts['queued']],
            ['label' => 'failed',  'value' => (int) $counts['failed']],
            ['label' => 'bounced', 'value' => (int) $counts['bounced']],
        ]);
    }

    /* ------------------------------------------------------------- actions */

    if ($campaign['campaignStatus'] !== 'closed') {

        echo $HTML->heading2('What happens next');

        if (!$counts['items']) {

            echo cjs_ac_instructions('Nothing is selected yet. Building shows you who this campaign would '
                                    .'reach and which adverts it covers. It sends nothing.');

            echo cjs_ac_action($Form, 'build', 'Build this campaign');

        } else {

            $outstanding = count(CJS_Advert_Checks_Campaign::non_responders($campaignID));
            $sent_any    = $counts['sent'] || $counts['queued'];

            /* Numbered as they are emitted. The deadline step only appears
               once something has been sent, so a fixed 1-2-3-4 showed as
               1, 2, 4 on a campaign that had not gone out yet. */
            $step = 0;

            echo cjs_ac_group_start(++$step.'. Select the adverts');

            echo cjs_ac_instructions('Safe to run again: anything already confirmed or taken off keeps its '
                                    .'state, and adverts that have dropped out of the dates since last time '
                                    .'go only if nothing has happened to them.');

            echo cjs_ac_action($Form, 'build', 'Rebuild from the check dates');

            echo cjs_ac_group_end();

            echo cjs_ac_group_start(++$step.'. Send');

            /* Say on the button itself where the mail is going. Somebody
               pressing "Queue the first email to 35 people" deserves to know
               that all 35 are going to one test inbox. */
            $redirect  = CJS_Advert_Checks::redirect_to();
            $where     = $redirect ? ' (all to '.$redirect.')' : '';

            if (!$sent_any) {

                echo cjs_ac_instructions('This queues the first email. Cron sends it in batches of '
                                        .CJS_Advert_Checks_Mailer::BATCH.', so nothing goes out the instant '
                                        .'you press it.'
                                        .($redirect ? ' <strong>Test mode is on, so no advertiser will '
                                                     .'receive anything.</strong>' : ''));

                echo cjs_ac_action($Form, 'queue_initial',
                        'Queue the first email to '.$to_email.' '.($to_email === 1 ? 'person' : 'people')
                        .$where);

            } else {

                echo cjs_ac_instructions('Anyone already sent a given stage is skipped, so these are safe to '
                                        .'press twice. '.$outstanding.' '
                                        .($outstanding === 1 ? 'advertiser has' : 'advertisers have')
                                        .' not replied.');

                echo cjs_ac_action($Form, 'queue_initial', 'Queue the first email to anyone new'.$where);
                echo cjs_ac_action($Form, 'queue_reminder',
                        'Queue a reminder to '.$outstanding.' non-responders'.$where);

                /*
                 * Queueing and sending are separate, and cron does the
                 * sending - so "I pressed queue and nothing arrived" is
                 * usually cron, not the app. This sends a few right now and
                 * reports what the mail server said, which answers that in
                 * one click instead of a log hunt.
                 */
                $waiting = CJS_Advert_Checks_Mailer::queue_depth($campaignID);

                if ($waiting) {

                    $untried = CJS_Advert_Checks_Mailer::untried($campaignID);
                    $failure = CJS_Advert_Checks_Mailer::last_error($campaignID);

                    if ($failure) {
                        $hint = cjs_ac_send_error_hint($failure['sendError']);

                        echo $HTML->failure_block('Sending is failing',
                            'The last attempt said: <strong>'.$HTML->encode($failure['sendError'])
                            .'</strong><br /><br />'
                            .($hint ? $hint.'<br /><br />' : '')
                            .'Something is reaching the queue, so this is the mail server refusing the '
                            .'message rather than a scheduling problem. The send log lists every attempt.');

                    } elseif ($untried === $waiting) {

                        /* The heartbeat turns "has cron run?" from a guess
                           into a fact. */
                        $cron = CJS_Advert_Checks::cron_health();

                        if ($cron['state'] === 'never') {
                            $cron_says = '<strong>Cron has never run.</strong> Nothing has ever called '
                                       . '<code>cron.php</code> on this server, so the queue will sit here '
                                       . 'for ever. Check the cron entry: the URL, and the secret on it.';

                        } elseif ($cron['state'] === 'stale') {
                            $cron_says = '<strong>Cron last ran '.$cron['minutes'].' minutes ago</strong> ('
                                       . $HTML->encode(date('j M Y H:i', strtotime($cron['when'])))
                                       . '). It is supposed to run every five, so it has stopped or is '
                                       . 'failing.';

                        } else {
                            $cron_says = 'Cron ran '.$cron['minutes'].' minute'
                                       . ($cron['minutes'] === 1 ? '' : 's').' ago, so the scheduler is '
                                       . 'working &mdash; these have simply not been picked up yet. Give '
                                       . 'it five minutes.';
                        }

                        echo $HTML->info_block($waiting.' queued, none attempted yet',
                            $cron_says.'<br /><br />The button below sends a few from this page instead, '
                            .'which takes cron out of the question: if they go, the app is fine.');
                    }

                    echo cjs_ac_action($Form, 'send_now', 'Send 5 now, without waiting for cron');
                }
            }

            echo cjs_ac_group_end();

            if ($sent_any) {

                echo cjs_ac_group_start(++$step.'. After the deadline');

                echo cjs_ac_instructions('Taking adverts out of view is reviewed rather than automatic. It '
                                        .'moves '.(int) $counts['pending'].' advert'
                                        .($counts['pending'] === 1 ? '' : 's').' to '
                                        .($campaign['campaignDirectory'] === 'volunteers' ? 'archived' : 'suspended')
                                        .', keeping the status each had so any of them can be put straight '
                                        .'back. Nothing is deleted. Send the follow-up afterwards, so that '
                                        .'what it says is true.');

                if ($counts['pending']) {
                    echo cjs_ac_action($Form, 'remove_unconfirmed',
                            'Take '.(int) $counts['pending'].' unconfirmed advert'
                            .($counts['pending'] === 1 ? '' : 's').' out of view', [], 'alert');
                }

                echo cjs_ac_action($Form, 'queue_followup',
                        'Queue the follow-up to '.$outstanding.' non-responders'.$where);

                echo cjs_ac_group_end();
            }

            echo cjs_ac_group_start(++$step.'. Finish', true);

            echo cjs_ac_instructions('Closing stops every check link in this campaign working. Do it once '
                                    .'the stragglers have been dealt with.');

            echo cjs_ac_action($Form, 'close', 'Close this campaign');

            echo cjs_ac_group_end();
        }
    }

    /* ---------------------------------------------------------- recipients */

    if (PerchUtil::count($recipients)) {

        echo $HTML->heading2('Who is being asked');

        echo '<table>
                <thead><tr>
                  <th>Advertiser</th><th>Adverts</th><th>Sent</th><th>Opened</th><th>Replied</th>
                </tr></thead><tbody>';

        foreach ($recipients as $recipient) {

            $rid  = (int) $recipient['recipientID'];
            $rows = isset($by_recipient[$rid]) ? $by_recipient[$rid] : [];

            $sent = [];

            if ($recipient['sentInitial'])  $sent[] = 'first '.date('j M', strtotime($recipient['sentInitial']));
            if ($recipient['sentReminder']) $sent[] = 'reminder '.date('j M', strtotime($recipient['sentReminder']));
            if ($recipient['sentFollowup']) $sent[] = 'follow-up '.date('j M', strtotime($recipient['sentFollowup']));

            $viewed = $recipient['viewCount']
                        ? (int) $recipient['viewCount'].'&times;'
                          .cjs_ac_muted('last '.date('j M H:i', strtotime($recipient['lastViewed'])))
                        : cjs_ac_muted('not opened');

            $replied = $recipient['respondedAt']
                        ? cjs_ac_badge(date('j M Y', strtotime($recipient['respondedAt'])), 'success')
                        : cjs_ac_muted('not yet');

            $link = CJS_Advert_Checks_Mailer::link($campaign, $recipient);

            echo '<tr>'
               . '<td><a href="'.PerchUtil::html($link, true).'" target="_blank" class="primary">'
                     .PerchUtil::html($recipient['recipientEmail']).'</a>'
                     .cjs_ac_muted($recipient['organisationName'] !== ''
                          ? $recipient['organisationName'].' — opens their check page'
                          : 'opens their check page').'</td>'
               . '<td>'.count($rows).'</td>'
               . '<td>'.($sent ? PerchUtil::html(implode(', ', $sent)) : cjs_ac_muted('nothing yet')).'</td>'
               . '<td>'.$viewed.'</td>'
               . '<td>'.$replied.'</td>'
               . '</tr>';

            /* Their adverts, indented under them, with the two things staff
               need: tick one off after a reply by email, and put a removed
               one back. */
            foreach ($rows as $item) {

                /* The reference staff search on, and the same wording the
                   advertiser sees on their own check page: section label plus
                   id, not the internal section key. */
                $label = isset($section_labels[$item['itemSection']])
                            ? $section_labels[$item['itemSection']]
                            : $item['itemSection'];

                $ref = $label.' #'.(int) $item['advertID'];

                $actions = '';

                if ($item['itemState'] === 'pending' || $item['itemState'] === 'amend') {
                    $actions = cjs_ac_row_action($Form, 'confirm_item', 'Confirm', $item['itemID']);
                }

                if ($item['itemState'] === 'removed') {
                    $actions = cjs_ac_row_action($Form, 'relist_item', 'Put back', $item['itemID']);
                }

                $extra = '';

                if ($item['checkDateNow']) {
                    $extra .= cjs_ac_muted('next check '.date('j M Y', strtotime($item['checkDateNow'])));
                }

                if (trim((string) $item['amendNote']) !== '') {
                    $extra .= cjs_ac_muted(nl2br(PerchUtil::html(trim($item['amendNote']))), false);
                }

                if ($item['confirmedVia'] !== '') {
                    $extra .= cjs_ac_muted('via '.$item['confirmedVia']
                                          .($item['confirmedBy'] !== '' ? ', '.$item['confirmedBy'] : ''));
                }

                echo '<tr>'
                   . '<td style="padding-left:2.5em">'
                         .PerchUtil::html($item['advertTitle'] !== '' ? $item['advertTitle'] : $ref)
                         .cjs_ac_muted($ref)
                         .$extra.'</td>'
                   . '<td colspan="3">'.cjs_ac_state_badge($item['itemState']).'</td>'
                   . '<td class="action last">'.$actions.'</td>'
                   . '</tr>';
            }
        }

        echo '</tbody></table>';
    }

    $HTML->main_panel_end();

<?php

    $HTML = $API->get('HTML');
    $Form = $API->get('Form');

    CJS_Advert_Checks::install();

    $message  = false;
    $explain  = false;
    $campaign = CJS_Advert_Checks::campaign(isset($_GET['id']) ? (int) $_GET['id'] : 0);

    if (!is_array($campaign)) {
        PerchUtil::redirect($API->app_path().'/');
    }

    $campaignID = (int) $campaign['campaignID'];
    $who        = $CurrentUser->userUsername();

    /*
     * Every action is a POST with a named button, so nothing here can happen
     * by following a link - a crawler in the admin, or a bookmarked URL,
     * cannot queue 129 emails.
     */
    if ($Form->submitted() && isset($_POST['action'])) {

        switch ($_POST['action']) {

            case 'build':
                $summary = CJS_Advert_Checks_Campaign::build($campaignID);

                $message = $HTML->success_message(sprintf(
                    'Built: %d adverts, %d people to email, %d that cannot be emailed.',
                    $summary['adverts'], $summary['recipients'], $summary['excluded']));
                break;

            case 'queue_initial':
            case 'queue_reminder':
            case 'queue_followup':
                $stage = str_replace('queue_', '', $_POST['action']);

                if ($campaign['campaignStatus'] === 'draft') {
                    CJS_Advert_Checks::set_campaign_status($campaignID, 'open');
                    $campaign = CJS_Advert_Checks::campaign($campaignID);
                }

                list($queued, $skipped) = CJS_Advert_Checks_Mailer::queue_stage($campaignID, $stage);

                $message = $HTML->success_message(sprintf(
                    '%d messages queued. %d skipped (already sent this stage, replied already, or cannot be '
                    .'emailed). Cron sends them in batches of %d.',
                    $queued, $skipped, CJS_Advert_Checks_Mailer::BATCH));
                break;

            case 'confirm_item':
                if (CJS_Advert_Checks_Campaign::confirm((int) $_POST['itemID'], 'staff', $who)) {
                    $message = $HTML->success_message('Marked confirmed. Its check date has rolled forward a year.');
                } else {
                    $message = $HTML->failure_message('Could not confirm that one - the advert may have been deleted.');
                }
                break;

            case 'remove_unconfirmed':
                $done    = CJS_Advert_Checks_Campaign::remove_unconfirmed($campaignID);
                $message = $HTML->success_message($done.' adverts taken out of view. Their previous status is '
                                                 .'kept, so any of them can be put straight back.');
                break;

            case 'relist_item':
                if (CJS_Advert_Checks_Campaign::relist((int) $_POST['itemID'], $who)) {
                    $message = $HTML->success_message('Back on the site, with the status it had before.');
                } else {
                    $message = $HTML->failure_message('Could not relist that one.');
                }
                break;

            /*
             * Sends a few straight away, instead of waiting on cron. Mainly
             * for a trial run: it takes cron out of the question entirely,
             * and reports what the mail server actually said rather than
             * leaving the failure in a log file.
             */
            case 'send_now':
                $result = CJS_Advert_Checks_Mailer::drain(5);
                $error  = CJS_Advert_Checks_Mailer::last_error($campaignID);

                if ($result['sent']) {
                    $message = $HTML->success_message(sprintf('Sent %d. %d left in the queue.',
                                    $result['sent'], CJS_Advert_Checks_Mailer::queue_depth($campaignID)));
                } elseif (!$result['claimed']) {
                    $message = $HTML->warning_message('Nothing waiting to send for this campaign.');
                } else {
                    $message = $HTML->failure_message('Tried '.$result['claimed'].' and none went. '
                                .($error ? 'The mail server said: '.$HTML->encode($error['sendError'])
                                         : 'No reason was recorded.'));
                }
                break;

            case 'close':
                CJS_Advert_Checks::set_campaign_status($campaignID, 'closed');
                $campaign = CJS_Advert_Checks::campaign($campaignID);
                $message  = $HTML->success_message('Campaign closed. Its check links no longer work.');
                break;
        }
    }

    $counts     = CJS_Advert_Checks::campaign_counts($campaignID);

    /*
     * Show the breakdown whenever a campaign has no adverts, not only in the
     * request that built it. Otherwise somebody who presses Build, navigates
     * away and comes back is left with a bare "0 adverts" and no way to ask
     * why. Six counts per section, on a screen that is already doing more
     * than that.
     */
    if (!$explain && !$counts['items'] && PerchUtil::count(CJS_Advert_Checks_Sections::from_campaign($campaign))) {
        $explain = CJS_Advert_Checks_Campaign::explain($campaign);
    }
    $sections   = CJS_Advert_Checks_Sections::from_campaign($campaign);
    $recipients = CJS_Advert_Checks_Campaign::recipients($campaignID);
    $items      = CJS_Advert_Checks_Campaign::items($campaignID);

    /* Items grouped by recipient, so the screen can show each person once with
       their adverts under them. */
    $by_recipient = [];

    foreach ($items as $item) {
        $by_recipient[(int) $item['recipientID']][] = $item;
    }

    $section_labels = [];

    foreach (CJS_Advert_Checks_Sections::all() as $key => $section) {
        $section_labels[$key] = $section['label'];
    }

    $state_labels = [
        'pending'   => 'waiting',
        'confirmed' => 'confirmed',
        'relisted'  => 'relisted',
        'amend'     => 'change asked for',
        'removed'   => 'taken off',
        'withdrawn' => 'withdrawn',
    ];

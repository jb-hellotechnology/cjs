<?php

    $HTML = $API->get('HTML');
    $Form = $API->get('Form');

    CJS_Advert_Checks::install();

    $campaign = CJS_Advert_Checks::campaign(isset($_GET['id']) ? (int) $_GET['id'] : 0);

    if (!is_array($campaign)) {
        PerchUtil::redirect($API->app_path().'/');
    }

    $campaignID = (int) $campaign['campaignID'];

    $excluded = CJS_Advert_Checks_Campaign::recipients($campaignID, true);
    $items    = CJS_Advert_Checks_Campaign::items($campaignID);

    $by_recipient = [];

    foreach ($items as $item) {
        $by_recipient[(int) $item['recipientID']][] = $item;
    }

    $reasons = [
        'do_not_contact' => 'Marked do not contact',
        'no_email'       => 'No email address on the advert or the organisation',
        'bounced'        => 'Address bounced',
    ];

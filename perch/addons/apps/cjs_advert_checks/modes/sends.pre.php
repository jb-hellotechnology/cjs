<?php

    $HTML = $API->get('HTML');
    $Form = $API->get('Form');

    CJS_Advert_Checks::install();

    $campaign = CJS_Advert_Checks::campaign(isset($_GET['id']) ? (int) $_GET['id'] : 0);

    if (!is_array($campaign)) {
        PerchUtil::redirect($API->app_path().'/');
    }

    $campaignID = (int) $campaign['campaignID'];

    $sends = CJS_Advert_Checks_Mailer::sends($campaignID);
    $depth = CJS_Advert_Checks_Mailer::queue_depth($campaignID);

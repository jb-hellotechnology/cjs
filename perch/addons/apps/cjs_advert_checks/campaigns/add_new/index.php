<?php

    include('../../../../../core/inc/api.php');

    $API = new PerchAPI(1.0, 'cjs_advert_checks');

    include('../../CJS_Advert_Checks.class.php');
    include('../../CJS_Advert_Checks.Sections.class.php');
    include('../../CJS_Advert_Checks.Campaign.class.php');
    include('../../CJS_Advert_Checks.Templates.class.php');
    include('../../CJS_Advert_Checks.Mailer.class.php');

    $Lang = $API->get('Lang');

    $Perch->page_title = $Lang->get('Campaign');

    include('../../modes/_subnav.php');
    include('../../modes/add_new_campaign.pre.php');

    include(PERCH_CORE.'/inc/top.php');

    include('../../modes/add_new_campaign.post.php');

    include(PERCH_CORE.'/inc/btm.php');

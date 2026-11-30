<?php

/*
 * The campaigns list lives at the app root, but /campaigns/ is the path
 * everything else in the app hangs off - /campaigns/view/, /campaigns/add_new/
 * - so it is the address somebody will trim a URL back to. Without this file
 * Apache has no index to serve and answers 403, which looks like a broken
 * install rather than a URL with nothing at it.
 */

    include('../../../../core/inc/api.php');

    $API = new PerchAPI(1.0, 'cjs_advert_checks');

    PerchUtil::redirect($API->app_path().'/');

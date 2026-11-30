<?php

    $HTML = $API->get('HTML');
    $Form = $API->get('Form');

    CJS_Advert_Checks::install();

    $message = false;

    if (isset($_GET['do']) && isset($_GET['id'])) {
        $id       = (int) $_GET['id'];
        $campaign = CJS_Advert_Checks::campaign($id);

        if (is_array($campaign)) {
            switch ($_GET['do']) {
                case 'close':
                    CJS_Advert_Checks::set_campaign_status($id, 'closed');
                    $message = $HTML->success_message('Campaign closed. Its check links no longer work.');
                    break;

                case 'reopen':
                    CJS_Advert_Checks::set_campaign_status($id, 'open');
                    $message = $HTML->success_message('Campaign reopened. Its check links work again.');
                    break;

                case 'delete':
                    if (CJS_Advert_Checks::delete_campaign($id)) {
                        $message = $HTML->success_message('Campaign deleted. No adverts were changed.');
                    } else {
                        $message = $HTML->failure_message('That campaign has already sent email, so it is '
                                                         .'kept as the record of what was asked. Close it '
                                                         .'instead.');
                    }
                    break;
            }
        }
    }

    $all_campaigns = (array) CJS_Advert_Checks::campaigns();

    /*
     * The filter tabs. Most of the year there is one campaign running and a
     * growing pile of closed ones, so the default view is everything but the
     * counts let you jump straight to what is live.
     */
    $filters = [
        'all'    => ['label' => 'All',    'icon' => 'core/documents',   'count' => 0],
        'draft'  => ['label' => 'Draft',  'icon' => 'core/o-pencil',    'count' => 0],
        'open'   => ['label' => 'Open',   'icon' => 'core/circle-check','count' => 0],
        'closed' => ['label' => 'Closed', 'icon' => 'core/o-lock',      'count' => 0],
    ];

    $filters['all']['count'] = count($all_campaigns);

    foreach ($all_campaigns as $campaign) {
        if (isset($filters[$campaign['campaignStatus']])) {
            $filters[$campaign['campaignStatus']]['count']++;
        }
    }

    $filter_key = isset($_GET['status']) && isset($filters[$_GET['status']]) ? $_GET['status'] : 'all';

    $campaigns = $filter_key === 'all'
                    ? $all_campaigns
                    : array_values(array_filter($all_campaigns,
                          function ($c) use ($filter_key) { return $c['campaignStatus'] === $filter_key; }));

    $counts = [];

    foreach ($all_campaigns as $campaign) {
        $counts[$campaign['campaignID']] = CJS_Advert_Checks::campaign_counts($campaign['campaignID']);
    }

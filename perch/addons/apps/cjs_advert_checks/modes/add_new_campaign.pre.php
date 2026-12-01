<?php

    $HTML = $API->get('HTML');
    $Form = $API->get('Form');

    CJS_Advert_Checks::install();

    $message  = false;
    $campaign = false;
    $editing  = false;

    if (isset($_GET['id'])) {
        $campaign = CJS_Advert_Checks::campaign((int) $_GET['id']);
        $editing  = is_array($campaign);
    }

    /*
     * The from address is a list rather than a text field. It has to be on a
     * domain Brevo is authenticated for, or the message is signed by nothing
     * and countryside-jobs.com's DMARC p=quarantine sends it to the junk
     * folder. A free text box here would eventually be typed into.
     */
    $from_addresses = [
        ['label' => 'training@countryside-jobs.com (Training Directory)', 'value' => 'training@countryside-jobs.com'],
        ['label' => 'amy@countryside-jobs.com (volunteering and surveys)', 'value' => 'amy@countryside-jobs.com'],
        ['label' => 'TheTeam@countryside-jobs.com', 'value' => 'TheTeam@countryside-jobs.com'],
    ];

    /*
     * Only the label is a required FIELD. The dates cannot be: Perch's
     * datepicker posts checkDateFrom_day / _month / _year and there is no
     * field called checkDateFrom at all, so requiring that name made
     * validate() fail for ever - the form just re-rendered with the values
     * still in it and no message, which is exactly how it behaved on the dev
     * site. They are checked below instead, after get_date() has assembled
     * them.
     */
    $Form->require_field('campaignLabel', 'Required');

    if ($Form->submitted()) {

        $data = $Form->receive([
            'campaignLabel', 'campaignDirectory', 'graceMonths', 'includePaid',
            'noResponseRule', 'fromEmail', 'fromName', 'replyToEmail',
        ]);

        /* checkbox_set posts one field as an array. Only sections belonging
           to the chosen directory are kept, so ticking a volunteering section
           on a training campaign is quietly dropped rather than producing a
           campaign that selects nothing. */
        $posted   = isset($_POST['sections']) && is_array($_POST['sections']) ? $_POST['sections'] : [];
        $sections = array_values(array_intersect(
                        array_keys(CJS_Advert_Checks_Sections::for_directory($data['campaignDirectory'])),
                        $posted));

        /*
         * Ticking sections from the other directory used to be dropped in
         * silence, which saved a campaign with no sections at all - and a
         * campaign with no sections finds nothing however good its dates are.
         * The form lists all seven with their directory against each, so this
         * is an easy mistake to make and was an impossible one to diagnose.
         */
        $wrong_directory = array_values(array_diff($posted, $sections));

        $data['campaignSections'] = implode(',', $sections);
        $data['checkDateFrom']    = $Form->get_date('checkDateFrom');
        $data['checkDateTo']      = $Form->get_date('checkDateTo');
        $data['campaignDeadline'] = $Form->get_date('campaignDeadline');
        $data['graceMonths']      = (int) $data['graceMonths'];
        $data['includePaid']      = !empty($data['includePaid']) ? 1 : 0;

        $problems = [];

        if ($data['campaignSections'] === '') {

            $problems[] = count($wrong_directory)
                ? 'The sections you ticked belong to the other directory, so this campaign has none and '
                 .'would find no adverts whatever dates you give it. You chose the '
                 .($data['campaignDirectory'] === 'volunteers' ? 'Volunteer' : 'Training')
                 .' Directory, so tick sections marked for that one.'
                : 'Pick at least one section to check, from the directory you chose.';

        } elseif (count($wrong_directory)) {

            /* Saved, but say what was dropped rather than leaving them to
               wonder why a ticked section is not in the campaign. */
            $message = $HTML->warning_message('Saved, but '.count($wrong_directory).' ticked section'
                        .(count($wrong_directory) === 1 ? ' was' : 's were').' left out for belonging to '
                        .'the other directory.');
        }

        if (CJS_Advert_Checks::is_empty_date($data['checkDateFrom'])
            || CJS_Advert_Checks::is_empty_date($data['checkDateTo'])) {

            $problems[] = 'Give both check dates.';

        } elseif ($data['checkDateTo'] < $data['checkDateFrom']) {

            $problems[] = 'The second check date is before the first.';
        }

        if ($data['graceMonths'] < 0 || $data['graceMonths'] > 11) {
            $problems[] = 'The grace period must be between 0 and 11 months.';
        }

        if (count($problems)) {

            $message = $HTML->failure_message(implode(' ', $problems));

        } else {

            if ($editing) {

                CJS_Advert_Checks::update_campaign($campaign['campaignID'], $data);
                $id = (int) $campaign['campaignID'];

            } else {

                $data['campaignCreatedBy'] = $CurrentUser->userUsername();
                $id = (int) CJS_Advert_Checks::create_campaign($data);
            }

            PerchUtil::redirect($API->app_path().'/campaigns/view/?id='.$id);
        }
    }

    $details = $editing ? $campaign : [
        'campaignLabel'     => '',
        'campaignDirectory' => 'training',
        'campaignSections'  => '',
        'graceMonths'       => 2,
        'includePaid'       => 0,
        'noResponseRule'    => 'keep',
        'fromEmail'         => 'training@countryside-jobs.com',
        'fromName'          => 'Countryside Jobs Service',
        'replyToEmail'      => 'training@countryside-jobs.com',
    ];

    $chosen = array_filter(array_map('trim', explode(',', (string) $details['campaignSections'])));

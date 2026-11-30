<?php

    include(__DIR__.'/_ui.php');

    echo $HTML->title_panel([
        'heading' => $editing ? $Lang->get('Edit campaign') : $Lang->get('Start a campaign'),
    ], $CurrentUser);

    $Smartbar = new PerchSmartbar($CurrentUser, $HTML, $Lang);
    $Smartbar->add_item([
        'type'  => 'breadcrumb',
        'links' => [
            ['title' => 'Campaigns', 'link' => '/addons/apps/cjs_advert_checks/'],
            ['title'     => $editing ? $campaign['campaignLabel'] : 'New campaign',
             'translate' => !$editing],
        ],
    ]);
    echo $Smartbar->render();

    $HTML->main_panel_start();

    if ($message) echo $message;

    echo $Form->form_start();

    /* ------------------------------------------------- what is being checked */

    echo cjs_ac_group_start('What is being checked');

    $Form->hint('Just for you. Advertisers never see it &mdash; something like "Long courses, spring 2027".');
    echo $Form->text_field('campaignLabel', 'Campaign name', $details['campaignLabel'], 'l');

    $directories = [];

    foreach (CJS_Advert_Checks_Sections::directories() as $value => $label) {
        $directories[] = ['label' => $label, 'value' => $value];
    }

    $Form->hint('A campaign covers one directory. Sections from the other one are ignored.');
    echo $Form->select_field('campaignDirectory', 'Directory', $directories, $details['campaignDirectory']);

    /*
     * checkbox_set is the right control for this: one field posting an array,
     * laid out as a proper checkbox group. The first draft used seven separate
     * checkbox_field() calls, which Perch renders as seven full-width rows.
     */
    $section_options = [];

    foreach (CJS_Advert_Checks_Sections::all() as $key => $section) {
        $section_options[] = [
            'label' => $section['label'].' &mdash; '.CJS_Advert_Checks_Sections::directories()[$section['directory']],
            'value' => $key,
        ];
    }

    $Form->hint('An advertiser with adverts in more than one of these gets a single email covering the lot.');
    echo $Form->checkbox_set('sections', 'Sections', $section_options, $chosen);

    echo cjs_ac_group_end();

    /* ----------------------------------------------------- which adverts */

    echo cjs_ac_group_start('Which adverts');

    $Form->hint('Adverts whose check date falls in this range. Every section has its own month &mdash; '
               .'providers in February, long courses April and October, work days November.');
    echo $Form->date_field('checkDateFrom', 'Check date from', $details['checkDateFrom']);

    echo $Form->date_field('checkDateTo', 'Check date to', $details['checkDateTo']);

    $Form->hint('An advert posted or updated within this many months of the check date is left until next '
               .'year. Two is the agreed rule.');
    echo $Form->text_field('graceMonths', 'Skip adverts newer than (months)', $details['graceMonths'], 's');

    $Form->hint('Paid adverts are handled direct, so they are normally left out. Voluntary organisations '
               .'and surveys are included either way: their free/paid flag was never kept up, so the app '
               .'ignores it for those two.');
    echo $Form->checkbox_field('includePaid', 'Include paid adverts too', '1',
                               !empty($details['includePaid']) ? '1' : '');

    echo cjs_ac_group_end();

    /* ------------------------------------------------------------ the email */

    echo cjs_ac_group_start('The email');

    $Form->hint('Fills itself into the copy wherever {{deadline}} appears, so there is no date to edit by hand.');
    echo $Form->date_field('campaignDeadline', 'Deadline for advertisers', $details['campaignDeadline']);

    $Form->hint('The sentence CJS alternate each year on the volunteering and surveys checks. Whatever it '
               .'says, nothing is deleted automatically &mdash; at the deadline you get a list to review.');
    echo $Form->select_field('noResponseRule', 'If nobody replies, say that the advert',
                             [
                                 ['label' => 'will run for another year',    'value' => 'keep'],
                                 ['label' => 'will be taken off the site',   'value' => 'delete'],
                             ],
                             $details['noResponseRule']);

    $Form->hint('Only addresses on a domain Brevo is set up to sign for. Anything else is quarantined on '
               .'arrival, so this is a list rather than a box.');
    echo $Form->select_field('fromEmail', 'Send from', $from_addresses, $details['fromEmail']);

    echo $Form->text_field('fromName', 'Sender name', $details['fromName'], 'l');

    $Form->hint('Where replies and change requests go. Left empty: training@ for the Training Directory, '
               .'amy@ for the Volunteer Directory.');
    echo $Form->text_field('replyToEmail', 'Replies go to', $details['replyToEmail'], 'l');

    echo cjs_ac_group_end();

    echo $Form->submit_field('btnSubmit', $editing ? 'Save campaign' : 'Create campaign', $API->app_path().'/');

    echo $Form->form_end();

    $HTML->main_panel_end();

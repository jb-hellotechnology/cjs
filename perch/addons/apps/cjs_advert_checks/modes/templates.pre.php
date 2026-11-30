<?php

    $HTML = $API->get('HTML');
    $Form = $API->get('Form');

    CJS_Advert_Checks::install();

    $message = false;

    if ($Form->submitted() && isset($_POST['templateID'])) {

        $id = (int) $_POST['templateID'];

        CJS_Advert_Checks_Templates::save($id,
                                          isset($_POST['templateSubject']) ? $_POST['templateSubject'] : '',
                                          isset($_POST['templateBody']) ? $_POST['templateBody'] : '',
                                          $CurrentUser->userUsername());

        $message = $HTML->success_message('Saved. The next send uses it; anything already queued does not.');
    }

    $templates = CJS_Advert_Checks_Templates::all();
    $stages    = CJS_Advert_Checks_Templates::stages();
    $editing   = false;

    if (isset($_GET['edit'])) {
        foreach ($templates as $template) {
            if ((int) $template['templateID'] === (int) $_GET['edit']) $editing = $template;
        }
    }

    $directories = CJS_Advert_Checks_Sections::directories();

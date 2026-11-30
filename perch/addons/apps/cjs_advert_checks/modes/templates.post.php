<?php

    include(__DIR__.'/_ui.php');

    $app = $API->app_path();
    $rel = '/addons/apps/cjs_advert_checks';

    if ($editing) {

        $label = isset($stages[$editing['templateStage']])
                    ? $stages[$editing['templateStage']]
                    : $editing['templateStage'];

        if ($editing['templateSection'] !== '') {
            $section = CJS_Advert_Checks_Sections::get($editing['templateSection']);
            $label  .= ' — '.($section ? $section['label'] : $editing['templateSection']);
        }

        echo $HTML->title_panel([
            'heading' => $directories[$editing['templateDirectory']].': '.$label,
        ], $CurrentUser);

        $Smartbar = new PerchSmartbar($CurrentUser, $HTML, $Lang);
        $Smartbar->add_item([
            'type'  => 'breadcrumb',
            'links' => [
                ['title' => 'Email copy', 'link' => $rel.'/templates/'],
                ['title' => $label, 'translate' => false],
            ],
        ]);
        echo $Smartbar->render();

        $HTML->main_panel_start();

        if ($message) echo $message;

        echo $HTML->info_block('Placeholders',
            '<code>{{name}}</code> their contact name &middot; '
            .'<code>{{organisation}}</code> &middot; '
            .'<code>{{count}}</code> how many adverts they have &middot; '
            .'<code>{{deadline}}</code> the date set on the campaign &middot; '
            .'<code>{{link}}</code> their own check page &middot; '
            .'<code>{{no_response}}</code> the keep-or-delete sentence, from the campaign &middot; '
            .'<code>{{reply_to}}</code><br /><br />'
            .'Write HTML. Keep <code>{{link}}</code> somewhere obvious: the whole email is a request to '
            .'click it.');

        echo $Form->form_start();

        echo '<input type="hidden" name="templateID" value="'.(int) $editing['templateID'].'" />';

        echo cjs_ac_group_start('The email');

        echo $Form->text_field('templateSubject', 'Subject', $editing['templateSubject'], 'xl');

        /* false for the editor argument: this is HTML for an email, and the
           rich text editor rewrites it into markup Outlook handles worse. */
        $Form->hint('Plain HTML. The editor is deliberately off here.');
        echo $Form->textarea_field('templateBody', 'Body', $editing['templateBody'], 'xl', false);

        echo cjs_ac_group_end();

        echo $Form->submit_field('btnSubmit', 'Save copy', $app.'/templates/');

        echo $Form->form_end();

    } else {

        echo $HTML->title_panel(['heading' => $Lang->get('Email copy')], $CurrentUser);

        $HTML->main_panel_start();

        if ($message) echo $message;

        echo cjs_ac_instructions('The wording of every check email, editable here so a send never waits on '
                                .'a developer. The deadline, the keep-or-delete sentence and the reply-to '
                                .'address come from the campaign, not from this copy, so they do not need '
                                .'editing each time.');

        foreach ($directories as $dkey => $dlabel) {

            echo $HTML->heading2($dlabel);

            echo '<table>
                    <thead><tr><th>Which</th><th>Subject</th><th>Last changed</th><th></th></tr></thead>
                    <tbody>';

            foreach ($templates as $template) {

                if ($template['templateDirectory'] !== $dkey) continue;

                $label = isset($stages[$template['templateStage']])
                            ? $stages[$template['templateStage']]
                            : $template['templateStage'];

                $extra = '';

                if ($template['templateSection'] !== '') {
                    $section = CJS_Advert_Checks_Sections::get($template['templateSection']);
                    $extra   = cjs_ac_muted('only on '
                                 .($section ? $section['label'] : $template['templateSection']));
                }

                $changed = $template['templateUpdated']
                            ? PerchUtil::html(date('j M Y', strtotime($template['templateUpdated'])))
                              .cjs_ac_muted((string) $template['templateUpdatedBy'])
                            : cjs_ac_muted('never');

                echo '<tr>'
                   . '<td><a href="?edit='.(int) $template['templateID'].'" class="primary">'
                         .PerchUtil::html($label).'</a>'.$extra.'</td>'
                   . '<td>'.PerchUtil::html($template['templateSubject']).'</td>'
                   . '<td>'.$changed.'</td>'
                   . '<td class="action last">'
                         .'<a href="?edit='.(int) $template['templateID'].'" class="button button-small">'
                         .'Edit</a></td>'
                   . '</tr>';
            }

            echo '</tbody></table>';
        }
    }

    $HTML->main_panel_end();

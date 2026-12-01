<?php

/*
 * cjs_advert_checks - the public check page.
 *
 * One function for a page template to call:
 *
 *   <?php cjs_advert_check_page('training'); ?>
 *
 * It reads the token from the URL, renders the advertiser's own adverts
 * through the same display templates the site uses, and handles the confirm
 * and change-request posts. Everything else in here is private to it.
 *
 * The page writes to live advert rows - confirming rolls a check date forward
 * a year, and a voluntary organisation's search facets are editable here. So
 * every write is recorded against the campaign item, and nothing is written
 * for a token that is not current.
 */

    if (!function_exists('cjs_advert_checks_load')) {

        function cjs_advert_checks_load()
        {
            $dir = __DIR__;

            if (!class_exists('CJS_Advert_Checks'))           include_once($dir.'/CJS_Advert_Checks.class.php');
            if (!class_exists('CJS_Advert_Checks_Sections'))   include_once($dir.'/CJS_Advert_Checks.Sections.class.php');
            if (!class_exists('CJS_Advert_Checks_Campaign'))   include_once($dir.'/CJS_Advert_Checks.Campaign.class.php');
            if (!class_exists('CJS_Advert_Checks_Templates'))  include_once($dir.'/CJS_Advert_Checks.Templates.class.php');
            if (!class_exists('CJS_Advert_Checks_Mailer'))     include_once($dir.'/CJS_Advert_Checks.Mailer.class.php');
        }

        /*
         * The token from the URL. Perch pages carry it as a path variable, so
         * /training/advert-check/<token> arrives as perch_get('token'); the
         * query string is accepted too, for a link somebody has retyped.
         */
        function cjs_advert_check_token()
        {
            $token = perch_get('token');

            if (!$token && isset($_GET['token'])) $token = $_GET['token'];

            return is_string($token) ? trim($token) : '';
        }

        function cjs_advert_check_page($directory = 'training')
        {
            cjs_advert_checks_load();

            $token     = cjs_advert_check_token();
            $recipient = CJS_Advert_Checks::find_token($token);

            /*
             * One answer for every kind of miss - unknown token, wrong shape,
             * closed campaign, wrong directory. An advertiser gets somewhere
             * to go rather than a 404, and nothing leaks about which kind of
             * miss it was.
             */
            if (!$recipient || $recipient['campaignDirectory'] !== $directory) {
                echo cjs_advert_check_expired($directory);
                return;
            }

            $campaign = CJS_Advert_Checks::campaign($recipient['campaignID']);

            $notice = cjs_advert_check_handle_post($recipient, $campaign);

            CJS_Advert_Checks::record_view($recipient['recipientID']);

            $items = CJS_Advert_Checks_Campaign::items($recipient['campaignID'], $recipient['recipientID']);

            echo cjs_advert_check_render($recipient, $campaign, $items, $notice);
        }

        /* ------------------------------------------------------------ posts */

        /*
         * Confirm, ask for a change, say an advert has finished, or edit the
         * volunteering facets. Every action names the item, and the item is
         * re-read and checked against this token before anything is written -
         * so a hand-altered itemID cannot touch somebody else's advert.
         */
        function cjs_advert_check_handle_post($recipient, $campaign)
        {
            if (!isset($_POST['cjs_check_action'])) return '';

            $action = $_POST['cjs_check_action'];

            /* Confirm everything outstanding. */
            if ($action === 'confirm_all') {
                $items = CJS_Advert_Checks_Campaign::items($recipient['campaignID'], $recipient['recipientID']);
                $done  = 0;

                foreach ($items as $item) {
                    if ($item['itemState'] === 'pending' || $item['itemState'] === 'removed') {
                        if (CJS_Advert_Checks_Campaign::confirm($item['itemID'], 'page')) $done++;
                    }
                }

                return $done
                    ? cjs_advert_check_message('Thank you &mdash; '.$done.' advert'.($done === 1 ? '' : 's')
                                              .' confirmed for another year.', 'success')
                    : '';
            }

            $itemID = isset($_POST['itemID']) ? (int) $_POST['itemID'] : 0;
            $item   = $itemID ? CJS_Advert_Checks_Campaign::item($itemID) : false;

            /* The ownership check. */
            if (!is_array($item) || (int) $item['recipientID'] !== (int) $recipient['recipientID']) {
                return cjs_advert_check_message('We could not find that advert. Please try again.', 'error');
            }

            switch ($action) {

                case 'confirm':
                    CJS_Advert_Checks_Campaign::confirm($itemID, 'page');

                    return cjs_advert_check_message('Thank you &mdash; that advert is confirmed for another year.',
                                                    'success');

                case 'amend':
                    $note = isset($_POST['amendNote']) ? trim((string) $_POST['amendNote']) : '';

                    if ($note === '') {
                        return cjs_advert_check_message('Please tell us what needs changing.', 'error');
                    }

                    CJS_Advert_Checks_Campaign::request_amendment($itemID, $note, 'page');
                    cjs_advert_check_notify($recipient, $campaign, $item, $note);

                    return cjs_advert_check_message('Thank you &mdash; we have your changes and will see to '
                                                   .'them. We will leave the advert up meanwhile.', 'success');

                case 'withdraw':
                    CJS_Advert_Checks_Campaign::withdraw($itemID, 'page');
                    cjs_advert_check_notify($recipient, $campaign, $item,
                                            'Advertiser says this advert has finished and can come down.');

                    return cjs_advert_check_message('Thank you &mdash; we will take that one down.', 'success');

                case 'types':
                    return cjs_advert_check_save_types($item);
            }

            return '';
        }

        /*
         * The volunteering facets. These decide which searches a listing turns
         * up in, which is why the brief wanted them editable here rather than
         * described in a sentence asking people to write in.
         */
        function cjs_advert_check_save_types($item)
        {
            $section = CJS_Advert_Checks_Sections::get($item['itemSection']);

            if (!$section || !isset($section['types'])) return '';

            $DB     = PerchDB::fetch();
            $before = $DB->get_row('SELECT * FROM '.$section['table'].'
                                     WHERE '.$section['id'].' = '.(int) $item['advertID'].' LIMIT 1');

            if (!is_array($before)) return '';

            $update  = [];
            $changed = [];

            foreach ($section['types'] as $column => $label) {
                $now = !empty($_POST['types'][$column]) ? '1' : '0';

                $update[$column] = $now;

                if ((string) $before[$column] !== $now) {
                    $changed[] = ($now === '1' ? 'added ' : 'removed ').$label;
                }
            }

            if (!count($changed)) {
                return cjs_advert_check_message('Nothing changed there.', 'info');
            }

            $DB->update($section['table'], $update, $section['id'], (int) $item['advertID']);

            /* The audit trail. A page that writes to live search facets should
               leave a record of who changed what, even when the who is only
               "the advertiser, via their check link". */
            CJS_Advert_Checks_Campaign::note($item['itemID'],
                                             'Types changed via check page: '.implode(', ', $changed));

            return cjs_advert_check_message('Saved &mdash; '.implode(', ', $changed).'.', 'success');
        }

        /*
         * The change request, emailed to whoever is running the campaign with
         * the advert reference already in the subject. That is the whole point
         * of the box: a loose email to training@ has to be matched to a
         * listing by hand.
         */
        function cjs_advert_check_notify($recipient, $campaign, $item, $note)
        {
            $to      = CJS_Advert_Checks::amendment_recipient($campaign);
            $section = CJS_Advert_Checks_Sections::get($item['itemSection']);
            $label   = $section ? $section['label'] : $item['itemSection'];

            $subject = 'Advert check: change requested - '.$label.' #'.$item['advertID'];

            $body = "An advertiser has asked for a change through their check page.\n\n"
                  . "Advert:       ".$label." #".$item['advertID']."\n"
                  . "Title:        ".$item['advertTitle']."\n"
                  . "Organisation: ".$recipient['organisationName']." (#".$recipient['organisationID'].")\n"
                  . "From:         ".$recipient['recipientEmail']."\n"
                  . "Campaign:     ".$campaign['campaignLabel']."\n\n"
                  . "What they said:\n\n".$note."\n\n"
                  . "The advert is still outstanding on the campaign, so it will not be counted as "
                  . "confirmed until somebody actions this and ticks it off in the admin.\n";

            /* The From has to be on a domain Brevo signs for, so it is the
               campaign's own address; the Reply-To is the advertiser, so
               answering this email reaches the person who asked. */
            CJS_Advert_Checks_Mailer::notify($campaign['fromEmail'], $to,
                                             $recipient['recipientEmail'], $subject, $body);
        }

        /* ---------------------------------------------------------- render */

        function cjs_advert_check_render($recipient, $campaign, $items, $notice)
        {
            $API      = new PerchAPI(1.0, 'cjs_advert_checks');
            $Template = $API->get('Template');

            $intro = CJS_Advert_Checks_Templates::get($campaign['campaignDirectory'], 'page_intro');

            $deadline = CJS_Advert_Checks::is_empty_date($campaign['campaignDeadline'])
                            ? ''
                            : date('j F Y', strtotime($campaign['campaignDeadline']));

            $out = '<div class="textarea flow">';

            $name = trim((string) $recipient['recipientName']);

            if ($name === '') $name = trim((string) $recipient['organisationName']);

            $out .= '<h1>Please check your adverts</h1>';

            if ($name !== '') {
                $out .= '<p>'.htmlspecialchars($name, ENT_QUOTES, 'UTF-8').'</p>';
            }

            if (is_array($intro)) {
                $out .= CJS_Advert_Checks_Templates::render($intro['templateBody'], $campaign, $recipient, '');
            }

            if ($deadline !== '') {
                $out .= '<p><strong>Please do this by '.htmlspecialchars($deadline, ENT_QUOTES, 'UTF-8')
                      . '.</strong> '.CJS_Advert_Checks_Templates::no_response_sentence($campaign).'</p>';
            }

            $out .= '</div>';

            $out .= $notice;

            $outstanding = 0;

            foreach ($items as $item) {
                if ($item['itemState'] === 'pending') $outstanding++;
            }

            /*
             * Confirm all, at the top as well as the bottom. The worst
             * measured case is 70 adverts on one page, so somebody who has
             * read them should not have to scroll back up to say so.
             */
            if ($outstanding > 1) {
                $out .= cjs_advert_check_confirm_all($outstanding);
            }

            $sections_seen = [];

            foreach ($items as $item) {
                $out .= cjs_advert_check_item($Template, $recipient, $campaign, $item);

                $sections_seen[$item['itemSection']] = true;
            }

            if ($outstanding > 1) {
                $out .= cjs_advert_check_confirm_all($outstanding);
            }

            /* Any standing per-section block - the short-course bulk upload
               invitation is the one the brief asked be kept. */
            foreach (array_keys($sections_seen) as $key) {
                $block = CJS_Advert_Checks_Templates::get($campaign['campaignDirectory'], 'page_intro', $key);

                if (is_array($block)) {
                    $out .= '<div class="textarea flow"><h2>'
                          . htmlspecialchars($block['templateSubject'], ENT_QUOTES, 'UTF-8').'</h2>'
                          . CJS_Advert_Checks_Templates::render($block['templateBody'], $campaign, $recipient, '')
                          . '</div>';
                }
            }

            $out .= '<div class="textarea flow"><p>If you would rather just tell us, email '
                  . '<a href="mailto:'.htmlspecialchars(CJS_Advert_Checks::amendment_recipient($campaign), ENT_QUOTES, 'UTF-8').'">'
                  . htmlspecialchars(CJS_Advert_Checks::amendment_recipient($campaign), ENT_QUOTES, 'UTF-8')
                  . '</a> and quote the reference shown against each advert.</p></div>';

            return $out;
        }

        function cjs_advert_check_confirm_all($outstanding)
        {
            return '<div class="textarea flow"><form method="post" action="">'
                 . '<input type="hidden" name="cjs_check_action" value="confirm_all" />'
                 . '<button type="submit" class="button">Confirm all '.(int) $outstanding
                 . ' adverts are correct</button>'
                 . '</form></div>';
        }

        /*
         * One advert: the site's own display template, its reference, and the
         * actions. Rendering through the real template is what makes the page
         * accurate at the moment they read it rather than at the moment an
         * export ran.
         */
        function cjs_advert_check_item($Template, $recipient, $campaign, $item)
        {
            $section = CJS_Advert_Checks_Sections::get($item['itemSection']);

            if (!$section) return '';

            $DB  = PerchDB::fetch();
            $row = $DB->get_row('SELECT * FROM '.$section['table'].'
                                  WHERE '.$section['id'].' = '.(int) $item['advertID'].' LIMIT 1');

            $ref = htmlspecialchars($section['label'].' #'.$item['advertID'], ENT_QUOTES, 'UTF-8');

            if (!is_array($row)) {
                /* Same wrapper as a real advert, so a missing one still
                   separates from its neighbours rather than running into
                   them. */
                return '<div class="textarea flow advert-check-item"><p>'.$ref.' &mdash; this advert is '
                     . 'no longer on our system. Nothing for you to do.</p></div>';
            }

            /*
             * textarea flow, so the block gets the site's own margins and
             * padding, plus advert-check-item for the rule along the bottom.
             *
             * That rule is doing real work rather than decoration: an
             * advertiser with several adverts sees advert, reference, confirm
             * button and change box repeating down the page, and without a
             * line between them there is nothing to say whether a form
             * belongs to the advert above it or the one below.
             */
            $out = '<div class="textarea flow advert-check-item">';

            /* The advert as the site renders it. */
            $Template->set($section['template'], 'cjs');

            $fields = PerchUtil::json_safe_decode($row[$section['json']], true);

            if (!is_array($fields)) $fields = [];

            $out .= $Template->render(array_merge($fields, $row), true);

            /* Plain div: the outer block already carries textarea flow, and
               nesting them doubles the spacing. */
            $out .= '<div class="advert-check-actions">';

            /* p.help is the site's own muted paragraph - 80% size, mid
               colour. `quiet`, used in the first draft, is in neither the
               site CSS nor Perch's, so it rendered at full weight. */
            $out .= '<p class="help">Reference: '.$ref.'</p>';

            $live = CJS_Advert_Checks_Sections::live_url($section, $row);

            if ($live) {
                $out .= '<p><a href="'.htmlspecialchars($live, ENT_QUOTES, 'UTF-8').'">See it on the site</a></p>';
            }

            $out .= cjs_advert_check_state($item);

            if ($item['itemState'] === 'pending' || $item['itemState'] === 'amend'
                || $item['itemState'] === 'removed') {

                $out .= cjs_advert_check_actions($item, $section, $row);
            }

            $out .= '</div></div>';

            return $out;
        }

        function cjs_advert_check_state($item)
        {
            switch ($item['itemState']) {

                case 'confirmed':
                case 'relisted':
                    return '<p><strong>Confirmed'
                         . ($item['confirmedAt'] ? ' on '.date('j F Y', strtotime($item['confirmedAt'])) : '')
                         . '.</strong> Nothing more to do with this one.</p>';

                case 'amend':
                    return '<p><strong>You have asked us to change this one.</strong> We will see to it. '
                         . 'You can add to that below if you need to.</p>';

                case 'withdrawn':
                    return '<p><strong>You told us this one has finished.</strong> We will take it down.</p>';

                case 'removed':
                    return '<p><strong>This advert has been taken off the site</strong> because we did not '
                         . 'hear back. Confirm it below and it goes straight back up.</p>';
            }

            return '';
        }

        function cjs_advert_check_actions($item, $section, $row)
        {
            $id = (int) $item['itemID'];

            $out = '<form method="post" action="" class="flow">'
                 . '<input type="hidden" name="itemID" value="'.$id.'" />';

            if ($item['itemState'] === 'removed') {
                $out .= '<button type="submit" name="cjs_check_action" value="confirm" class="button">'
                      . 'Yes, put this back up</button>';
            } elseif ($item['itemState'] !== 'amend') {
                $out .= '<button type="submit" name="cjs_check_action" value="confirm" class="button">'
                      . 'This advert is correct</button>';
            }

            $out .= '</form>';

            /* The volunteering facets, where the section has them. */
            if (isset($section['types'])) {
                $out .= '<form method="post" action="" class="flow">'
                      . '<input type="hidden" name="itemID" value="'.$id.'" />'
                      . '<h3>What kind of volunteering do you offer?</h3>'
                      . '<p class="help">These decide which searches your listing appears in, so it is '
                      . 'worth getting right.</p>';

                foreach ($section['types'] as $column => $label) {
                    $checked = !empty($row[$column]) && (string) $row[$column] === '1' ? ' checked="checked"' : '';

                    $out .= '<p><label><input type="checkbox" name="types['.$column.']" value="1"'.$checked.' /> '
                          . htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</label></p>';
                }

                $out .= '<button type="submit" name="cjs_check_action" value="types" class="button">'
                      . 'Save what I offer</button></form>';
            }

            $out .= '<form method="post" action="" class="flow">'
                  . '<input type="hidden" name="itemID" value="'.$id.'" />'
                  . '<h3>Something needs changing?</h3>'
                  . '<p><label for="amend'.$id.'">Tell us what, and we will see to it.</label></p>'
                  . '<textarea id="amend'.$id.'" name="amendNote" rows="4" cols="50"></textarea>'
                  . '<p><button type="submit" name="cjs_check_action" value="amend" class="button">'
                  . 'Send us these changes</button></p>'
                  . '</form>';

            if ($item['itemState'] !== 'removed') {
                $out .= '<form method="post" action="">'
                      . '<input type="hidden" name="itemID" value="'.$id.'" />'
                      . '<p><button type="submit" name="cjs_check_action" value="withdraw" class="button">'
                      . 'This has finished &mdash; please take it down</button></p>'
                      . '</form>';
            }

            return $out;
        }

        /*
         * The site has one notice box, `.success` in assets/css/styles.css -
         * white with a dark border, so it reads as a notice whatever it says.
         * $kind is kept because the wording differs, not the box; inventing
         * check-success / check-error classes, as the first draft did, just
         * produced unstyled paragraphs.
         */
        function cjs_advert_check_message($text, $kind = 'info')
        {
            return '<div class="textarea flow"><div class="success"><p><strong>'
                 . $text.'</strong></p></div></div>';
        }

        function cjs_advert_check_expired($directory)
        {
            cjs_advert_checks_load();

            $address = $directory === 'volunteers'
                            ? 'amy@countryside-jobs.com'
                            : 'training@countryside-jobs.com';

            return '<div class="textarea flow">'
                 . '<h1>This link has expired</h1>'
                 . '<p>Check links work for as long as a round of checks is running, and then stop. '
                 . 'If you have had a reminder from us recently, try the link in the most recent email.</p>'
                 . '<p>Otherwise just email <a href="mailto:'.$address.'">'.$address.'</a> and we will '
                 . 'sort it out.</p>'
                 . '</div>';
        }
    }

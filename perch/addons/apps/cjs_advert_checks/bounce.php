<?php

/*
 * Brevo's bounce webhook.
 *
 * Register this URL in Brevo against the hard_bounce, soft_bounce and blocked
 * transactional events:
 *
 *   /perch/addons/apps/cjs_advert_checks/bounce.php?secret=SECRET
 *
 * A hard bounce stops the later stages for that address and puts it on the
 * campaign's exceptions screen, where somebody can chase by phone. Without
 * this the reminder and the follow-up would both go to an address that has
 * already been refused once, which is the fastest way to lose a sending
 * reputation and the slowest way to find out.
 *
 * The payload is Brevo's, which makes it untrusted input: nothing from it is
 * used except the address, and that is validated before it reaches a query.
 */

    include(__DIR__.'/_bootstrap.php');

    $raw     = file_get_contents('php://input');
    $payload = json_decode((string) $raw, true);

    if (!is_array($payload)) {
        http_response_code(400);
        echo 'Expected JSON';
        exit;
    }

    $email = isset($payload['email']) ? (string) $payload['email'] : '';
    $event = isset($payload['event']) ? (string) $payload['event'] : '';

    /* Only a refusal that will still be a refusal next time suppresses the
       address. A soft bounce is recorded against the send and otherwise left
       alone: the mailbox was probably just full, and the next stage is weeks
       away. */
    $hard = in_array($event, ['hard_bounce', 'blocked', 'spam', 'unsubscribed'], true);

    $done = CJS_Advert_Checks_Mailer::record_bounce($email, $hard);

    CJS_Advert_Checks::log('bounce webhook: '.$event.' for '
                          .(CJS_Advert_Checks::normalise_email($email) !== '' ? $email : '(no usable address)')
                          .($done ? ' - suppressed' : ''));

    http_response_code(200);
    echo "OK\n";

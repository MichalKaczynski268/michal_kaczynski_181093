<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/vendor/autoload.php';

function WyslijMailSmtp(string $do, string $temat, string $tresc, ?string $replyTo = null): bool
{
    require __DIR__ . '/cfg_mail.php';

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $mail_smtp_host;
        $mail->Port = $mail_smtp_port;
        $mail->SMTPAuth = false;
        $mail->SMTPAutoTLS = false;
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);

        $mail->setFrom($mail_od, $mail_od_nazwa);
        $mail->addAddress($do);
        if ($replyTo !== null) {
            $mail->addReplyTo($replyTo);
        }

        $mail->Subject = $temat;
        $mail->Body = $tresc;
        $mail->send();

        return true;
    } catch (Exception $e) {
        error_log('SMTP: ' . $e->getMessage());
        return false;
    }
}
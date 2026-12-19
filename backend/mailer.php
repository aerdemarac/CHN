<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../lib/PHPMailer/Exception.php';
require_once __DIR__ . '/../lib/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../lib/PHPMailer/SMTP.php';
require_once __DIR__ . '/env.php';

/**
 * Send an HTML email using SMTP settings from .env.
 */
function sendEmail(
    string $to,
    string $subject,
    string $body,
    string $plainText = '',
    bool $embedChnLogo = false
): bool {
    try {
        loadChnEnv();
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) (getenv('SMTP_HOST') ?: '');
        $mail->SMTPAuth = true;

        $mail->Username = (string) (getenv('SMTP_USERNAME') ?: '');
        $mail->Password = (string) (getenv('SMTP_PASSWORD') ?: '');

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) (getenv('SMTP_PORT') ?: 587);

        $mail->CharSet = 'UTF-8';

        $fromEmail = (string) (getenv('SMTP_FROM_EMAIL') ?: $mail->Username);
        $fromName = trim((string) getenv('SMTP_FROM_NAME'));
        if ($fromName === '' || strcasecmp($fromName, 'CHN Website') === 0) {
            $fromName = 'Cyprus Healthcare Network';
        }

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->AltBody = $plainText;

        // Embed the existing project logo so it does not depend on APP_URL.
        if ($embedChnLogo) {
            $logoPath = dirname(__DIR__) . '/assets/logos/chn-logo.png';
            if (is_readable($logoPath) && is_file($logoPath)) {
                $mail->addEmbeddedImage($logoPath, 'chn-logo', 'chn-logo.png', 'base64', 'image/png');
            } else {
                chnLogError('Mailer warning: CHN logo file is missing or unreadable.');
            }
        }

        $mail->send();

        return true;
    } catch (Throwable $e) {
        chnLogError('Mailer error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Build matching HTML and plain-text versions of a CHN email.
 */
function chnRenderEmail(
    string $name,
    string $subject,
    string $message,
    string $buttonLabel = '',
    string $buttonUrl = '',
    string $note = ''
): array {
    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $greeting = $name === '' ? 'Hello,' : "Hello {$name},";
    $safeGreeting = $escape($greeting);
    $safeSubject = $escape($subject);
    $safeMessage = $escape($message);
    $year = date('Y');

    $buttonHtml = '';
    $buttonText = '';
    if ($buttonLabel !== '' && $buttonUrl !== '') {
        $safeLabel = $escape($buttonLabel);
        $safeUrl = $escape($buttonUrl);
        $buttonHtml = <<<HTML
            <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                <tr>
                    <td align="center" bgcolor="#167D8D" style="background-color:#167D8D; border-radius:8px; mso-padding-alt:16px 24px;">
                        <a href="{$safeUrl}" style="display:inline-block; padding:16px 24px; mso-padding-alt:0; color:#FFFFFF; font-size:16px; line-height:20px; font-weight:600; text-decoration:none;">{$safeLabel}</a>
                    </td>
                </tr>
            </table>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#F4F7FA" style="margin-top:24px; width:100%; table-layout:fixed; border:1px solid #E2E8F0; background-color:#F4F7FA; border-radius:8px;">
                <tr>
                    <td style="padding:16px; font-size:14px; line-height:20px;">
                        <p style="margin:0 0 8px; color:#64748B;">You can also copy and paste this link into your browser.</p>
                        <a href="{$safeUrl}" style="color:#11626E; text-decoration:underline; overflow-wrap:anywhere; word-break:break-all;">{$safeUrl}</a>
                    </td>
                </tr>
            </table>
        HTML;
        $buttonText = "\n\n{$buttonLabel}\n{$buttonUrl}";
    }

    $noteHtml = $note === ''
        ? ''
        : '<p style="margin:16px 0 0; font-size:14px; line-height:20px; color:#64748B;">' . $escape($note) . '</p>';
    $noteText = $note === '' ? '' : "\n\n{$note}";

    $html = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <meta name="color-scheme" content="light">
            <title>{$safeSubject}</title>
        </head>
        <body style="margin:0; padding:0; background-color:#F4F7FA; color:#243447;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#F4F7FA" style="width:100%; background-color:#F4F7FA;">
                <tr>
                    <td align="center" style="padding:32px 12px;">
                        <!--[if mso]><table role="presentation" width="560" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#FFFFFF" style="width:100%; max-width:560px; background-color:#FFFFFF; border:1px solid #E2E8F0; border-top:4px solid #167D8D; border-radius:8px; box-shadow:0 4px 6px rgba(18,59,93,0.05); font-family:Inter,Arial,Helvetica,sans-serif;">
                            <tr>
                                <td style="padding:24px;">
                                    <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                        <tr>
                                            <td valign="middle" style="padding-right:16px; border-right:1px solid #E2E8F0;">
                                                <img src="cid:chn-logo" width="112" alt="CHN" style="display:block; width:112px; height:auto; border:0; color:#123B5D; font-size:20px; font-weight:600;">
                                            </td>
                                            <td valign="middle" style="padding-left:16px; color:#123B5D; font-size:14px; line-height:20px; font-weight:600;">Cyprus Health-Care Network</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:0 24px;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;">
                                        <tr>
                                            <td bgcolor="#123B5D" style="padding:24px; background-color:#123B5D; border-radius:8px;">
                                                <h1 style="margin:0; color:#FFFFFF; font-size:28px; line-height:36px; font-weight:600;">{$safeSubject}</h1>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:24px;">
                                    <p style="margin:0 0 8px; color:#123B5D; font-size:20px; line-height:28px; font-weight:600;">{$safeGreeting}</p>
                                    <p style="margin:0 0 16px; font-size:16px; line-height:24px; color:#243447;">{$safeMessage}</p>
                                    {$buttonHtml}
                                    {$noteHtml}
                                </td>
                            </tr>
                            <tr>
                                <td bgcolor="#F4F7FA" style="padding:16px 24px; background-color:#F4F7FA; border-top:1px solid #E2E8F0; border-radius:0 0 8px 8px;">
                                    <p style="margin:0 0 4px; color:#123B5D; font-size:14px; line-height:20px; font-weight:600;">The CHN Team</p>
                                    <p style="margin:0; color:#64748B; font-size:12px; line-height:16px;">&copy; {$year} Cyprus Health-Care Network</p>
                                </td>
                            </tr>
                        </table>
                        <!--[if mso]></td></tr></table><![endif]-->
                    </td>
                </tr>
            </table>
        </body>
        </html>
    HTML;

    return [$html, "{$greeting}\n\n{$subject}\n\n{$message}{$buttonText}{$noteText}\n\nThe CHN Team"];
}

/**
 * Send a branded email to a user row after the caller's changes have committed.
 */
function chnSendNotificationEmail(
    array $recipient,
    string $subject,
    string $message,
    ?string $path = null,
    string $buttonLabel = 'Open CHN portal',
    string $note = ''
): bool {
    $buttonUrl = '';
    if ($path !== null) {
        loadChnEnv();
        $appUrl = rtrim((string) (getenv('APP_URL') ?: 'https://localhost/CHN'), '/');
        $buttonUrl = $appUrl . '/' . $path;
    }

    $name = trim($recipient['name'] . ' ' . $recipient['surname']);
    [$html, $plainText] = chnRenderEmail($name, $subject, $message, $buttonLabel, $buttonUrl, $note);

    return sendEmail($recipient['email'], $subject, $html, $plainText, true);
}

/**
 * Build matching HTML and plain-text versions of a CHN 6-digit OTP verification email.
 *
 * @return array{0: string, 1: string}
 */
function chnRenderOtpEmail(
    string $name,
    string $subject,
    string $message,
    string $otpCode,
    string $note = ''
): array {
    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $greeting = $name === '' ? 'Hello,' : "Hello {$name},";
    $safeGreeting = $escape($greeting);
    $safeSubject = $escape($subject);
    $safeMessage = $escape($message);
    $digitsOnly = preg_replace('/\D/', '', $otpCode) ?? $otpCode;
    $formattedCode = strlen($digitsOnly) === 6
        ? substr($digitsOnly, 0, 3) . ' ' . substr($digitsOnly, 3, 3)
        : $digitsOnly;
    $safeCode = $escape($formattedCode);
    $year = date('Y');

    $noteHtml = $note === ''
        ? ''
        : '<p style="margin:16px 0 0; font-size:14px; line-height:20px; color:#64748B;">' . $escape($note) . '</p>';
    $noteText = $note === '' ? '' : "\n\n{$note}";

    $html = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <meta name="color-scheme" content="light">
            <title>{$safeSubject}</title>
        </head>
        <body style="margin:0; padding:0; background-color:#F4F7FA; color:#243447;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#F4F7FA" style="width:100%; background-color:#F4F7FA;">
                <tr>
                    <td align="center" style="padding:32px 12px;">
                        <!--[if mso]><table role="presentation" width="560" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#FFFFFF" style="width:100%; max-width:560px; background-color:#FFFFFF; border:1px solid #E2E8F0; border-top:4px solid #167D8D; border-radius:8px; box-shadow:0 4px 6px rgba(18,59,93,0.05); font-family:Inter,Arial,Helvetica,sans-serif;">
                            <tr>
                                <td style="padding:24px;">
                                    <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                        <tr>
                                            <td valign="middle" style="padding-right:16px; border-right:1px solid #E2E8F0;">
                                                <img src="cid:chn-logo" width="112" alt="CHN" style="display:block; width:112px; height:auto; border:0; color:#123B5D; font-size:20px; font-weight:600;">
                                            </td>
                                            <td valign="middle" style="padding-left:16px; color:#123B5D; font-size:14px; line-height:20px; font-weight:600;">Cyprus Health-Care Network</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:0 24px;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;">
                                        <tr>
                                            <td bgcolor="#123B5D" style="padding:24px; background-color:#123B5D; border-radius:8px;">
                                                <h1 style="margin:0; color:#FFFFFF; font-size:28px; line-height:36px; font-weight:600;">{$safeSubject}</h1>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:24px;">
                                    <p style="margin:0 0 8px; color:#123B5D; font-size:20px; line-height:28px; font-weight:600;">{$safeGreeting}</p>
                                    <p style="margin:0 0 20px; font-size:16px; line-height:24px; color:#243447;">{$safeMessage}</p>
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#F4F7FA" style="width:100%; background-color:#F4F7FA; border:1px solid #E2E8F0; border-radius:8px;">
                                        <tr>
                                            <td align="center" style="padding:20px 16px;">
                                                <p style="margin:0 0 6px; font-size:12px; line-height:16px; letter-spacing:1px; text-transform:uppercase; color:#64748B; font-weight:600;">Verification Code</p>
                                                <p style="margin:0; font-family:'Courier New',Courier,monospace; font-size:32px; line-height:40px; letter-spacing:6px; font-weight:700; color:#123B5D;">{$safeCode}</p>
                                            </td>
                                        </tr>
                                    </table>
                                    {$noteHtml}
                                </td>
                            </tr>
                            <tr>
                                <td bgcolor="#F4F7FA" style="padding:16px 24px; background-color:#F4F7FA; border-top:1px solid #E2E8F0; border-radius:0 0 8px 8px;">
                                    <p style="margin:0 0 4px; color:#123B5D; font-size:14px; line-height:20px; font-weight:600;">The CHN Team</p>
                                    <p style="margin:0; color:#64748B; font-size:12px; line-height:16px;">&copy; {$year} Cyprus Health-Care Network</p>
                                </td>
                            </tr>
                        </table>
                        <!--[if mso]></td></tr></table><![endif]-->
                    </td>
                </tr>
            </table>
        </body>
        </html>
    HTML;

    $plainText = "{$greeting}\n\n{$subject}\n\n{$message}\n\nVerification code: {$digitsOnly}{$noteText}\n\nThe CHN Team";

    return [$html, $plainText];
}

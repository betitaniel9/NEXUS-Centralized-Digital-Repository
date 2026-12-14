<?php
/**
 * Password reset email (HTML). Inline styles only: email apps ignore <style> blocks and classes.
 * @var string $name    first name
 * @var string $link    reset-password/{token}
 * @var int    $minutes how long the link works
 */
?>
<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:0;background:#eef1f4;font-family:Arial,Helvetica,sans-serif;color:#1d2a33;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f4;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background:#0C3347;padding:22px 28px;color:#ffffff;">
                            <p style="margin:0;font-size:12px;letter-spacing:2px;color:#4cc7f2;font-weight:bold;">CICS NEXUS</p>
                            <p style="margin:6px 0 0;font-size:20px;font-weight:bold;">Reset your password</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:26px 28px;font-size:15px;line-height:1.6;">
                            <p style="margin:0 0 14px;">Hi <?= esc($name) ?>,</p>
                            <p style="margin:0 0 22px;">Someone (hopefully you) asked to reset the password for your CICS NEXUS account. Click the button to choose a new one.</p>
                            <p style="margin:0 0 22px;text-align:center;">
                                <a href="<?= esc($link, 'attr') ?>" style="display:inline-block;background:#e2a50c;color:#0C3347;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:8px;">Choose a new password</a>
                            </p>
                            <p style="margin:0 0 8px;font-size:13px;color:#6b7680;">This link works once and expires in <?= (int) $minutes ?> minutes. If the button doesn't work, copy this address into your browser:</p>
                            <p style="margin:0 0 22px;font-size:12px;word-break:break-all;"><a href="<?= esc($link, 'attr') ?>" style="color:#1d86c2;"><?= esc($link) ?></a></p>
                            <p style="margin:0;font-size:13px;color:#6b7680;">Didn't ask for this? Ignore this email. Your password stays the same.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:14px 28px;background:#f5f8fa;font-size:12px;color:#6b7680;">College of Informatics and Computing Sciences · Student Council</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * E-mail sablonok a kwiz.hu megjelenésében (táblázatos, inline stílusú HTML).
 * A színek a frontend app.css témájából származnak (törtfehér alap, tinta szöveg,
 * lime akcent és olív zöld, meleg pacás háttér).
 */
final class MailTemplates
{
    /**
     * Házi feladat e-mail HTML változata.
     *
     * @param array{recipientName?: string, quizTitle: string, hostName: string, joinUrl: string, joinCode: string, deadline?: ?string} $data
     */
    public static function homeworkHtml(array $data): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $recipient = trim((string) ($data['recipientName'] ?? ''));
        $greeting = $recipient !== '' ? 'Szia ' . $e($recipient) . '!' : 'Szia!';
        $quizTitle = $e((string) $data['quizTitle']);
        $hostName = $e((string) $data['hostName']);
        $joinUrlEsc = $e((string) $data['joinUrl']);
        $joinCode = $e((string) $data['joinCode']);
        $deadlineRaw = $data['deadline'] ?? null;
        $deadline = $deadlineRaw !== null && trim((string) $deadlineRaw) !== '' ? $e((string) $deadlineRaw) : null;
        $preheader = $e('Házi feladat: ' . (string) $data['quizTitle']);

        $codePadBottom = $deadline !== null ? '10px' : '16px';
        $deadlineRow = '';
        if ($deadline !== null) {
            $deadlineRow = <<<HTML
                    <tr>
                      <td style="padding:10px 18px 16px 18px;border-top:1px solid #d8ec8e;font-family:'Outfit','Segoe UI',Arial,sans-serif;">
                        <span style="display:block;font-size:11px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#55690f;">Határidő</span>
                        <span style="display:block;margin-top:3px;font-size:16px;line-height:1.3;font-weight:700;color:#241f2b;">{$deadline}</span>
                      </td>
                    </tr>
HTML;
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="hu">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>Házi feladat – {$quizTitle}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4eee0;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">{$preheader}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4eee0;background-image:radial-gradient(circle at 8% 6%, #f3b067 0, rgba(243,176,103,0) 38%), radial-gradient(circle at 94% 10%, #a2dcdd 0, rgba(162,220,221,0) 36%), radial-gradient(circle at 86% 96%, #c3e05c 0, rgba(195,224,92,0) 36%), radial-gradient(circle at 6% 94%, #f9cf9a 0, rgba(249,207,154,0) 34%);">
  <tr>
    <td align="center" style="padding:32px 12px;">
      <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">
        <tr>
          <td align="center" style="padding:0 0 20px 0;font-family:'Arial Black',Arial,sans-serif;font-size:34px;line-height:1;font-weight:900;font-style:italic;letter-spacing:-1px;color:#241f2b;">
            kwiz<span style="color:#6f8a13;">.hu</span>
          </td>
        </tr>
        <tr>
          <td style="background-color:#fffdf7;border:2px solid #e3dac6;border-radius:28px;padding:34px 32px 30px 32px;font-family:'Outfit','Segoe UI',Arial,sans-serif;color:#241f2b;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
              <tr>
                <td style="padding:0 0 14px 0;">
                  <span style="display:inline-block;background-color:#d8ec8e;color:#241f2b;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:12px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase;padding:6px 12px;border-radius:999px;">Házi feladat</span>
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 12px 0;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:30px;line-height:1.15;font-weight:800;letter-spacing:-0.5px;color:#241f2b;">
                  {$quizTitle}
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 18px 0;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:17px;line-height:1.55;color:#473f53;">
                  {$greeting}<br>
                  <strong style="color:#241f2b;">{$hostName}</strong> házi feladatot adott fel neked a kwiz.hu-n. Nyisd meg a linket, írd be a belépőkódot, és oldd meg a kvízt.
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 22px 0;">
                  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f6fbdc;border:2px solid #d8ec8e;border-radius:18px;">
                    <tr>
                      <td style="padding:16px 18px 4px 18px;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:11px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#55690f;">Belépőkód</td>
                    </tr>
                    <tr>
                      <td style="padding:0 18px {$codePadBottom} 18px;font-family:'Courier New',Courier,monospace;font-size:34px;line-height:1;font-weight:700;letter-spacing:8px;color:#241f2b;">{$joinCode}</td>
                    </tr>
{$deadlineRow}
                  </table>
                </td>
              </tr>
              <tr>
                <td align="center" style="padding:0 0 18px 0;">
                  <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                      <td align="center" bgcolor="#b3d63c" style="background-color:#b3d63c;border:2px solid #241f2b;border-radius:14px;">
                        <a href="{$joinUrlEsc}" target="_blank" style="display:inline-block;padding:15px 28px;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:18px;line-height:1.1;font-weight:800;color:#241f2b;text-decoration:none;">Házi feladat megnyitása &rarr;</a>
                      </td>
                    </tr>
                  </table>
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 4px 0;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.5;color:#5a5266;">
                  Vagy másold be a böngésződbe ezt a címet:
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 22px 0;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.5;word-break:break-all;">
                  <a href="{$joinUrlEsc}" target="_blank" style="color:#55690f;font-weight:700;">{$joinUrlEsc}</a>
                </td>
              </tr>
              <tr>
                <td style="border-top:1px solid #e3dac6;padding:16px 0 0 0;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.55;color:#5a5266;">
                  A kvíz a határidő lejártáig tölthető ki. Ha nem neked szól ez a levél, hagyd figyelmen kívül.
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td align="center" style="padding:20px 8px 0 8px;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:12px;line-height:1.5;color:#5a5266;">
            kwiz.hu – kvízkészítő és hosztoló platform
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;
    }

    /**
     * Házi feladat e-mail egyszerű szöveges változata (HTML nélküli kliensekhez).
     *
     * @param array{recipientName?: string, quizTitle: string, hostName: string, joinUrl: string, joinCode: string, deadline?: ?string} $data
     */
    public static function homeworkText(array $data): string
    {
        $recipient = trim((string) ($data['recipientName'] ?? ''));
        $lines = [];
        $lines[] = $recipient !== '' ? 'Szia ' . $recipient . '!' : 'Szia!';
        $lines[] = '';
        $lines[] = (string) $data['hostName'] . ' házi feladatot adott fel neked a kwiz.hu-n.';
        $lines[] = '';
        $lines[] = 'Kvíz: ' . (string) $data['quizTitle'];
        $lines[] = 'Belépőkód: ' . (string) $data['joinCode'];
        $deadline = $data['deadline'] ?? null;
        if ($deadline !== null && trim((string) $deadline) !== '') {
            $lines[] = 'Határidő: ' . (string) $deadline;
        }
        $lines[] = '';
        $lines[] = 'Házi feladat megnyitása: ' . (string) $data['joinUrl'];
        $lines[] = '';
        $lines[] = 'A kvíz a határidő lejártáig tölthető ki. Ha nem neked szól ez a levél, hagyd figyelmen kívül.';
        $lines[] = '';
        $lines[] = 'kwiz.hu – kvízkészítő és hosztoló platform';

        return implode("\n", $lines) . "\n";
    }
}

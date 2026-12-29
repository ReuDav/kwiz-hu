<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * E-mail sablonok a kwiz.hu megjelenésében (táblázatos, inline stílusú HTML).
 * A színek a frontend app.css témájából származnak (törtfehér alap, tinta szöveg,
 * lime akcent). A lábléc háttere a navigációs sáv színével egyezik (#f8fafc).
 * Nincs gradiens: lapos színek, egy accent, egy elsődleges művelet.
 */
final class MailTemplates
{
    /** A navigációs sáv háttere (slate-50). */
    private const FOOTER_BG = '#f8fafc';

    /**
     * Házi feladat e-mail HTML változata.
     *
     * @param array{recipientName?: string, quizTitle: string, hostName: string, joinUrl: string, joinCode: string, opensAt?: ?string, deadline?: ?string, retryCount?: int} $data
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
        $opensAt = trim((string) ($data['opensAt'] ?? ''));
        $deadline = trim((string) ($data['deadline'] ?? ''));
        $retryCount = max(0, (int) ($data['retryCount'] ?? 0));
        $preheader = $e('Házi feladat: ' . (string) $data['quizTitle']);

        $windowLabel = '';
        if ($opensAt !== '' && $deadline !== '') {
            $windowLabel = $opensAt . ' – ' . $deadline;
        } elseif ($deadline !== '') {
            $windowLabel = $deadline;
        } elseif ($opensAt !== '') {
            $windowLabel = $opensAt . '-tól';
        }

        $infoRows = [];
        $infoRows[] = [
            'label' => 'Belépőkód',
            'value' => $joinCode,
            'mono' => true,
        ];
        if ($windowLabel !== '') {
            $infoRows[] = [
                'label' => $opensAt !== '' && $deadline !== '' ? 'Kitölthető' : ($deadline !== '' ? 'Határidő' : 'Kezdés'),
                'value' => $e($windowLabel),
                'mono' => false,
            ];
        }
        if ($retryCount > 0) {
            $infoRows[] = [
                'label' => 'Újrapróbálkozás',
                'value' => $e('5 rossz válasz után 1 elhibázott kérdést újrapróbálhatsz (legfeljebb ' . $retryCount . ' alkalommal).'),
                'mono' => false,
            ];
        }

        $infoHtml = '';
        $lastIdx = count($infoRows) - 1;
        foreach ($infoRows as $idx => $row) {
            $border = $idx < $lastIdx ? 'border-top:1px solid #d8ec8e;' : '';
            $valueStyle = $row['mono']
                ? "font-family:'Courier New',Courier,monospace;font-size:32px;line-height:1.05;font-weight:700;letter-spacing:8px;color:#241f2b;"
                : "font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:16px;line-height:1.4;font-weight:700;color:#241f2b;";
            $padTop = $idx === 0 ? '14px' : '12px';
            $padBottom = $idx === $lastIdx ? '16px' : '10px';
            $infoHtml .= <<<HTML
                    <tr>
                      <td style="padding:{$padTop} 18px 3px 18px;{$border}font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:11px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#55690f;">{$row['label']}</td>
                    </tr>
                    <tr>
                      <td style="padding:0 18px {$padBottom} 18px;{$valueStyle}">{$row['value']}</td>
                    </tr>
HTML;
        }

        $note = $retryCount > 0
            ? 'A kvíz a kitölthető időszakban tölthető ki. Ha egy kérdést elhibázol, minden 5 rossz válasz után újrapróbálhatod a legrégebben elhibázott kérdést – a pontszámod nem nő vele.'
            : 'A kvíz a kitölthető időszakban tölthető ki. Ha nem neked szól ez a levél, hagyd figyelmen kívül.';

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
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4eee0;">
  <tr>
    <td align="center" style="padding:32px 12px 24px 12px;">
      <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">
        <tr>
          <td align="center" style="padding:0 0 20px 0;font-family:'Arial Black',Arial,sans-serif;font-size:34px;line-height:1;font-weight:900;font-style:italic;letter-spacing:-1px;color:#241f2b;">
            kwiz<span style="color:#6f8a13;">.hu</span>
          </td>
        </tr>
        <tr>
          <td style="background-color:#fffdf7;border:2px solid #e3dac6;border-radius:24px;padding:32px;font-family:'Outfit','Segoe UI',Arial,sans-serif;color:#241f2b;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
              <tr>
                <td style="padding:0 0 14px 0;">
                  <span style="display:inline-block;background-color:#d8ec8e;color:#241f2b;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:12px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase;padding:6px 12px;border-radius:999px;">Házi feladat</span>
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 12px 0;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:28px;line-height:1.15;font-weight:800;letter-spacing:-0.5px;color:#241f2b;">
                  {$quizTitle}
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 18px 0;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:16px;line-height:1.55;color:#473f53;">
                  {$greeting}<br>
                  <strong style="color:#241f2b;">{$hostName}</strong> házi feladatot adott fel neked a kwiz.hu-n. Nyisd meg a linket, írd be a belépőkódot, és oldd meg a kvízt.
                </td>
              </tr>
              <tr>
                <td style="padding:0 0 22px 0;">
                  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f6fbdc;border:2px solid #d8ec8e;border-radius:16px;">
{$infoHtml}
                  </table>
                </td>
              </tr>
              <tr>
                <td align="center" style="padding:0 0 18px 0;">
                  <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                      <td align="center" bgcolor="#b3d63c" style="background-color:#b3d63c;border:2px solid #241f2b;border-radius:12px;">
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
                  {$e($note)}
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td align="center" style="background-color:#f8fafc;border-top:1px solid #cbd5e1;padding:20px 12px;font-family:'Outfit','Segoe UI',Arial,sans-serif;font-size:12px;line-height:1.5;color:#5a5266;">
      kwiz.hu – kvízkészítő és hosztoló platform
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
     * @param array{recipientName?: string, quizTitle: string, hostName: string, joinUrl: string, joinCode: string, opensAt?: ?string, deadline?: ?string, retryCount?: int} $data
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
        $opensAt = trim((string) ($data['opensAt'] ?? ''));
        $deadline = trim((string) ($data['deadline'] ?? ''));
        if ($opensAt !== '' && $deadline !== '') {
            $lines[] = 'Kitölthető: ' . $opensAt . ' – ' . $deadline;
        } elseif ($deadline !== '') {
            $lines[] = 'Határidő: ' . $deadline;
        } elseif ($opensAt !== '') {
            $lines[] = 'Kezdés: ' . $opensAt;
        }
        $retryCount = max(0, (int) ($data['retryCount'] ?? 0));
        if ($retryCount > 0) {
            $lines[] = 'Újrapróbálkozás: 5 rossz válasz után 1 elhibázott kérdés újrapróbálható (legfeljebb ' . $retryCount . ' alkalommal).';
        }
        $lines[] = '';
        $lines[] = 'Házi feladat megnyitása: ' . (string) $data['joinUrl'];
        $lines[] = '';
        $lines[] = $retryCount > 0
            ? 'A kvíz a kitölthető időszakban tölthető ki. Ha egy kérdést elhibázol, minden 5 rossz válasz után újrapróbálhatod a legrégebben elhibázott kérdést – a pontszámod nem nő vele.'
            : 'A kvíz a kitölthető időszakban tölthető ki. Ha nem neked szól ez a levél, hagyd figyelmen kívül.';
        $lines[] = '';
        $lines[] = 'kwiz.hu – kvízkészítő és hosztoló platform';

        return implode("\n", $lines) . "\n";
    }
}

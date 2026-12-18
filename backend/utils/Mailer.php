<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Egyszerű levélküldő natív PHP-val.
 * - smtp: SMTP szerver (jelszó-visszaállításhoz élesben)
 * - log: a levelet fájlba írja a backend/storage/mails mappába (helyi fejlesztéshez)
 */
final class Mailer
{
    public static function send(string $toEmail, string $toName, string $subject, string $body): bool
    {
        $driver = strtolower((string) config('mail.driver', 'log'));
        if ($driver === 'smtp') {
            try {
                return self::sendSmtp($toEmail, $toName, $subject, $body);
            } catch (Throwable $e) {
                error_log('[Wayground Mailer] SMTP hiba: ' . $e->getMessage());
                return false;
            }
        }
        return self::writeLog($toEmail, $toName, $subject, $body);
    }

    private static function writeLog(string $toEmail, string $toName, string $subject, string $body): bool
    {
        $dir = dirname(__DIR__) . '/storage/mails';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log('[Wayground Mailer] Nem sikerült létrehozni a mappát: ' . $dir);
            return false;
        }
        $file = $dir . '/' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.txt';
        $content = "To: {$toName} <{$toEmail}>\n"
            . "From: " . config('mail.from_name', 'Kvízpad') . " <" . config('mail.from', 'noreply@kvizpad.local') . ">\n"
            . "Subject: {$subject}\n"
            . "Date: " . gmdate('r') . "\n\n"
            . $body . "\n";
        return @file_put_contents($file, $content) !== false;
    }

    private static function sendSmtp(string $toEmail, string $toName, string $subject, string $body): bool
    {
        $host = (string) config('mail.host', '');
        $port = (int) config('mail.port', 587);
        $secure = strtolower((string) config('mail.secure', 'tls'));
        $user = (string) config('mail.user', '');
        $pass = (string) config('mail.pass', '');
        $from = (string) config('mail.from', 'noreply@kvizpad.local');
        $fromName = (string) config('mail.from_name', 'Kvízpad');

        if ($host === '') {
            throw new RuntimeException('A MAIL_HOST nincs beállítva.');
        }

        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $sock = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
        if ($sock === false) {
            throw new RuntimeException("Nem sikerült kapcsolódni: {$errstr} ({$errno})");
        }
        stream_set_timeout($sock, 15);

        $read = static function () use ($sock): string {
            $response = '';
            while (($line = fgets($sock, 515)) !== false) {
                $response .= $line;
                if (strlen($line) < 4 || $line[3] !== '-') {
                    break;
                }
            }
            return trim($response);
        };
        $expect = static function (string $response, array $codes, string $step): void {
            $code = substr($response, 0, 3);
            if (!in_array($code, $codes, true)) {
                throw new RuntimeException("Váratlan SMTP válasz ({$step}): {$response}");
            }
        };
        $cmd = static function (string $line) use ($sock): void {
            fwrite($sock, $line . "\r\n");
        };

        $expect($read(), ['220'], 'connect');
        $helo = 'EHLO localhost';
        $cmd($helo);
        $expect($read(), ['250'], 'EHLO');

        if ($secure === 'tls') {
            $cmd('STARTTLS');
            $expect($read(), ['220'], 'STARTTLS');
            if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('A TLS kapcsolat nem indult el.');
            }
            $cmd($helo);
            $expect($read(), ['250'], 'EHLO (TLS)');
        }

        if ($user !== '') {
            $cmd('AUTH LOGIN');
            $expect($read(), ['334'], 'AUTH LOGIN');
            $cmd(base64_encode($user));
            $expect($read(), ['334'], 'AUTH user');
            $cmd(base64_encode($pass));
            $expect($read(), ['235'], 'AUTH pass');
        }

        $cmd('MAIL FROM:<' . $from . '>');
        $expect($read(), ['250'], 'MAIL FROM');
        $cmd('RCPT TO:<' . $toEmail . '>');
        $expect($read(), ['250', '251'], 'RCPT TO');
        $cmd('DATA');
        $expect($read(), ['354'], 'DATA');

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $headers = [
            'Date: ' . gmdate('r'),
            'From: ' . $encodedFromName . ' <' . $from . '>',
            'To: <' . $toEmail . '>',
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        // Pont-stuffing sor elején
        $data = preg_replace('/^\./m', '..', $data) ?? $data;
        fwrite($sock, $data);
        $cmd('.');
        $expect($read(), ['250'], 'DATA end');
        $cmd('QUIT');
        @fclose($sock);
        return true;
    }
}

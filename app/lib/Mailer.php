<?php
declare(strict_types=1);

final class Mailer
{
    /**
     * Send one email. Returns true on success.
     * $opts: reply_to, tag
     */
    public static function send(string $to, string $subject, string $html, string $text, array $opts = []): bool
    {
        if (config('mail_driver') === 'log') {
            return self::log($to, $subject, $html, $text, $opts);
        }

        $payload = [
            'From'          => config('postmark.from'),
            'To'            => $to,
            'Subject'       => $subject,
            'HtmlBody'      => $html,
            'TextBody'      => $text,
            'MessageStream' => config('postmark.message_stream', 'outbound'),
            'TrackOpens'    => false,
        ];
        if (!empty($opts['reply_to'])) {
            $payload['ReplyTo'] = $opts['reply_to'];
        }
        if (!empty($opts['tag'])) {
            $payload['Tag'] = $opts['tag'];
        }
        if (!empty($opts['headers'])) {
            $payload['Headers'] = array_map(fn ($k, $v) => ['Name' => $k, 'Value' => $v], array_keys($opts['headers']), $opts['headers']);
        }

        $ch = curl_init('https://api.postmarkapp.com/email');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'X-Postmark-Server-Token: ' . config('postmark.server_token'),
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);
        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($status !== 200) {
            log_line('mail', "FAILED to=$to status=$status err=$err body=" . substr($body, 0, 300));
            return false;
        }
        log_line('mail', "sent to=$to subject=" . $subject);
        return true;
    }

    private static function log(string $to, string $subject, string $html, string $text, array $opts): bool
    {
        $file = storage_path('mail/' . gmdate('Ymd-His') . '-' . random_token(3) . '.json');
        file_put_contents($file, json_encode(compact('to', 'subject', 'text', 'html', 'opts'), JSON_PRETTY_PRINT));
        return true;
    }

    /** Wrap body HTML in the shared email layout. */
    public static function layout(string $inner, string $footer = ''): string
    {
        return render_partial('emails/layout', ['inner' => $inner, 'footer' => $footer]);
    }
}

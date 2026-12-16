<?php
declare(strict_types=1);

/** One place that talks to the language model and returns JSON. */
final class Ai
{
    public static function available(): bool
    {
        return self::key() !== '' || getenv('SLICKIFY_FAKE_AI') || getenv('SLICKIFY_FAKE_AI_HELP') || getenv('SLICKIFY_FAKE_AI_COMPANION');
    }

    public static function key(): string
    {
        return (string) config('transcription.openai_api_key', '');
    }

    /**
     * @param string $fakeEnv environment variable that, when set (tests), is returned instead of calling the model
     */
    public static function json(string $system, string $user, string $fakeEnv = 'SLICKIFY_FAKE_AI', int $timeout = 60): array
    {
        if ($fake = getenv($fakeEnv)) {
            return json_decode($fake, true) ?: [];
        }
        if (self::key() === '') {
            throw new PermanentJobFailure('No OpenAI API key configured');
        }
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . self::key()],
            CURLOPT_POSTFIELDS     => json_encode([
                'model'           => (string) config('ai.model', 'gpt-5.6-luna'),
                'response_format' => ['type' => 'json_object'],
                'messages'        => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
            ]),
        ]);
        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status !== 200) {
            $msg = "AI request failed (HTTP $status): " . substr($body, 0, 300);
            throw $status >= 400 && $status < 500 && $status !== 429 ? new PermanentJobFailure($msg) : new RuntimeException($msg);
        }
        $content = json_decode($body, true)['choices'][0]['message']['content'] ?? '';
        return json_decode((string) $content, true) ?: [];
    }

    /** A plain-text reply for a conversation. $messages: [['role' => 'system'|'user'|'assistant', 'content' => '...'], ...] */
    public static function text(array $messages, string $fakeEnv = 'SLICKIFY_FAKE_AI_COMPANION', int $timeout = 45): string
    {
        if (($fake = getenv($fakeEnv)) !== false && $fake !== '') {
            return $fake;
        }
        $json = self::post('https://api.openai.com/v1/chat/completions', [
            'model'    => (string) config('companion.text_model', config('ai.model', 'gpt-5.6-luna')),
            'messages' => $messages,
        ], $timeout);
        return trim((string) ($json['choices'][0]['message']['content'] ?? ''));
    }

    /** POST JSON to OpenAI and return the decoded reply, or throw. */
    public static function post(string $url, array $body, int $timeout = 30, array $extraHeaders = []): array
    {
        if (self::key() === '') {
            throw new PermanentJobFailure('No OpenAI API key configured');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json', 'Authorization: Bearer ' . self::key()], $extraHeaders),
            CURLOPT_POSTFIELDS     => json_encode($body),
        ]);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status !== 200) {
            $msg = "AI request failed (HTTP $status): " . substr($raw, 0, 300);
            throw $status >= 400 && $status < 500 && $status !== 429 ? new PermanentJobFailure($msg) : new RuntimeException($msg);
        }
        return json_decode($raw, true) ?: [];
    }
}

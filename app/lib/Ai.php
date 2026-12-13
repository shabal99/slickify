<?php
declare(strict_types=1);

/** One place that talks to the language model and returns JSON. */
final class Ai
{
    public static function available(): bool
    {
        return self::key() !== '' || getenv('SLICKIFY_FAKE_AI') || getenv('SLICKIFY_FAKE_AI_HELP');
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
}

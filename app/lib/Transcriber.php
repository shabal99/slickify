<?php
declare(strict_types=1);

/** Speech to text through OpenAI's audio transcription endpoint. The audio file is always kept. */
final class Transcriber
{
    public static function transcribe(int $answerId): void
    {
        $answer = one('SELECT * FROM answers WHERE id = ?', [$answerId]);
        if (!$answer || !$answer['audio_path']) {
            throw new PermanentJobFailure('Answer or audio missing');
        }
        $key = (string) config('transcription.openai_api_key', '');
        if ($key === '') {
            throw new PermanentJobFailure('No transcription API key configured; audio kept without a transcript');
        }
        $stored = storage_path($answer['audio_path']);
        $file = tempnam(sys_get_temp_dir(), 'slkaud');
        file_put_contents($file, Crypto::decBytes((string) file_get_contents($stored)));
        register_shutdown_function(fn () => is_file($file) && unlink($file));
        $mime = one("SELECT mime FROM media WHERE answer_id = ? AND kind = 'audio' LIMIT 1", [$answerId])['mime'] ?? 'audio/webm';

        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $key],
            CURLOPT_POSTFIELDS     => [
                'file'            => new CURLFile($file, $mime, basename($stored)),
                'model'           => (string) config('transcription.model', 'gpt-transcribe'),
            ],
        ]);
        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode($body, true);
        if ($status !== 200 || !isset($json['text'])) {
            $msg = "Transcription failed (HTTP $status): " . substr($body, 0, 300);
            throw $status >= 400 && $status < 500 && $status !== 429 ? new PermanentJobFailure($msg) : new RuntimeException($msg);
        }
        q("UPDATE answers SET text_raw = ?, transcript_status = 'done' WHERE id = ?", [enc(trim($json['text'])), $answerId]);
        Protect::autoMask($answerId);
        Facts::queue($answerId);
        Achievements::check((int) $answer['storyteller_id']);
        FollowUps::queue($answerId);
    }
}

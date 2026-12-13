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
        $file = storage_path($answer['audio_path']);
        $mime = one("SELECT mime FROM media WHERE answer_id = ? AND kind = 'audio' LIMIT 1", [$answerId])['mime'] ?? 'audio/webm';

        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $key],
            CURLOPT_POSTFIELDS     => [
                'file'            => new CURLFile($file, $mime, basename($file)),
                'model'           => (string) config('transcription.model', 'whisper-1'),
                'response_format' => 'json',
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
        q("UPDATE answers SET text_raw = ?, transcript_status = 'done' WHERE id = ?", [trim($json['text']), $answerId]);
    }
}

<?php
declare(strict_types=1);

final class Answers
{
    public const MAX_UPLOAD_BYTES = 25 * 1024 * 1024;

    private const AUDIO_EXT = [
        'audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3',
        'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/m4a' => 'm4a', 'audio/aac' => 'aac',
        'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'video/webm' => 'webm',
    ];
    private const IMAGE_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/heic' => 'heic'];

    /** $extra: title and era, for stories told without a question. */
    public static function addText(array $st, ?int $questionId, ?int $sendId, string $channel, string $text, float $confidence = 1.0, array $extra = []): int
    {
        $id = insert('answers', encrypt_story_fields($extra) + [
            'storyteller_id'   => $st['id'],
            'question_id'      => $questionId,
            'send_id'          => $sendId,
            'channel'          => $channel,
            'text_raw'         => enc($text),
            'match_confidence' => $confidence,
        ]);
        self::touch($st);
        if (mb_strlen(trim($text)) > 0) {
            Protect::autoMask($id);
            Facts::queue($id);
            FollowUps::queue($id);
        }
        return $id;
    }

    /** Store audio and queue transcription. $bytes is the raw file content. */
    public static function addVoice(array $st, ?int $questionId, ?int $sendId, string $bytes, string $mime, array $extra = []): int
    {
        $mime = strtolower(explode(';', $mime)[0]);
        $ext = self::AUDIO_EXT[$mime] ?? null;
        if ($ext === null) {
            throw new InvalidArgumentException('Unsupported audio type: ' . $mime);
        }
        $path = self::store((int) $st['id'], $bytes, $ext);
        $id = insert('answers', encrypt_story_fields($extra) + [
            'storyteller_id'    => $st['id'],
            'question_id'       => $questionId,
            'send_id'           => $sendId,
            'channel'           => 'voice',
            'audio_path'        => $path,
            'transcript_status' => 'pending',
        ]);
        insert('media', ['answer_id' => $id, 'kind' => 'audio', 'path' => $path, 'mime' => $mime, 'original_name' => 'recording.' . $ext]);
        Jobs::push('transcribe', ['answer_id' => $id]);
        self::touch($st);
        return $id;
    }

    public static function addImage(int $answerId, int $stId, string $bytes, string $mime, string $name): ?int
    {
        $mime = strtolower($mime);
        $ext = self::IMAGE_EXT[$mime] ?? null;
        if ($ext === null) {
            return null;
        }
        $path = self::store($stId, $bytes, $ext);
        $id = insert('media', ['answer_id' => $answerId, 'kind' => 'image', 'path' => $path, 'mime' => $mime, 'original_name' => mb_substr($name, 0, 190)]);
        Achievements::check($stId);
        return $id;
    }

    public static function isAudio(string $mime): bool
    {
        return isset(self::AUDIO_EXT[strtolower(explode(';', $mime)[0])]);
    }

    public static function isImage(string $mime): bool
    {
        return isset(self::IMAGE_EXT[strtolower($mime)]);
    }

    /** Files live outside the web root as uploads/<storyteller>/<random>.<ext>. */
    private static function store(int $stId, string $bytes, string $ext): string
    {
        if (strlen($bytes) === 0 || strlen($bytes) > self::MAX_UPLOAD_BYTES) {
            throw new InvalidArgumentException('File is empty or too large');
        }
        $dir = storage_path('uploads/' . $stId);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $rel = 'uploads/' . $stId . '/' . random_token(12) . '.' . $ext;
        file_put_contents(storage_path($rel), Crypto::encBytes($bytes));
        return $rel;
    }

    private static function touch(array $st): void
    {
        q('UPDATE storytellers SET last_answer_at = ? WHERE id = ?', [now(), $st['id']]);
        Achievements::check((int) $st['id']);
    }

    /** Questions in a send, keyed by position. */
    public static function sendQuestions(int $sendId): array
    {
        $out = [];
        foreach (all(
            'SELECT q.*, sq.position FROM send_questions sq JOIN questions q ON q.id = sq.question_id WHERE sq.send_id = ? ORDER BY sq.position',
            [$sendId]
        ) as $r) {
            $out[(int) $r['position']] = $r;
        }
        return $out;
    }
}

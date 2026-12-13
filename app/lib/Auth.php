<?php
declare(strict_types=1);

/** Passwordless sign-in: one-time links, hashed at rest, 30 minutes, single use. */
final class Auth
{
    private const TTL_MINUTES = 30;

    public static function createLink(int $userId): string
    {
        $token = random_token(32);
        insert('login_tokens', [
            'user_id'    => $userId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TTL_MINUTES * 60),
        ]);
        return url('/auth/' . $token);
    }

    /** Returns the user for a valid unused token and burns it, or null. */
    public static function consume(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = one(
            'SELECT * FROM login_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
            [hash('sha256', $token), now()]
        );
        if (!$row) {
            return null;
        }
        q('UPDATE login_tokens SET used_at = ? WHERE id = ?', [now(), $row['id']]);
        return one('SELECT * FROM users WHERE id = ?', [$row['user_id']]);
    }

    public static function sendLoginEmail(array $user, string $intro = ''): void
    {
        $link = self::createLink((int) $user['id']);
        $intro = $intro !== '' ? $intro : 'Here is your link to sign in to Slickify.';
        $html = Mailer::layout(render_partial('emails/login', ['intro' => $intro, 'link' => $link]));
        $text = "$intro\n\nSign in: $link\n\nThis link works once and expires in 30 minutes.";
        Mailer::send($user['email'], 'Your Slickify sign-in link', $html, $text, ['tag' => 'login']);
    }
}

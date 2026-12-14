<?php
declare(strict_types=1);

/**
 * Remembers which browsers someone has signed in from, emails them when a new one signs in,
 * and lets them sign out every other device (for a lost phone or a hacked inbox).
 *
 * Each browser gets a long-lived random cookie. Sessions carry a "generation" number for the
 * person; signing out everywhere bumps it, so every older session stops working on its next request.
 */
final class Devices
{
    private const COOKIE = 'slk_dev';

    /** This browser's id (created on first use). */
    public static function id(): string
    {
        $id = $_COOKIE[self::COOKIE] ?? '';
        if (!preg_match('/^[a-f0-9]{48}$/', $id)) {
            $id = random_token(24);
            $_COOKIE[self::COOKIE] = $id;
            if (!headers_sent()) {
                setcookie(self::COOKIE, $id, [
                    'expires'  => time() + 2 * 365 * 86400,
                    'path'     => '/',
                    'secure'   => str_starts_with((string) config('app_url'), 'https://'),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
        return $id;
    }

    /** Call after a successful sign-in. $kind is 'user' or 'storyteller'. */
    public static function signedIn(string $kind, int $personId): void
    {
        $col = $kind === 'user' ? 'user_id' : 'storyteller_id';
        $hash = hash('sha256', self::id());
        $desc = self::describe($_SERVER['HTTP_USER_AGENT'] ?? '');
        $known = one("SELECT id FROM known_devices WHERE $col = ? AND device_hash = ?", [$personId, $hash]);
        if ($known) {
            q('UPDATE known_devices SET last_seen_at = ?, description = ? WHERE id = ?', [now(), $desc, $known['id']]);
            return;
        }
        $hadOthers = (bool) one("SELECT id FROM known_devices WHERE $col = ? LIMIT 1", [$personId]);
        $token = random_token(32);
        insert('known_devices', [
            $col           => $personId,
            'device_hash'  => $hash,
            'description'  => $desc,
            'revoke_hash'  => hash('sha256', $token),
            'last_seen_at' => now(),
        ]);
        if ($hadOthers) {
            self::alert($kind, $personId, $desc, $token);
        }
    }

    private static function alert(string $kind, int $personId, string $desc, string $token): void
    {
        $person = $kind === 'user'
            ? one('SELECT name, email FROM users WHERE id = ?', [$personId])
            : one('SELECT name, email FROM storytellers WHERE id = ?', [$personId]);
        if (!$person || !$person['email']) {
            return;
        }
        $link = url('/signout-everywhere/' . $token);
        $tz = new DateTimeZone((string) config('default_timezone', 'America/Edmonton'));
        $when = (new DateTimeImmutable('now', $tz))->format('M j, Y \a\t g:i a T');
        $html = Mailer::layout(render_partial('emails/new_device', [
            'name' => first_name((string) $person['name']), 'desc' => $desc, 'when' => $when, 'link' => $link,
        ]));
        $text = 'Hi ' . first_name((string) $person['name']) . ",\n\n"
            . "Your Slickify stories were just opened on a new device:\n$desc, $when\n\n"
            . "If this was you, there's nothing to do.\n\n"
            . "If it wasn't you, sign out every device now: $link\n"
            . "Then change your email password, because sign-in links are sent to your email.";
        Mailer::send($person['email'], 'New sign-in to your Slickify stories', $html, $text, ['tag' => 'new-device']);
    }

    /** Sign out every session for this person except, optionally, the current one. */
    public static function signOutEverywhere(string $kind, int $personId, bool $keepThisOne = false): void
    {
        $users = [];
        $tellers = [];
        if ($kind === 'user') {
            $users[] = $personId;
            $tellers = array_map('intval', array_column(all('SELECT id FROM storytellers WHERE user_id = ?', [$personId]), 'id'));
        } else {
            $tellers[] = $personId;
            $st = one('SELECT user_id FROM storytellers WHERE id = ?', [$personId]);
            if ($st && $st['user_id']) {
                $users[] = (int) $st['user_id'];
            }
        }
        foreach ($users as $id) {
            q('UPDATE users SET session_gen = session_gen + 1 WHERE id = ?', [$id]);
        }
        foreach ($tellers as $id) {
            q('UPDATE storytellers SET session_gen = session_gen + 1 WHERE id = ?', [$id]);
        }
        if ($keepThisOne) {
            remember_session_gens();
        } else {
            $_SESSION = [];
            session_regenerate_id(true);
        }
    }

    /** The emailed "wasn't me" link. Returns [kind, personId] or null. Valid for 30 days. */
    public static function fromRevokeToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = one('SELECT * FROM known_devices WHERE revoke_hash = ? AND created_at > ?', [hash('sha256', $token), gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        if (!$row) {
            return null;
        }
        return $row['user_id'] ? ['user', (int) $row['user_id'], $row] : ['storyteller', (int) $row['storyteller_id'], $row];
    }

    /** "Chrome on Android", "Safari on iPhone" and so on. */
    public static function describe(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'iPhone')    => 'iPhone',
            str_contains($ua, 'iPad')      => 'iPad',
            str_contains($ua, 'Android')   => 'Android',
            str_contains($ua, 'Windows')   => 'Windows',
            str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'CrOS')      => 'Chromebook',
            str_contains($ua, 'Linux')     => 'Linux',
            default                        => 'an unknown device',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/')                                   => 'Edge',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'CriOS') || str_contains($ua, 'Chrome/')  => 'Chrome',
            str_contains($ua, 'Safari/')                                => 'Safari',
            default                                                     => 'A browser',
        };
        return "$browser on $os";
    }
}

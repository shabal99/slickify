<?php
// End-to-end test against a running dev server with mail_driver = 'log'.
// Usage: php -S localhost:8080 -t public public/index.php &   then   php tests/e2e.php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

const BASE = 'http://localhost:8080';
$fails = 0;
function check(bool $ok, string $label): void
{
    global $fails;
    echo ($ok ? "  ok   " : "  FAIL ") . $label . "\n";
    if (!$ok) {
        $fails++;
    }
}

/** Stories are encrypted, so look them up after decryption. */
function find_answer(string $field, string $value): ?array
{
    foreach (all('SELECT * FROM answers ORDER BY id DESC') as $a) {
        if ($a[$field] === $value) {
            return $a;
        }
    }
    return null;
}

function http(string $method, string $path, array|string|null $body = null, string $jar = 'a', array $headers = []): array
{
    $ch = curl_init(BASE . $path);
    $cookie = sys_get_temp_dir() . "/slk_cookies_$jar.txt";
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_NOPROXY        => 'localhost',
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = (string) curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $head = substr($raw, 0, $hsize);
    preg_match('/^Location:\s*(.+)$/mi', $head, $m);
    return ['status' => $status, 'body' => substr($raw, $hsize), 'location' => trim($m[1] ?? ''), 'head' => $head];
}

function csrf_from(string $html): string
{
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m);
    return $m[1] ?? '';
}

function last_mail(string $to, string $contains = ''): ?array
{
    $files = glob(storage_path('mail/*.json'));
    rsort($files);
    foreach ($files as $f) {
        $m = json_decode((string) file_get_contents($f), true);
        if ($m['to'] === $to && ($contains === '' || str_contains($m['subject'] . $m['text'], $contains))) {
            return $m;
        }
    }
    return null;
}

// Fresh database and mail log
foreach (['protected_details', 'reactions', 'media', 'answers', 'send_questions', 'sends', 'jobs', 'inbound_log', 'login_tokens'] as $t) {
    db()->exec("DELETE FROM $t");
}
db()->exec('DELETE FROM questions WHERE storyteller_id IS NOT NULL');
db()->exec('DELETE FROM storytellers');
db()->exec('DELETE FROM users');
db()->exec('DELETE FROM accounts');
array_map('unlink', glob(storage_path('mail/*.json')));
array_map('unlink', glob(storage_path('logs/rl_*')));
array_map('unlink', glob(sys_get_temp_dir() . '/slk_cookies_*'));

echo "Public pages\n";
$r = http('GET', '/');
check($r['status'] === 200 && str_contains($r['body'], 'Life stories that deserve to be told.'), 'home page shows hero line');

echo "Signup and magic link\n";
$r = http('GET', '/signup');
$csrf = csrf_from($r['body']);
$r = http('POST', '/signup', ['_csrf' => $csrf, 'name' => 'Shawn Test', 'email' => 'shawn@example.com']);
check($r['status'] === 200 && str_contains($r['body'], 'Check your email'), 'signup shows check-your-email');
$mail = last_mail('shawn@example.com', 'sign-in');
check($mail !== null, 'login email sent');
preg_match('#http://localhost:8080(/auth/[a-f0-9]{64})#', $mail['text'] ?? '', $m);
$r = http('GET', $m[1] ?? '/auth/x');
check($r['status'] === 302 && str_ends_with($r['location'], '/storytellers/new'), 'magic link signs in and goes to storyteller setup');
$r2 = http('GET', $m[1] ?? '/auth/x', null, 'other');
check($r2['status'] === 403, 'magic link cannot be reused');
$r = http('POST', '/signup', ['name' => 'x', 'email' => 'y@example.com']);
check($r['status'] === 419, 'POST without CSRF token is rejected');

echo "Storyteller setup\n";
$r = http('GET', '/storytellers/new');
$csrf = csrf_from($r['body']);
$r = http('POST', '/storytellers', [
    '_csrf' => $csrf, 'name' => 'Margaret Test', 'email' => 'mom@example.com', 'birth_year' => '1950',
    'timezone' => 'America/Edmonton', 'send_hour' => '9', 'frequency' => 'daily',
]);
$stId = (int) basename($r['location']);
check($r['status'] === 302 && $stId > 0, 'storyteller created');
$st = one('SELECT * FROM storytellers WHERE id = ?', [$stId]);

echo "Daily send\n";
$r = http('GET', "/storytellers/$stId");
$csrf = csrf_from($r['body']);
$r = http('POST', "/storytellers/$stId/send-now", ['_csrf' => $csrf]);
$mail = last_mail('mom@example.com', 'three questions');
check($mail !== null, 'daily email sent to storyteller');
$send = one('SELECT * FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$stId]);
check(($mail['opts']['reply_to'] ?? '') === $send['token'] . '@reply.slickify.com', 'reply-to carries the send token');
$qs = Answers::sendQuestions((int) $send['id']);
check(count($qs) === 3 && array_column($qs, 'category') === ['fact', 'story', 'view'], 'three questions: fact, story, view');
check(count(array_unique(array_map(fn ($q) => $q['era'] === 'whole_life' ? $send['era'] : $q['era'], $qs))) === 1, 'all from the same era (or whole-life fallback)');

echo "Inbound email reply\n";
$png = base64_encode((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$payload = [
    'From' => 'mom@example.com', 'FromFull' => ['Email' => 'mom@example.com'],
    'To' => $send['token'] . '@reply.slickify.com', 'OriginalRecipient' => $send['token'] . '@reply.slickify.com',
    'TextBody' => "1. I was born in Regina in a snowstorm.\n\n3) I believe in being kind first.\n\nSent from my iPhone\n\nOn Mon, Dec 1, 2026 at 9:00 AM Slickify <stories@slickify.com> wrote:\n> 1. Where were you born?",
    'StrippedTextReply' => '',
    'Attachments' => [
        ['Name' => 'house.png', 'ContentType' => 'image/png', 'Content' => $png],
        ['Name' => 'memo.m4a', 'ContentType' => 'audio/mp4', 'Content' => base64_encode('fake-audio-bytes')],
    ],
];
$r = http('POST', '/webhooks/postmark?key=wrong', json_encode($payload), 'hook', ['Content-Type: application/json']);
check($r['status'] === 403, 'webhook rejects a wrong key');
$r = http('POST', '/webhooks/postmark?key=testkey123', json_encode($payload), 'hook', ['Content-Type: application/json']);
check($r['status'] === 200 && str_contains($r['body'], '"ok"'), 'webhook accepts the reply');
$answers = all('SELECT a.*, sq.position FROM answers a JOIN send_questions sq ON sq.send_id = a.send_id AND sq.question_id = a.question_id WHERE a.send_id = ? AND a.channel = "email" AND a.text_raw <> "" ORDER BY a.id', [$send['id']]);
$byPos = array_column($answers, null, 'position');
check(isset($byPos[1]) && trim($byPos[1]['text_raw']) === 'I was born in Regina in a snowstorm.', 'answer 1 parsed and matched');
check(isset($byPos[3]) && trim($byPos[3]['text_raw']) === 'I believe in being kind first.', 'answer 3 parsed, quoted history and phone footer removed');
check((int) one("SELECT COUNT(*) c FROM media WHERE kind = 'image'")['c'] === 1, 'photo attachment saved');
check((int) one("SELECT COUNT(*) c FROM answers WHERE channel = 'voice' AND transcript_status = 'pending'")['c'] === 1, 'audio attachment saved and queued for transcription');
$r = http('POST', '/webhooks/postmark?key=testkey123', json_encode(['To' => 'nobody@reply.slickify.com', 'TextBody' => 'hi']), 'hook', ['Content-Type: application/json']);
check($r['status'] === 200 && str_contains($r['body'], 'unknown_token'), 'unknown address is logged, not retried');

echo "Storyteller answer page\n";
$r = http('GET', '/a/' . $send['token'], null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'Hi Margaret'), 'answer page opens from the email link');
check(substr_count($r['body'], 'Answered, thank you') === 2, 'already-answered questions are marked');
$csrf = csrf_from($r['body']);
$q2 = (int) $qs[2]['id'];
$r = http('POST', '/a/' . $send['token'] . '/answer', ['_csrf' => $csrf, 'question_id' => (string) $q2, 'text' => 'We used to skate on the river every winter.'], 'mom');
check($r['status'] === 302, 'typed web answer saved');
$tmp = tempnam(sys_get_temp_dir(), 'aud');
file_put_contents($tmp, "\x1A\x45\xDF\xA3" . str_repeat("\0", 200));
$r = http('POST', '/a/' . $send['token'] . '/voice', ['_csrf' => $csrf, 'question_id' => (string) $q2, 'audio' => new CURLFile($tmp, 'audio/webm', 'recording.webm')], 'mom');
check($r['status'] === 200 && str_contains($r['body'], '"ok":true'), 'voice recording uploaded');
$r = http('POST', '/a/' . $send['token'] . '/answer', ['_csrf' => $csrf, 'question_id' => '999999', 'text' => 'x'], 'mom');
check($r['status'] === 404, 'cannot answer a question that is not in this send');
$r = http('POST', '/a/' . $send['token'] . '/more', ['_csrf' => $csrf], 'mom');
check($r['status'] === 302 && preg_match('#/a/[a-f0-9]{32}$#', $r['location']) === 1 && !str_contains($r['location'], $send['token']), '"more questions" makes a new set');

echo "Signed in for 30 days from the last visit\n";
$r = http('GET', '/dashboard');
preg_match('/Set-Cookie:\s*slk=[^;]+;.*expires=([^;]+);/i', $r['head'], $cm);
$exp = isset($cm[1]) ? strtotime($cm[1]) : 0;
check($exp > time() + 29 * 86400 && $exp <= time() + 30 * 86400 + 60, 'each visit pushes the sign-in out to 30 days from now');
check(count(glob(storage_path('sessions/sess_*'))) > 0, "sessions are kept in the app's own folder, not cleared after 24 minutes");

echo "Forwarded question emails\n";
$r = http('GET', '/a/' . $send['token'], null, 'fwd');
check($r['status'] === 200 && str_contains($r['body'], 'Hi Margaret'), 'a forwarded link can still answer questions');
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'fwd');
check(str_contains($r['body'], 'Your stories are private') && !str_contains($r['body'], 'snowstorm'), 'but My stories asks for sign-in instead of showing her stories');
check(str_contains($r['body'], 'm**@example.com'), 'the sign-in email address is partly hidden');
check(str_contains(http('GET', '/a/' . $send['token'] . '/family', null, 'fwd')['body'], 'Your stories are private'), 'Family page needs sign-in too');
$fcsrf = csrf_from(http('GET', '/a/' . $send['token'], null, 'fwd')['body']);
check(http('POST', '/a/' . $send['token'] . '/family/invite', ['_csrf' => $fcsrf, 'name' => 'Intruder', 'email' => 'intruder@example.com'], 'fwd')['status'] === 403
    && one("SELECT id FROM users WHERE email = 'intruder@example.com'") === null, 'a forwarded link cannot invite anyone');
check(http('POST', '/a/' . $send['token'] . "/stories/{$byPos[1]['id']}/delete", ['_csrf' => $fcsrf], 'fwd')['status'] === 403, 'a forwarded link cannot delete a story');
check(http('GET', '/media/' . one("SELECT id FROM media WHERE kind = 'image'")['id'], null, 'fwd')['status'] === 403, 'a forwarded link cannot load her photos');
array_map('unlink', glob(storage_path('mail/*.json')));
http('POST', '/a/' . $send['token'] . '/signin', ['_csrf' => $fcsrf, 'next' => '/a/' . $send['token'] . '/family'], 'fwd');
check(last_mail('mom@example.com', 'sign-in') !== null && count(glob(storage_path('mail/*.json'))) === 1, 'the sign-in link goes only to her own email');

// Mom signs in properly (in her own browser)
$mcsrf = csrf_from(http('GET', '/a/' . $send['token'], null, 'mom')['body']);
array_map('unlink', glob(storage_path('mail/*.json')));
http('POST', '/a/' . $send['token'] . '/signin', ['_csrf' => $mcsrf, 'next' => '/a/' . $send['token'] . '/stories'], 'mom');
preg_match('#http://localhost:8080(/t/[a-f0-9]{64})#', last_mail('mom@example.com', 'sign-in')['text'], $tm);
$r = http('GET', $tm[1], null, 'mom');
check($r['status'] === 302 && str_ends_with($r['location'], '/a/' . $send['token'] . '/stories'), 'her sign-in link takes her straight back to My stories');
check(http('GET', $tm[1], null, 'mom2')['status'] === 403, 'the sign-in link works only once');
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'mom');
check(str_contains($r['body'], 'My stories') && !str_contains($r['body'], 'Your stories are private'), 'once signed in, she sees her stories');
check(http('GET', '/a/' . $send['token'] . '/stories', null, 'fwd')['status'] === 200 && str_contains(http('GET', '/a/' . $send['token'] . '/stories', null, 'fwd')['body'], 'Your stories are private'), 'the forwarded browser is still locked out');

echo "Stories told without a question\n";
$r = http('GET', '/a/' . $send['token'], null, 'mom');
check(str_contains($r['body'], '/a/' . $send['token'] . '/tell') && str_contains($r['body'], 'My stories'), 'answer page has navigation to tell a story and my stories');
$r = http('GET', '/a/' . $send['token'] . '/tell', null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'How old were you?'), 'tell-a-story page opens');
$csrf = csrf_from($r['body']);
$before = Coverage::byEra($stId)['childhood'] ?? 0;
$r = http('POST', '/a/' . $send['token'] . '/tell', ['_csrf' => $csrf, 'title' => 'The frozen river', 'age' => '12', 'text' => 'One winter the whole river froze and we walked to town on it.'], 'mom');
check($r['status'] === 302 && str_ends_with($r['location'], '/stories'), 'free story saved, goes to my stories');
$free = find_answer('title', 'The frozen river');
check($free && $free['question_id'] === null && $free['era'] === 'childhood', 'age 12 files it under childhood');
check((Coverage::byEra($stId)['childhood'] ?? 0) === $before + 1, 'free story counts toward chapter coverage');
$r = http('POST', '/a/' . $send['token'] . '/tell/voice', ['_csrf' => $csrf, 'title' => 'Dance hall', 'age' => '19', 'audio' => new CURLFile($tmp, 'audio/webm', 'recording.webm')], 'mom');
$fv = find_answer('title', 'Dance hall');
check($r['status'] === 200 && $fv && $fv['channel'] === 'voice' && $fv['era'] === 'teens', 'recorded free story keeps its title and chapter');
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'mom');
check(str_contains($r['body'], 'The frozen river') && str_contains($r['body'], 'snowstorm'), 'my stories lists both answers and free stories');
$r = http('GET', "/storytellers/$stId");
check(str_contains($r['body'], 'The frozen river') && str_contains($r['body'], 'Their own story'), 'family feed shows the free story with its title');
$r = http('GET', "/storytellers/$stId/tell");
check(str_contains($r['body'], 'Add a story Margaret told you'), 'family can add a story on her behalf');
http('POST', "/storytellers/$stId/tell", ['_csrf' => csrf_from($r['body']), 'text' => 'Told at Christmas dinner.', 'age' => '']);
check(find_answer('text_raw', 'Told at Christmas dinner.')['era'] === 'whole_life', 'no age given files it under whole life');
$r = http('GET', "/storytellers/$stId/export");
check(str_contains($r['body'], 'The frozen river'), 'free stories appear in the book draft');

echo "Media access\n";
$img = one("SELECT id FROM media WHERE kind = 'image'");
$imgResp = http('GET', '/media/' . $img['id']);
check($imgResp['status'] === 200, 'family can view the photo');
$imgRow = one('SELECT path FROM media WHERE id = ?', [$img['id']]);
check(Crypto::isEncryptedFile(storage_path($imgRow['path'])) && !str_contains($imgResp['body'], 'SLKENC1') && strlen($imgResp['body']) > 0, 'photos are encrypted on disk and served decrypted');
check(http('GET', '/media/' . $img['id'], null, 'stranger')['status'] === 403, 'a stranger cannot');

echo "Transcription queue\n";
Jobs::run();
check((int) one("SELECT COUNT(*) c FROM answers WHERE transcript_status = 'pending'")['c'] === 0 && (int) one("SELECT COUNT(*) c FROM answers WHERE transcript_status = 'failed' AND audio_path IS NOT NULL")['c'] === 3, 'with no API key, audio is kept and marked without transcript');

echo "Family feed\n";
$r = http('GET', "/storytellers/$stId");
check(str_contains($r['body'], 'snowstorm') && str_contains($r['body'], 'skate on the river'), 'feed shows email and web answers');
check(str_contains($r['body'], '<audio') && str_contains($r['body'], '<img'), 'feed shows audio and photo');
$csrf = csrf_from($r['body']);
$aid = (int) $byPos[1]['id'];
http('POST', "/answers/$aid/react", ['_csrf' => $csrf, 'kind' => 'heart']);
http('POST', "/answers/$aid/react", ['_csrf' => $csrf, 'kind' => 'comment', 'body' => 'Which hospital?']);
check((int) one('SELECT COUNT(*) c FROM reactions WHERE answer_id = ?', [$aid])['c'] === 2, 'heart and comment saved');
http('POST', "/storytellers/$stId/questions", ['_csrf' => $csrf, 'text' => 'How did you and Dad really meet?', 'category' => 'story', 'era' => 'young_adult']);
$fq = one("SELECT * FROM questions WHERE storyteller_id = ? AND type = 'family'", [$stId]);
check($fq !== null, 'family question added');
$pick = QuestionPicker::pick(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'daily', 'young_adult');
check(in_array((int) $fq['id'], array_map(fn ($q) => (int) $q['id'], $pick['questions']), true), 'family question goes first in its era');

echo "Era rotation\n";
db()->exec("DELETE FROM answers WHERE storyteller_id = $stId AND send_id <> {$send['id']}");
$eras = [];
$stRow = one('SELECT * FROM storytellers WHERE id = ?', [$stId]);
for ($i = 0; $i < 12; $i++) {
    q('UPDATE storytellers SET last_answer_at = ? WHERE id = ?', [now(), $stId]); // keep it out of gentle mode
    DailySender::send(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'daily');
    $eras[] = one('SELECT era FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$stId])['era'];
}
$repeat = false;
for ($i = 1; $i < count($eras); $i++) {
    if (in_array($eras[$i], array_slice($eras, max(0, $i - 3), min(3, $i)), true)) {
        $repeat = true;
    }
}
check(!$repeat, 'no era repeats within 3 sends: ' . implode(', ', $eras));
$sent = all('SELECT sq.question_id FROM send_questions sq JOIN sends s ON s.id = sq.send_id WHERE s.storyteller_id = ?', [$stId]);
check(count($sent) === count(array_unique(array_column($sent, 'question_id'))), 'no question sent twice');

$last = one('SELECT * FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$stId]);
foreach (array_slice(Answers::sendQuestions((int) $last['id']), 0, 2) as $q) {
    Answers::addText($stRow, (int) $q['id'], (int) $last['id'], 'web', 'answer');
}
DailySender::send(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'daily');
check(one('SELECT era FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$stId])['era'] !== $last['era'], 'even after 2+ answers, the next day moves to a different era');

echo "Gentle mode and scheduling\n";
q('UPDATE storytellers SET last_answer_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 5 * 86400), $stId]);
q('UPDATE sends SET sent_at = ? WHERE storyteller_id = ?', [gmdate('Y-m-d H:i:s', time() - 86400), $stId]);
$id = DailySender::send(one('SELECT * FROM storytellers WHERE id = ?', [$stId]));
check(one('SELECT kind FROM sends WHERE id = ?', [$id])['kind'] === 'gentle' && count(Answers::sendQuestions($id)) === 1, '3+ unanswered sends switches to one easy question');
$s = one('SELECT * FROM storytellers WHERE id = ?', [$stId]);
check(DailySender::isDue($s) === false, 'not due again today after sending');
$s['last_sent_on'] = DailySender::localNow($s)->modify('-1 day')->format('Y-m-d');
$s['send_hour'] = 0;
check(DailySender::isDue($s) === true, 'due the next day after send hour');
$s['frequency'] = 'weekly';
check(DailySender::isDue($s) === false, 'weekly is not due after one day');

echo "Stalled alert\n";
q('UPDATE storytellers SET last_answer_at = ?, stalled_alert_at = NULL WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 15 * 86400), $stId]);
DailySender::checkStalled(one('SELECT * FROM storytellers WHERE id = ?', [$stId]));
check(last_mail('shawn@example.com', 'quiet for two weeks') !== null, 'owner told after two quiet weeks');
array_map('unlink', glob(storage_path('mail/*.json')));
DailySender::checkStalled(one('SELECT * FROM storytellers WHERE id = ?', [$stId]));
check(last_mail('shawn@example.com', 'quiet') === null, 'only told once per quiet spell');

echo "Weekly digest\n";
q('UPDATE users SET last_digest_at = ?', [gmdate('Y-m-d H:i:s', time() - 8 * 86400)]);
$n = Digest::runDue();
$d = last_mail('shawn@example.com', 'this week');
check($n === 1 && $d !== null && str_contains($d['html'], 'The frozen river'), 'digest sent with this week\'s best stories');
check(Digest::runDue() === 0, 'digest not sent twice in a week');

echo "Book draft and export\n";
$r = http('GET', "/storytellers/$stId/export");
check($r['status'] === 200 && str_contains($r['body'], 'A life story, in their own words') && str_contains($r['body'], 'snowstorm'), 'book draft renders with chapters');
$r = http('GET', "/storytellers/$stId/export?format=json");
check($r['status'] === 200 && json_decode($r['body'], true)['storyteller']['name'] === 'Margaret Test', 'JSON export works');
check(http('GET', "/storytellers/$stId/export", null, 'stranger')['status'] === 302, 'export needs sign-in');

echo "Family invite\n";
$r = http('GET', '/account');
$csrf = csrf_from($r['body']);
http('POST', '/account/invite', ['_csrf' => $csrf, 'name' => 'Josh', 'email' => 'josh@example.com', 'storytellers[0]' => (string) $stId]);
check(last_mail('josh@example.com', 'invited you') !== null, 'invite email sent');
$fam = one("SELECT * FROM users WHERE email = 'josh@example.com'");
check($fam && $fam['role'] === 'family', 'family member added');

echo "Signing up for yourself\n";
$r = http('GET', '/signup', null, 'self');
check(str_contains($r['body'], 'Who is this for?'), 'signup asks who it is for');
http('POST', '/signup', ['_csrf' => csrf_from($r['body']), 'for' => 'self', 'name' => 'Pat Self', 'email' => 'pat@example.com'], 'self');
$mail = last_mail('pat@example.com', 'sign-in');
check($mail !== null && str_contains($mail['text'], 'your life story'), 'welcome email is worded for yourself');
preg_match('#http://localhost:8080(/auth/[a-f0-9]{64})#', $mail['text'] ?? '', $m);
$r = http('GET', $m[1] ?? '/auth/x', null, 'self');
$r = http('GET', '/storytellers/new', null, 'self');
check(str_contains($r['body'], 'Set up your life story') && str_contains($r['body'], 'value="pat@example.com"'), 'setup page is worded for you, with your email filled in');
$r = http('POST', '/storytellers', ['_csrf' => csrf_from($r['body']), 'for' => 'self', 'name' => 'Pat Self', 'email' => 'pat@example.com',
    'birth_year' => '1972', 'timezone' => 'America/Edmonton', 'send_hour' => '8', 'frequency' => 'daily'], 'self');
$selfSt = one("SELECT s.*, u.id AS uid FROM storytellers s JOIN users u ON u.email = 'pat@example.com' WHERE s.email = 'pat@example.com'");
check($selfSt && (int) $selfSt['user_id'] === (int) $selfSt['uid'], 'storyteller is linked to your own account');
$r = http('GET', '/storytellers/' . $selfSt['id'], null, 'self');
check(str_contains($r['body'], 'Add your own question'), 'story page speaks to you, not about you');
$r = http('GET', '/storytellers/new', null, 'self');
check(str_contains($r['body'], 'Who is telling their story?'), 'adding a second storyteller defaults to a family member');
DailySender::send($selfSt, 'daily');
Answers::addText($selfSt, null, null, 'web', 'My own story');
q('UPDATE storytellers SET last_answer_at = ?, stalled_alert_at = NULL WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 15 * 86400), $selfSt['id']]);
array_map('unlink', glob(storage_path('mail/*.json')));
DailySender::checkStalled(one('SELECT * FROM storytellers WHERE id = ?', [$selfSt['id']]));
check(last_mail('pat@example.com', 'quiet') === null, 'no "you have been quiet" alert sent to yourself');
q("UPDATE users SET last_digest_at = ? WHERE email = 'pat@example.com'", [gmdate('Y-m-d H:i:s', time() - 8 * 86400)]);
Digest::runDue();
check(last_mail('pat@example.com', 'this week') === null, 'no digest of your own stories sent back to you');

echo "AI follow-up questions\n";
putenv('SLICKIFY_FAKE_AI=' . json_encode(['questions' => [
    ['text' => 'Who was Aunt Ruth, and what was she like?', 'category' => 'story', 'age' => 10],
    ['text' => 'What did the river sound like when it cracked in spring — loud or quiet?', 'category' => 'fact', 'age' => null],
]]));
$mom = one('SELECT * FROM storytellers WHERE id = ?', [$stId]);
$longId = Answers::addText($mom, null, null, 'web', str_repeat('Aunt Ruth used to take us down to the river every Sunday when the ice was thick enough to walk on. ', 3), 1.0, ['title' => 'Sundays on the ice', 'era' => 'childhood']);
check((int) one("SELECT COUNT(*) c FROM jobs WHERE type = 'followups' AND payload LIKE ?", ['%"answer_id":' . $longId . '%'])['c'] === 1, 'a new story queues a follow-up job');
q("UPDATE jobs SET run_after = ? WHERE type = 'followups'", [now()]);
Jobs::run();
$fus = all("SELECT * FROM questions WHERE storyteller_id = ? AND type = 'followup' AND source_answer_id = ? ORDER BY id", [$stId, $longId]);
check(count($fus) === 2 && (int) $fus[0]['approved'] === 0, 'two follow-ups created, waiting for review');
check($fus[0]['era'] === 'childhood' && !str_contains($fus[1]['text'], '—'), 'follow-up filed by age, em dash scrubbed');
check(FollowUps::generate(Answers::addText($mom, null, null, 'web', 'Short one.')) === 0, 'very short stories do not generate follow-ups');
$r = http('GET', "/storytellers/$stId");
check(str_contains($r['body'], 'Suggested follow-ups') && str_contains($r['body'], 'Aunt Ruth, and what was she like'), 'owner sees suggested follow-ups on the story page');
$csrf = csrf_from($r['body']);
http('POST', '/questions/' . $fus[0]['id'] . '/review', ['_csrf' => $csrf, 'action' => 'approve', 'text' => 'Tell me about Aunt Ruth. What was she like?']);
$fq = one('SELECT * FROM questions WHERE id = ?', [$fus[0]['id']]);
check((int) $fq['approved'] === 1 && $fq['text'] === 'Tell me about Aunt Ruth. What was she like?', 'owner can edit and approve a follow-up');
http('POST', '/questions/' . $fus[1]['id'] . '/review', ['_csrf' => $csrf, 'action' => 'dismiss']);
check(one('SELECT id FROM questions WHERE id = ?', [$fus[1]['id']]) === null, 'owner can dismiss a follow-up');
check(http('POST', '/questions/' . $fus[0]['id'] . '/review', ['_csrf' => 'x', 'action' => 'dismiss'], 'stranger')['status'] === 419, 'strangers cannot review follow-ups');
$pick = QuestionPicker::pick(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'daily', 'childhood');
check(in_array((int) $fq['id'], array_map(fn ($x) => (int) $x['id'], $pick['questions']), true), 'an approved follow-up goes out first when its era comes up');
$pat = one("SELECT * FROM storytellers WHERE email = 'pat@example.com'");
FollowUps::generate(Answers::addText($pat, null, null, 'web', str_repeat('My first job was at the hardware store on 9th Avenue, sweeping floors for Mr. Kowalski. ', 3)));
check((int) one("SELECT MIN(approved) m FROM questions WHERE storyteller_id = ? AND type = 'followup'", [$pat['id']])['m'] === 1, 'your own follow-ups go straight into the queue');
putenv('SLICKIFY_FAKE_AI');

echo "Family and story ownership\n";
// One personal (family or follow-up) question per send at most
foreach (['fact', 'story', 'view'] as $c) {
    insert('questions', ['text' => "Family $c question for the whole life", 'category' => $c, 'era' => 'whole_life', 'type' => 'family', 'storyteller_id' => $stId]);
}
$pick = QuestionPicker::pick(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'daily', 'whole_life');
check(count(array_filter($pick['questions'], fn ($x) => $x['storyteller_id'] !== null)) === 1, 'at most one family or follow-up question per email');

// Storyteller invites a family member from her own pages
$r = http('GET', '/a/' . $send['token'] . '/family', null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'Who can see your stories') && str_contains($r['body'], 'Shawn Test'), 'storyteller sees who can read her stories');
$csrf = csrf_from($r['body']);
http('POST', '/a/' . $send['token'] . '/family/invite', ['_csrf' => $csrf, 'name' => 'Brother Test', 'email' => 'brother@example.com'], 'mom');
$bro = one("SELECT * FROM users WHERE email = 'brother@example.com'");
check($bro && $bro['role'] === 'family' && (int) $bro['account_id'] === (int) $mom['account_id'], 'storyteller can invite family');
check(last_mail('brother@example.com', 'invited you to read and add to') !== null, 'invitation email sent in her name');
$r = http('POST', '/a/' . $send['token'] . '/family/invite', ['_csrf' => $csrf, 'name' => 'Pat', 'email' => 'pat@example.com'], 'mom');
check(str_contains(http('GET', '/a/' . $send['token'] . '/family', null, 'mom')['body'], 'another Slickify family'), 'cannot pull in someone from another family');

// Brother signs in, can read, comment and add a story, but not edit hers
preg_match('#http://localhost:8080(/auth/[a-f0-9]{64})#', last_mail('brother@example.com')['text'], $m);
http('GET', $m[1], null, 'bro');
$r = http('GET', "/storytellers/$stId", null, 'bro');
check($r['status'] === 200 && str_contains($r['body'], 'snowstorm'), 'invited family can read her stories');
$csrf = csrf_from($r['body']);
http('POST', "/answers/$aid/react", ['_csrf' => $csrf, 'kind' => 'comment', 'body' => 'I remember that storm too.'], 'bro');
check((int) one('SELECT COUNT(*) c FROM reactions WHERE user_id = ?', [$bro['id']])['c'] === 1, 'family can comment');
http('POST', "/storytellers/$stId/tell", ['_csrf' => $csrf, 'title' => 'Mom at the lake', 'age' => '35', 'text' => 'Mom always swam out to the raft first.'], 'bro');
$broStory = find_answer('title', 'Mom at the lake');
check($broStory && (int) $broStory['added_by'] === (int) $bro['id'], 'a story family adds is credited to them');
check(str_contains(http('GET', "/storytellers/$stId", null, 'bro')['body'], 'Added by Brother'), 'feed shows who added it');
check(http('GET', "/answers/$aid/edit", null, 'bro')['status'] === 403, 'family cannot open her story to edit');
check(http('POST', "/answers/$aid/edit", ['_csrf' => $csrf, 'text' => 'changed'], 'bro')['status'] === 403, 'family cannot change her words');
check(http('POST', "/answers/$aid/delete", ['_csrf' => $csrf], 'bro')['status'] === 403, 'family cannot delete her story');
check(http('GET', "/answers/$aid/edit")['status'] === 403, 'the account owner cannot edit her words either');
check(one('SELECT text_raw FROM answers WHERE id = ?', [$aid])['text_raw'] === 'I was born in Regina in a snowstorm.', 'her words are unchanged');
check(http('POST', '/account/invite', ['_csrf' => $csrf, 'name' => 'X', 'email' => 'x@example.com'], 'bro')['status'] === 403, 'family cannot invite others from the account page');

// She edits her own story; the original is kept
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'mom');
check(str_contains($r['body'], "/stories/$aid/edit") && !str_contains($r['body'], "/stories/{$broStory['id']}/edit"), 'she can edit her stories, not ones family added');
check(str_contains($r['body'], 'Added by Brother'), 'she sees who added a story');
$csrf = csrf_from($r['body']);
http('POST', '/a/' . $send['token'] . "/stories/$aid/edit", ['_csrf' => $csrf, 'text' => 'I was born in Regina during a February snowstorm.'], 'mom');
$ed = one('SELECT * FROM answers WHERE id = ?', [$aid]);
check($ed['text_raw'] === 'I was born in Regina during a February snowstorm.' && $ed['text_original'] === 'I was born in Regina in a snowstorm.' && $ed['edited_at'], 'her edit is saved and the original kept');
http('POST', '/a/' . $send['token'] . "/stories/$aid/edit", ['_csrf' => $csrf, 'text' => 'Third version.'], 'mom');
check(one('SELECT text_original FROM answers WHERE id = ?', [$aid])['text_original'] === 'I was born in Regina in a snowstorm.', 'the very first version stays kept after more edits');
check(http('GET', '/a/' . $send['token'] . "/stories/{$broStory['id']}/edit", null, 'mom')['status'] === 403, 'she cannot rewrite a story family added');
http('POST', '/a/' . $send['token'] . "/stories/{$broStory['id']}/delete", ['_csrf' => $csrf], 'mom');
check(one('SELECT id FROM answers WHERE id = ?', [$broStory['id']]) === null, 'she can delete a story family added about her');

// She removes a family member
http('POST', '/a/' . $send['token'] . "/family/{$bro['id']}/remove", ['_csrf' => $csrf], 'mom');
check(one('SELECT id FROM users WHERE id = ?', [$bro['id']]) === null, 'she can remove a family member');
check(http('GET', "/storytellers/$stId", null, 'bro')['status'] === 302, 'once removed, they can no longer see her stories');
$ownerId = (int) one("SELECT id FROM users WHERE email = 'shawn@example.com'")['id'];
http('POST', '/a/' . $send['token'] . "/family/$ownerId/remove", ['_csrf' => $csrf], 'mom');
check(one('SELECT id FROM users WHERE id = ?', [$ownerId]) !== null, 'the account owner cannot be removed from her page');

// Self storyteller edits from the account side
$patAns = one('SELECT * FROM answers WHERE storyteller_id = ? AND added_by IS NULL ORDER BY id LIMIT 1', [$pat['id']]);
$r = http('GET', '/answers/' . $patAns['id'] . '/edit', null, 'self');
check($r['status'] === 200, 'telling your own story, you can edit it from your account');

echo "Who sees whose stories\n";
$r = http('GET', '/storytellers/new?for=family');
$r = http('POST', '/storytellers', ['_csrf' => csrf_from($r['body']), 'for' => 'family', 'name' => 'Dad Test', 'email' => 'dad@example.com',
    'birth_year' => '1948', 'timezone' => 'America/Edmonton', 'send_hour' => '9', 'frequency' => 'weekly']);
$dadId = (int) basename($r['location']);
$josh = one("SELECT * FROM users WHERE email = 'josh@example.com'");
check(can_see($josh, one('SELECT * FROM storytellers WHERE id = ?', [$dadId])), 'by default, existing family can see a newly added storyteller');
$r = http('GET', '/account');
check(str_contains($r['body'], 'Who sees whose stories') && str_contains($r['body'], 'Whose stories can they see?'), 'owner sees the access grid and invite choices');
$csrf = csrf_from($r['body']);
http('POST', '/account/invite', ['_csrf' => $csrf, 'name' => 'Step Brother', 'email' => 'step@example.com', 'storytellers[0]' => (string) $dadId]);
$step = one("SELECT * FROM users WHERE email = 'step@example.com'");
preg_match('#http://localhost:8080(/auth/[a-f0-9]{64})#', last_mail('step@example.com')['text'], $m);
http('GET', $m[1], null, 'step');
$r = http('GET', '/dashboard', null, 'step');
check(str_contains($r['body'], 'Dad Test') && !str_contains($r['body'], 'Margaret Test'), "invited for Dad only: dashboard shows only Dad");
check(http('GET', "/storytellers/$stId", null, 'step')['status'] === 404, "cannot open Mom's stories");
check(http('GET', "/storytellers/$stId/export", null, 'step')['status'] === 404, "cannot open Mom's book draft");
check(http('GET', '/media/' . $img['id'], null, 'step')['status'] === 403, "cannot load Mom's photos");
check(http('POST', "/answers/$aid/react", ['_csrf' => csrf_from(http('GET', '/dashboard', null, 'step')['body']), 'kind' => 'heart'], 'step')['status'] === 404, "cannot react to Mom's stories");
check(http('GET', "/storytellers/$dadId", null, 'step')['status'] === 200, "can open Dad's stories");
// Owner changes the grid: give step-brother Mom too, then take it away again
$grid = ['_csrf' => $csrf, "access[{$step['id']}][$dadId]" => '1', "access[{$step['id']}][$stId]" => '1', "access[{$josh['id']}][$stId]" => '1', "access[{$josh['id']}][$dadId]" => '1'];
http('POST', '/account/access', $grid);
check(http('GET', "/storytellers/$stId", null, 'step')['status'] === 200, 'owner can grant access to another storyteller');
unset($grid["access[{$step['id']}][$stId]"]);
http('POST', '/account/access', $grid);
check(http('GET', "/storytellers/$stId", null, 'step')['status'] === 404, 'owner can take that access away again');
// Mom's family page lists only people who can see her; she can cut Josh off from her without touching Dad's
$r = http('GET', '/a/' . $send['token'] . '/family', null, 'mom');
check(str_contains($r['body'], 'Josh') && !str_contains($r['body'], 'Step Brother'), "Mom's family page lists only people who can see her stories");
http('POST', '/a/' . $send['token'] . "/family/{$josh['id']}/remove", ['_csrf' => csrf_from($r['body'])], 'mom');
$josh = one('SELECT * FROM users WHERE id = ?', [$josh['id']]);
check($josh !== null && !can_see($josh, $mom) && can_see($josh, one('SELECT * FROM storytellers WHERE id = ?', [$dadId])), "Mom removing Josh only removes him from her stories");
// People Mom invites see only Mom
http('POST', '/a/' . $send['token'] . '/family/invite', ['_csrf' => csrf_from($r['body']), 'name' => 'Aunt Ruth', 'email' => 'ruth@example.com'], 'mom');
$ruth = one("SELECT * FROM users WHERE email = 'ruth@example.com'");
check(can_see($ruth, $mom) && !can_see($ruth, one('SELECT * FROM storytellers WHERE id = ?', [$dadId])), 'people Mom invites see only her stories');
// Digest respects it
array_map('unlink', glob(storage_path('mail/*.json')));
Answers::addText(one('SELECT * FROM storytellers WHERE id = ?', [$dadId]), null, null, 'web', 'Dad story about the farm.', 1.0, ['era' => 'childhood']);
Answers::addText($mom, null, null, 'web', 'A brand new Mom story for the digest.', 1.0, ['era' => 'teens']);
q("UPDATE users SET last_digest_at = ? WHERE email = 'step@example.com'", [gmdate('Y-m-d H:i:s', time() - 8 * 86400)]);
Digest::runDue();
$d = last_mail('step@example.com', 'this week');
check($d !== null && str_contains($d['html'], 'farm') && !str_contains($d['html'], 'brand new Mom story'), "step-brother's digest has Dad's stories only");

echo "Privacy, terms, pausing and home screen\n";
check(http('GET', '/privacy', null, 'anon')['status'] === 200 && str_contains(http('GET', '/privacy', null, 'anon')['body'], 'BitWide Inc.'), 'privacy policy page');
check(str_contains(http('GET', '/terms', null, 'anon')['body'], 'Terms of use'), 'terms page');
check(str_contains(http('GET', '/signup', null, 'anon')['body'], 'href="/privacy"'), 'signup links to the privacy policy');
array_map('unlink', glob(storage_path('mail/*.json')));
q("UPDATE storytellers SET status = 'active', frequency = 'daily' WHERE id = ?", [$stId]);
$pid = DailySender::send(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'daily');
$ptok = one('SELECT token FROM sends WHERE id = ?', [$pid])['token'];
$dm = last_mail('mom@example.com', 'questions for today');
check(str_contains($dm['html'], "/a/$ptok/pause") && str_contains($dm['text'], "/a/$ptok/pause"), 'every question email has a pause / fewer emails link');
check(($dm['opts']['headers']['List-Unsubscribe'] ?? '') === '<http://localhost:8080/u/' . $ptok . '>' && ($dm['opts']['headers']['List-Unsubscribe-Post'] ?? '') === 'List-Unsubscribe=One-Click', 'one-click unsubscribe headers for mail apps');
$r = http('GET', "/a/$ptok/pause", null, 'fwd2');
check($r['status'] === 200 && str_contains($r['body'], 'Fewer emails, or a break?'), 'pause page opens from the email link');
check(one('SELECT status FROM storytellers WHERE id = ?', [$stId])['status'] === 'active', 'just opening the page changes nothing (safe from link scanners)');
http('POST', "/a/$ptok/pause", ['_csrf' => csrf_from($r['body']), 'action' => 'weekly'], 'fwd2');
check(one('SELECT frequency FROM storytellers WHERE id = ?', [$stId])['frequency'] === 'weekly', 'can switch to once a week');
$r = http('POST', "/u/$ptok", 'List-Unsubscribe=One-Click', 'mailapp', ['Content-Type: application/x-www-form-urlencoded']);
check($r['status'] === 200 && one('SELECT status FROM storytellers WHERE id = ?', [$stId])['status'] === 'paused', 'one-click unsubscribe pauses without a sign-in or form');
check(last_mail('shawn@example.com', 'paused their questions') !== null, 'the account owner is told when questions are paused');
$r = http('GET', "/a/$ptok/pause", null, 'fwd2');
http('POST', "/a/$ptok/pause", ['_csrf' => csrf_from($r['body']), 'action' => 'resume'], 'fwd2');
check(one('SELECT status FROM storytellers WHERE id = ?', [$stId])['status'] === 'active', 'can start questions again');
check(http('POST', '/u/' . str_repeat('0', 32), 'x', 'mailapp')['status'] === 404, 'unknown unsubscribe token does nothing');
$man = json_decode(http('GET', '/manifest.json', null, 'anon')['body'], true);
check(($man['start_url'] ?? '') === '/start' && count($man['icons'] ?? []) === 3, 'web app manifest with icons');
check(str_contains(http('GET', '/sw.js', null, 'anon')['body'], 'slickify-v3') && http('GET', '/offline.html', null, 'anon')['status'] === 200, 'service worker and offline page');
check(str_contains(http('GET', '/dashboard')['body'], 'rel="manifest"') && str_contains(http('GET', '/dashboard')['body'], 'data-install'), 'pages link the manifest and offer installing');
check(str_ends_with(http('GET', '/start')['location'], '/dashboard'), 'home-screen app opens the dashboard for account holders');
http('GET', "/a/$ptok", null, 'momphone');
check(str_ends_with(http('GET', '/start', null, 'momphone')['location'], '/a/' . one('SELECT token FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$stId])['token']), "home-screen app opens a storyteller's latest questions");
check(str_ends_with(http('GET', '/start', null, 'nobody')['location'], '/login'), 'with no session it opens sign-in');
array_map('unlink', glob(storage_path('mail/*.json')));
$r = http('GET', '/login', null, 'momphone2');
http('POST', '/storyteller-signin', ['_csrf' => csrf_from($r['body']), 'email' => 'mom@example.com'], 'momphone2');
$tl = last_mail('mom@example.com', 'sign-in');
check($tl !== null && preg_match('#(/t/[a-f0-9]{64})#', $tl['text'], $tm2) === 1, 'a storyteller can ask for a sign-in link from the sign-in page');
check(str_contains(http('GET', $tm2[1], null, 'momphone2')['location'], '/a/'), 'that link opens her latest questions');
http('POST', '/storyteller-signin', ['_csrf' => csrf_from($r['body']), 'email' => 'nobody@example.com'], 'momphone2');
check(last_mail('nobody@example.com') === null, 'unknown emails get the same page and no email');

echo "Writing help: tidied and fuller versions\n";
$helpAid = Answers::addText($mom, null, null, 'web', "met him at the dance hall. 1965. he asked me twice, um, said no the first time", 1.0, ['title' => 'Meeting Dad', 'era' => 'young_adult']);
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'mom');
check(str_contains($r['body'], "/stories/$helpAid/help") && str_contains($r['body'], 'Help me write this up'), 'her stories offer writing help');
$hcsrf = csrf_from($r['body']);
http('POST', '/a/' . $send['token'] . "/stories/$helpAid/help", ['_csrf' => $hcsrf], 'mom');
$h = one('SELECT * FROM answers WHERE id = ?', [$helpAid]);
check($h['ai_polished'] === 'I met him at the dance hall in 1965. He asked me twice. I said no the first time.' && str_starts_with((string) $h['ai_enhanced'], 'I met him'), 'tidied and fuller versions are created on request');
check($h['text_raw'] === "met him at the dance hall. 1965. he asked me twice, um, said no the first time" && $h['version_used'] === 'original', 'nothing changes until she chooses (never automatic)');
check(!str_contains($h['ai_enhanced'], '—') && !str_contains($h['ai_enhanced'], ' ,'), 'em dashes are removed from AI text, cleanly');
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'mom');
check(str_contains($r['body'], 'Tidied') && str_contains($r['body'], 'Fuller') && str_contains($r['body'], 'Edit this first'), 'she sees both versions with Use and Edit options');
http('POST', '/a/' . $send['token'] . "/stories/$helpAid/use", ['_csrf' => $hcsrf, 'version' => 'enhanced'], 'mom');
$h = one('SELECT * FROM answers WHERE id = ?', [$helpAid]);
check($h['text_raw'] === $h['ai_enhanced'] && $h['version_used'] === 'enhanced' && str_starts_with($h['text_original'], 'met him at the dance hall'), 'choosing the fuller version uses it and keeps her original');
check(str_contains(http('GET', "/storytellers/$stId")['body'], 'Tidied with Slickify'), 'family can see a story was tidied with help');
http('POST', '/a/' . $send['token'] . "/stories/$helpAid/use", ['_csrf' => $hcsrf, 'version' => 'original'], 'mom');
check(one('SELECT text_raw FROM answers WHERE id = ?', [$helpAid])['text_raw'] === "met him at the dance hall. 1965. he asked me twice, um, said no the first time", 'she can switch back to her original words');
check(str_contains(http('GET', '/a/' . $send['token'] . "/stories/$helpAid/edit?from=polished", null, 'mom')['body'], 'I met him at the dance hall in 1965.'), 'she can start editing from the tidied version');
check(http('POST', '/a/' . $send['token'] . "/stories/$helpAid/use", ['_csrf' => $fcsrf, 'version' => 'enhanced'], 'fwd')['status'] === 403, 'a forwarded link cannot change her story with the AI versions');
$ocsrf = csrf_from(http('GET', '/dashboard')['body']);
check(http('POST', "/answers/$helpAid/use", ['_csrf' => $ocsrf, 'version' => 'enhanced'])['status'] === 403, 'the account owner cannot choose a version for her');
$patHelp = Answers::addText($pat, null, null, 'web', 'first job hardware store. swept floors. 2 dollars an hour');
$r = http('GET', '/storytellers/' . $pat['id'], null, 'self');
http('POST', "/answers/$patHelp/help", ['_csrf' => csrf_from($r['body'])], 'self');
check(one('SELECT ai_polished FROM answers WHERE id = ?', [$patHelp])['ai_polished'] !== null, 'telling your own story, writing help works from your account');
array_map('unlink', glob(storage_path('mail/*.json')));
DailySender::send(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'daily');
$dm2 = last_mail('mom@example.com', 'questions for today');
check(str_contains($dm2['html'], 'Two ways to answer') && str_contains($dm2['html'], 'Help me write this up') && str_contains($dm2['text'], 'Help me write this up'), 'question emails explain replying, the link, and where to get writing help');

echo "Encryption and protected details\n";
$raw = q('SELECT text_raw, title FROM answers WHERE id = ?', [$helpAid])->fetch();
check(str_starts_with($raw['text_raw'], Crypto::PREFIX) && str_starts_with($raw['title'], Crypto::PREFIX), 'stories and titles are stored encrypted');
check(str_starts_with(one('SELECT text_raw FROM answers WHERE id = ?', [$helpAid])['text_raw'], 'met him at the dance hall'), 'and read back as normal text');
$rawComment = q("SELECT body FROM reactions WHERE kind = 'comment' LIMIT 1")->fetch();
check($rawComment === false || str_starts_with($rawComment['body'], Crypto::PREFIX), 'comments are stored encrypted');
check(Crypto::dec(Crypto::enc('Écoute — 1965')) === 'Écoute — 1965', 'encryption round-trips accented text');

$secretAid = Answers::addText($mom, null, null, 'web', "Our first dog was Biscuit. My maiden name is Kowalski and we lived on Elm Street.", 1.0, ['title' => 'The Elm Street house', 'era' => 'childhood']);
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'mom');
check(str_contains($r['body'], "/stories/$secretAid/protect") && str_contains($r['body'], 'Protect a detail'), 'her stories offer Protect a detail');
$r = http('GET', '/a/' . $send['token'] . "/stories/$secretAid/protect", null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'Only me'), 'the protect page opens for her');
$pcsrf = csrf_from($r['body']);
check(!str_contains(http('GET', '/a/' . $send['token'] . "/stories/$secretAid/protect", null, 'fwd')['body'], 'Words to protect'), 'a forwarded link cannot open it');
http('POST', '/a/' . $send['token'] . "/stories/$secretAid/protect", ['_csrf' => $pcsrf, 'words' => 'Kowalski', 'visibility' => 'only_me'], 'mom');
http('POST', '/a/' . $send['token'] . "/stories/$secretAid/protect", ['_csrf' => $pcsrf, 'words' => 'Biscuit', 'visibility' => 'family'], 'mom');
$sa = one('SELECT * FROM answers WHERE id = ?', [$secretAid]);
check(!str_contains($sa['text_raw'], 'Kowalski') && !str_contains($sa['text_raw'], 'Biscuit') && preg_match_all(Protect::MARKER, $sa['text_raw']) === 2, 'protected words are replaced by markers in the story');
$pdRaw = q('SELECT value FROM protected_details WHERE answer_id = ?', [$secretAid])->fetchAll();
check(count($pdRaw) === 2 && str_starts_with($pdRaw[0]['value'], Crypto::PREFIX), 'protected details are stored encrypted');
http('POST', '/a/' . $send['token'] . "/stories/$secretAid/protect", ['_csrf' => $pcsrf, 'words' => 'not in the story', 'visibility' => 'only_me'], 'mom');
check((int) one('SELECT COUNT(*) c FROM protected_details WHERE answer_id = ?', [$secretAid])['c'] === 2, 'words that are not in the story are not protected');
$r = http('GET', '/a/' . $send['token'] . '/stories', null, 'mom');
check(str_contains($r['body'], 'Kowalski') && str_contains($r['body'], 'Biscuit') && str_contains($r['body'], 'class="protected"'), 'she still sees her protected details, highlighted');
$fam = http('GET', "/storytellers/$stId")['body'];
check(!str_contains($fam, 'Kowalski') && str_contains($fam, 'private detail'), 'family sees "private detail" for Only me');
check(str_contains($fam, 'Biscuit'), 'family can see a detail shared with family');
check(!str_contains(http('GET', "/storytellers/$stId/export")['body'], 'Kowalski'), 'the family book draft hides Only me details');
$myBook = http('GET', '/a/' . $send['token'] . '/book', null, 'mom')['body'];
check(str_contains($myBook, 'Kowalski') && str_contains($myBook, 'This is your copy'), 'her own book draft shows the real words, with a note');
check(!str_contains(http('GET', '/a/' . $send['token'] . '/book', null, 'fwd')['body'], 'Kowalski'), 'a forwarded link cannot open her book draft');
check(str_contains(http('GET', '/a/' . $send['token'] . '/stories', null, 'mom')['body'], '/book'), 'My stories links to her book draft');
check(!str_contains(Protect::plain($sa['text_raw']), 'Biscuit') && str_contains(Protect::plain($sa['text_raw']), '[private detail]'), 'emails and the AI never get protected details');
$pd = one("SELECT * FROM protected_details WHERE answer_id = ? AND visibility = 'family'", [$secretAid]);
http('POST', '/a/' . $send['token'] . "/stories/$secretAid/protect/{$pd['id']}/visibility", ['_csrf' => $pcsrf, 'visibility' => 'only_me'], 'mom');
check(!str_contains(http('GET', "/storytellers/$stId")['body'], 'Biscuit'), 'she can make a detail Only me');
http('POST', '/a/' . $send['token'] . "/stories/$secretAid/protect/{$pd['id']}/remove", ['_csrf' => $pcsrf], 'mom');
check(str_contains(one('SELECT text_raw FROM answers WHERE id = ?', [$secretAid])['text_raw'], 'Biscuit') && !one('SELECT id FROM protected_details WHERE id = ?', [$pd['id']]), 'unprotecting puts the words back');
check(http('POST', "/answers/$secretAid/protect", ['_csrf' => csrf_from(http('GET', "/storytellers/$stId")['body']), 'words' => 'Elm Street'])['status'] === 403, 'the account owner cannot protect details for her');

$cardAid = Answers::addText($mom, null, null, 'web', "My old Visa was 4111 1111 1111 1111 and my SIN is 130 692 544. We paid 1965 dollars.", 1.0, ['title' => 'Numbers', 'era' => 'midlife']);
$ca = one('SELECT text_raw FROM answers WHERE id = ?', [$cardAid])['text_raw'];
check(!str_contains($ca, '4111') && !str_contains($ca, '130 692 544') && str_contains($ca, '1965 dollars'), 'card and SIN numbers are protected automatically, other numbers are not');
check((int) one("SELECT COUNT(*) c FROM protected_details WHERE answer_id = ? AND visibility = 'only_me'", [$cardAid])['c'] === 2, 'auto-protected numbers are Only me');

check(!one("SELECT id FROM questions WHERE text LIKE '%full names%' OR text LIKE 'What was the name of your first school%' OR text LIKE '%What were their names?%'"), 'questions no longer ask for security-question answers');
$r = http('GET', '/safety', null, 'stranger');
check($r['status'] === 200 && str_contains($r['body'], 'Protect a single detail') && str_contains(http('GET', '/')['body'], '/safety'), 'the Is my story safe? page is public and linked');

echo "Getting to know you and question prompts\n";
$r = http('GET', '/a/' . $send['token'], null, 'mom');
check(str_contains($r['body'], 'Need ideas?'), 'the answer page offers ideas under a question');
$momRow = one('SELECT * FROM storytellers WHERE id = ?', [$stId]);
DailySender::extra($momRow);
check(str_contains((string) (last_mail('mom@example.com', 'Ideas:')['text'] ?? ''), 'Ideas:'), 'question emails show ideas under each question');
q('DELETE FROM storyteller_facts WHERE storyteller_id = ?', [$stId]);
// Start as if none of the getting-to-know-you questions had been sent yet.
q("DELETE sq FROM send_questions sq JOIN sends s ON s.id = sq.send_id JOIN questions q ON q.id = sq.question_id WHERE s.storyteller_id = ? AND q.type = 'foundation'", [$stId]);
$needs = 0; $firstFoundation = null;
for ($i = 0; $i < 40; $i++) {
    foreach (QuestionPicker::pick($momRow)['questions'] as $qq) {
        $needs += $qq['requires'] ? 1 : 0;
        $firstFoundation ??= $qq['type'] === 'foundation' ? $qq['fact_key'] : null;
    }
}
check($needs === 0, 'no questions about children, grandchildren or a partner until we know they apply');
check(in_array($firstFoundation, ['children', 'partner', 'siblings'], true), 'a getting-to-know-you question goes out first');
$childQ = (int) one("SELECT id FROM questions WHERE type = 'foundation' AND fact_key = 'children'")['id'];
Answers::addText($momRow, $childQ, null, 'web', 'No, we never had any.', 1.0);
Jobs::run();
check((Facts::forStoryteller($stId)['children']['answer'] ?? '') === 'no', 'a "no" answer is understood without AI');
$next = array_values(array_filter(QuestionPicker::pick($momRow)['questions'], fn ($qq) => $qq['type'] === 'foundation'));
check(($next[0]['fact_key'] ?? '') === 'partner', 'then the next getting-to-know-you question goes out');
check(!Facts::allows('has_children', Facts::forStoryteller($stId)) && Facts::allows(null, []), 'questions about children stay out when there are none');
putenv('SLICKIFY_FAKE_AI_FACTS=' . json_encode(['answer' => 'yes', 'names' => 'Shawn (53), Mark (50)']));
Answers::addText($momRow, $childQ, null, 'web', 'Two boys, Shawn is 53 and Mark is 50.', 1.0);
Jobs::run();
putenv('SLICKIFY_FAKE_AI_FACTS');
$cf = Facts::forStoryteller($stId)['children'] ?? [];
check(($cf['answer'] ?? '') === 'yes' && $cf['names'] === 'Shawn (53), Mark (50)', 'the AI reads yes and the names from an answer');
check(str_starts_with(q("SELECT names FROM storyteller_facts WHERE storyteller_id = ? AND fact = 'children'", [$stId])->fetch()['names'], Crypto::PREFIX), 'names are stored encrypted');
check(Facts::allows('has_children', Facts::forStoryteller($stId)) && str_contains(Facts::summary($stId), 'Shawn (53)'), 'questions about children open up, and follow-ups know the names');
$r = http('GET', '/a/' . $send['token'] . '/about', null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'About you') && str_contains($r['body'], 'Mark (50)'), 'she can see and change her details on About you');
http('POST', '/a/' . $send['token'] . '/about', ['_csrf' => csrf_from($r['body']), 'children' => 'yes', 'children_names' => 'Shawn (53), Mark (50)', 'partner' => 'yes', 'partner_names' => 'Robert', 'grandchildren' => '', 'siblings' => 'no'], 'mom');
$ff = Facts::forStoryteller($stId);
check(($ff['partner']['names'] ?? '') === 'Robert' && ($ff['siblings']['answer'] ?? '') === 'no' && !isset($ff['grandchildren']), 'saving About you sets, changes and clears details');
check(http('GET', "/storytellers/$stId/about")['status'] === 200, 'the account owner can open Family details');
check(!str_contains(http('GET', '/a/' . $send['token'] . '/about', null, 'fwd')['body'], 'First names'), 'a forwarded link cannot see or change them');

echo "Badges and streaks\n";
Achievements::check($stId);
$got = Achievements::earned($stId);
check(isset($got['first_words'], $got['picture_this'], $got['shared_memory'], $got['own_voice']), 'storytellers earn badges for what they have done');
check(!isset($got['stories_365']), 'badges not earned stay locked');
$r = http('GET', '/a/' . $send['token'] . '/badges', null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'Your badges') && str_contains($r['body'], 'First Words') && str_contains($r['body'], 'personal best'), 'she can see her badges, streak and personal best');
check(str_contains(http('GET', '/a/' . $send['token'] . '/stories', null, 'mom')['body'], '/badges'), 'My stories links to her badges');
check(str_contains(http('GET', "/storytellers/$stId/badges")['body'], 'badges'), 'family can see her badges too');
check(str_contains(http('GET', '/account')['body'], 'Your helper badges'), 'family members have helper badges on their account page');

// A fresh storyteller for streaks: four days in a row, then today.
$sid = insert('storytellers', ['account_id' => $momRow['account_id'], 'name' => 'Streak Test', 'email' => 'streak@example.com', 'birth_year' => 1950, 'frequency' => 'daily']);
$sRow = one('SELECT * FROM storytellers WHERE id = ?', [$sid]);
$tz = new DateTimeZone('America/Edmonton');
$dayIds = [];
foreach ([4, 3, 2, 1] as $back) {
    $dayIds[$back] = $aid = Answers::addText($sRow, null, null, 'web', "Day $back story.", 1.0, ['title' => "Day $back"]);
    $when = (new DateTimeImmutable("today 12:00", $tz))->modify("-$back days")->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    q('UPDATE answers SET created_at = ? WHERE id = ?', [$when, $aid]);
}
Achievements::check($sid);
$sRow = one('SELECT * FROM storytellers WHERE id = ?', [$sid]);
check(Achievements::streak($sRow)['current'] === 4, 'the streak counts days in a row, and today is not over yet');
q('UPDATE storytellers SET best_streak = 4, best_before = 4, streak_noted = 0, streak_note = NULL WHERE id = ?', [$sid]);
q('UPDATE achievements SET announced = 1 WHERE storyteller_id = ?', [$sid]);
$sRow = one('SELECT * FROM storytellers WHERE id = ?', [$sid]);
Answers::addText($sRow, null, null, 'web', 'Today, story five.', 1.0, ['title' => 'Today']);
$sRow = one('SELECT * FROM storytellers WHERE id = ?', [$sid]);
$st5 = Achievements::streak($sRow);
check($st5['current'] === 5 && $st5['best'] === 5, 'telling a story today extends the streak and the personal best');
$note = Achievements::celebration($sid);
check(str_contains((string) $note, 'new personal best: 5 days'), 'passing the old best gets a "new personal best" message');
check(Achievements::celebration($sid) === null, 'each celebration is said only once');
// Move the older days two months back: today stands alone after a long gap.
q('UPDATE answers SET created_at = ? WHERE id IN (?, ?, ?, ?)', [gmdate('Y-m-d H:i:s', time() - 60 * 86400), $dayIds[4], $dayIds[3], $dayIds[2], $dayIds[1]]);
Achievements::check($sid);
$sRow = one('SELECT * FROM storytellers WHERE id = ?', [$sid]);
check(Achievements::streak($sRow)['best'] === 5 && Achievements::streak($sRow)['current'] < 5, 'a broken streak starts over and the personal best stays');
check(isset(Achievements::earned($sid)['welcome_back']), 'coming back after 30 days earns Welcome Back');
q("UPDATE storytellers SET frequency = 'weekly' WHERE id = ?", [$sid]);
check(Achievements::streak(one('SELECT * FROM storytellers WHERE id = ?', [$sid]))['unit'] === 'emails', 'on fewer emails, the streak counts answered emails instead of days');

DailySender::send($momRow);
$mail = last_mail('mom@example.com');
q("INSERT IGNORE INTO achievements (storyteller_id, code, earned_at) VALUES (?, 'holiday', ?)", [$stId, now()]);
q("UPDATE achievements SET announced = 0 WHERE storyteller_id = ? AND code = 'holiday'", [$stId]);
array_map('unlink', glob(storage_path('mail/*.json')));
DailySender::send($momRow);
check(str_contains(last_mail('mom@example.com')['text'] ?? '', 'new badge: Holiday Memories'), 'a new badge is celebrated in the next question email');
check(Digest::sendTo(one("SELECT * FROM users WHERE email = 'shawn@example.com'"), gmdate('Y-m-d H:i:s', time() - 86400)) && str_contains(last_mail('shawn@example.com')['text'] ?? '', 'New badges:'), 'family see new badges in the weekly digest');
q('DELETE FROM storytellers WHERE id = ?', [$sid]);

echo "Share page\n";
$r = http('GET', '/a/' . $send['token'] . '/share', null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'How do you feel like sharing today?'), 'storytellers have a Share page');
check(str_contains($r['body'], 'up for a chat') && str_contains($r['body'], 'Just a quick one') && str_contains($r['body'], 've got a story in mind'), 'it offers the paths, voice first');
check(strpos($r['body'], 'up for a chat') < strpos($r['body'], 'Just a quick one'), 'the conversation comes first');
check((bool) preg_match('/Good (morning|afternoon|evening), [^<]+!/', $r['body']), 'the header greets her for her time of day');
check(str_contains($r['body'], 'Your life story so far') && str_contains($r['body'], ' stories'), 'it shows her stories so far, not a percentage');
check(!str_contains($r['body'], '% told'), 'no percentage anywhere on it');
check(!preg_match('#>Today&\#039;s questions</a>|>Tell a story</a>#', $r['body']) && str_contains($r['body'], '>My stories</a>'), 'the tabs are now Share, My stories and Family');
$fr = http('GET', '/a/' . $send['token'] . '/share', null, 'fwd');
check(!str_contains($fr['body'], 'Your life story so far') && !str_contains($fr['body'], 'in a row'), 'a forwarded link sees the paths but not her streak or story count');
check(!str_contains(http('GET', '/a/' . $send['token'] . '/stories', null, 'mom')['body'], '% told') && !str_contains(http('GET', '/dashboard')['body'], 'of the story told'), 'My stories and the dashboard show stories and pages instead of percentages');
$tellPage = http('GET', '/a/' . $send['token'] . '/tell', null, 'mom')['body'];
check(str_contains($tellPage, 'id="record"') && str_contains($tellPage, 'id="story-text"'), 'Write it and Record it land on the right part of Tell a story');
$stRow = one('SELECT * FROM storytellers WHERE id = ?', [$stId]);
q('UPDATE storytellers SET best_streak = 0 WHERE id = ?', [$stId]);
check(Achievements::streakMessage(['id' => 999999, 'frequency' => 'daily', 'timezone' => 'America/Edmonton', 'best_streak' => 0]) === null, 'no streak line before there is anything to celebrate');
check(str_contains((string) Achievements::streakMessage(['id' => 999999, 'frequency' => 'daily', 'timezone' => 'America/Edmonton', 'best_streak' => 9]), 'Welcome back! Your personal best is 9 days'), 'after a break it welcomes her back and shows her best');

$dash = http('GET', '/dashboard', null, 'self')['body'];
check(str_contains($dash, 'href="/share"') && str_contains($dash, 'Share a story'), 'someone telling their own story can reach Share from the dashboard');
$sr = http('GET', '/share', null, 'self');
check($sr['status'] === 302 && preg_match('#/a/[a-f0-9]{32}/share#', $sr['location']), 'Share a story opens their own Share page');
check(!str_contains(http('GET', '/dashboard')['body'], 'href="/share"'), 'family members who are not storytellers do not get the button');
$selfShare = http('GET', parse_url($sr['location'], PHP_URL_PATH), null, 'self')['body'];
check(str_contains($selfShare, 'How do you feel like sharing today?') && str_contains($selfShare, 'Your life story so far'), 'and they see it as the storyteller, signed in');

echo "The companion\n";
$r = http('GET', '/a/' . $send['token'] . '/talk', null, 'mom');
check($r['status'] === 200 && str_contains($r['body'], 'Talk with Ellie') && preg_match('#class="active"[^>]*>Share</a>#', $r['body']), 'storytellers have a Talk page, under the Share tab');
check(!str_contains(http('GET', '/a/' . $send['token'] . '/talk', null, 'fwd')['body'], 'Start talking'), 'a forwarded link cannot open it');
$tcsrf = csrf_from($r['body']);
$tb = '/a/' . $send['token'] . '/talk';
$t1 = json_decode(http('POST', "$tb/start", ['_csrf' => $tcsrf, 'mode' => 'text'], 'mom')['body'], true);
check(($t1['greeting'] ?? '') !== '' && !empty($t1['conversation_id']), 'a typed conversation starts with a greeting');
$t2 = json_decode(http('POST', "$tb/{$t1['conversation_id']}/say", ['_csrf' => $tcsrf, 'message' => 'I grew up on a farm near Moose Jaw.'], 'mom')['body'], true);
check(($t2['reply'] ?? '') === 'That sounds lovely. What happened next?', 'the companion replies to what she types');
check(count(Companion::turns((int) $t1['conversation_id'])) === 3 && str_starts_with(q('SELECT text FROM conversation_turns WHERE conversation_id = ? LIMIT 1', [$t1['conversation_id']])->fetch()['text'], Crypto::PREFIX), 'conversations are stored encrypted');
$v1 = json_decode(http('POST', "$tb/start", ['_csrf' => $tcsrf, 'mode' => 'voice'], 'mom')['body'], true);
check(($v1['client_secret'] ?? '') === 'ek_test_key' && (int) one('SELECT COUNT(*) c FROM conversations WHERE storyteller_id = ? AND ended_at IS NULL', [$stId])['c'] === 1, 'a voice conversation gets a short-lived key, and an unfinished one is closed');
http('POST', "$tb/{$v1['conversation_id']}/turns", ['_csrf' => $tcsrf, 'turns' => json_encode([
    ['role' => 'companion', 'text' => 'Hello! Tell me about the farm.'],
    ['role' => 'storyteller', 'text' => 'We had cows and a big red barn, and every winter Dad flooded the yard for skating.'],
])], 'mom');
http('POST', "$tb/{$v1['conversation_id']}/end", ['_csrf' => $tcsrf, 'seconds' => 300], 'mom');
check((int) one('SELECT seconds FROM conversations WHERE id = ?', [$v1['conversation_id']])['seconds'] <= 300, 'ending a conversation records its length');
$before = (int) one('SELECT COUNT(*) c FROM answers WHERE storyteller_id = ?', [$stId])['c'];
putenv('SLICKIFY_FAKE_AI_CONVO=' . json_encode(['summary' => 'Talked about the farm near Moose Jaw and skating in winter.', 'stories' => [
    ['title' => 'The farm near Moose Jaw', 'era' => 'childhood', 'text' => 'I grew up on a farm near Moose Jaw. We had cows and a big red barn.'],
    ['title' => 'Skating in the yard', 'era' => 'childhood', 'text' => 'Every winter Dad flooded the yard so we could skate until dark.'],
]]));
Jobs::run();
putenv('SLICKIFY_FAKE_AI_CONVO');
$conv = one('SELECT * FROM conversations WHERE id = ?', [$v1['conversation_id']]);
check((int) $conv['stories_saved'] === 2 && (int) one('SELECT COUNT(*) c FROM answers WHERE storyteller_id = ?', [$stId])['c'] >= $before + 2 && $conv['processed_at'], 'a finished conversation becomes stories in her timeline');
check((bool) one("SELECT id FROM answers WHERE storyteller_id = ? AND channel = 'companion' LIMIT 1", [$stId]), 'stories from conversations are marked as from the companion');
$ins = Companion::instructions(one('SELECT * FROM storytellers WHERE id = ?', [$stId]), 'voice');
check(str_contains($ins, 'Moose Jaw') && str_contains($ins, 'Shawn (53)') && str_contains($ins, '911') && str_contains($ins, 'You are an AI'), 'the companion knows past conversations and family, and the safety rules');
check(str_contains(http('GET', $tb, null, 'mom')['body'], '2 stories saved'), 'her Talk page lists recent conversations');
http('POST', "$tb/settings", ['_csrf' => $tcsrf, 'companion_name' => 'Rose', 'companion_voice' => 'cedar'], 'mom');
$stNow = one('SELECT companion_name, companion_voice FROM storytellers WHERE id = ?', [$stId]);
check($stNow['companion_name'] === 'Rose' && $stNow['companion_voice'] === 'cedar', 'she can choose the companion\'s name and voice');
q("INSERT INTO conversations (storyteller_id, mode, started_at, ended_at, seconds) VALUES (?, 'voice', ?, ?, 3600)", [$stId, now(), now()]);
$v2 = json_decode(http('POST', "$tb/start", ['_csrf' => $tcsrf, 'mode' => 'voice'], 'mom')['body'], true);
check(str_contains($v2['error'] ?? '', 'all the talking time for today'), 'the daily time limit is enforced');

echo "New devices and signing out everywhere\n";
$r = http('GET', '/login', null, 'momtablet');
http('POST', '/storyteller-signin', ['_csrf' => csrf_from($r['body']), 'email' => 'mom@example.com'], 'momtablet');
preg_match('#(/t/[a-f0-9]{64})#', last_mail('mom@example.com', 'sign-in')['text'], $tm3);
http('GET', $tm3[1], null, 'momtablet');
$alert = last_mail('mom@example.com', 'new device');
check($alert !== null && str_contains($alert['subject'], 'New sign-in'), 'a sign-in from a new device emails the storyteller');
$r = http('GET', '/login', null, 'owner2');
http('POST', '/login', ['_csrf' => csrf_from($r['body']), 'email' => 'shawn@example.com'], 'owner2');
preg_match('#http://localhost:8080(/auth/[a-f0-9]{64})#', last_mail('shawn@example.com', 'sign-in')['text'], $m);
http('GET', $m[1], null, 'owner2');
check(http('GET', '/dashboard', null, 'owner2')['status'] === 200, 'the owner is signed in on a second device');
check(last_mail('shawn@example.com', 'new device') !== null, 'and gets a new-device email');
$acct = http('GET', '/account')['body'];
check(str_contains($acct, 'Where you') && str_contains($acct, 'this device'), 'the account page lists devices');
http('POST', '/account/signout-others', ['_csrf' => csrf_from($acct)]);
check(http('GET', '/dashboard', null, 'owner2')['status'] === 302, 'sign out all other devices ends the other session');
check(http('GET', '/dashboard')['status'] === 200, 'and keeps this one signed in');
check(str_contains(http('GET', '/a/' . $send['token'] . '/family', null, 'mom')['body'], 'Sign out all other devices'), 'her Family page has the sign-out button');
preg_match('#http://localhost:8080(/signout-everywhere/[a-f0-9]{64})#', $alert['text'], $rm);
$r = http('GET', $rm[1], null, 'stranger2');
check($r['status'] === 200 && str_contains($r['body'], 'Sign out every device'), '"This wasn\'t me" opens without signing in');
$r = http('POST', $rm[1], ['_csrf' => csrf_from($r['body'])], 'stranger2');
check(str_contains($r['body'], 'Every device is signed out'), 'and signs out every device');
check(!str_contains(http('GET', '/a/' . $send['token'] . '/stories', null, 'mom')['body'], 'See my book draft'), 'her signed-in phone is locked out');
check(http('GET', $rm[1], null, 'stranger3')['status'] === 404, 'the link works once');

echo "Reply parser edge cases\n";
$q3 = [1 => ['text' => 'Where were you born?'], 2 => ['text' => 'Tell me about your first car.'], 3 => ['text' => 'What do you believe in?']];
$p = ReplyParser::split("My first car was a blue Ford Pinto that never started in the cold.", $q3);
check($p[0]['position'] === 2 && $p[0]['confidence'] < 1, 'unnumbered reply guessed by keywords, flagged as a guess');
$p = ReplyParser::split("Q2: the Pinto\nQuestion 3 - kindness", $q3);
check(count($p) === 2 && $p[0]['position'] === 2 && $p[1]['position'] === 3, '"Q2:" and "Question 3 -" formats');
$p = ReplyParser::split("2\nIt was a Pinto.", $q3);
check(count($p) === 1 && $p[0]['position'] === 2 && $p[0]['text'] === 'It was a Pinto.', 'bare number on its own line');
check(ReplyParser::clean("Hello\n-- \nMom\nsig") === 'Hello', 'signature removed');

echo $fails ? "\n$fails FAILED\n" : "\nAll checks passed\n";
exit($fails ? 1 : 0);

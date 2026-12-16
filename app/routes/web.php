<?php
declare(strict_types=1);

// [method, path regex with named groups, handler]
return [

    // ---------- Public ----------

    ['GET', '/', function () {
        view('home', ['title' => 'Life stories that deserve to be told']);
    }],

    // Where the home-screen app opens: your dashboard, or a storyteller's latest questions.
    ['GET', '/start', function () {
        if (current_user()) {
            redirect('/dashboard');
        }
        $stId = (int) ($_SESSION['storyteller_id'] ?? 0);
        if (!$stId && !empty($_SESSION['last_send_token'])) {
            $stId = (int) (one('SELECT storyteller_id FROM sends WHERE token = ?', [$_SESSION['last_send_token']])['storyteller_id'] ?? 0);
        }
        if ($stId && ($latest = one('SELECT token FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$stId]))) {
            redirect('/a/' . $latest['token']);
        }
        redirect('/login');
    }],

    // Storytellers have no password: they can ask for a sign-in link by email from the sign-in page.
    ['POST', '/storyteller-signin', function () {
        $email = mb_strtolower(post('email'));
        if (rate_limited('teller-email:' . $email, 5, 3600) || rate_limited('teller-ip:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) {
            abort(429, 'Too many sign-in emails requested. Please wait a while and try again.');
        }
        if (valid_email($email)) {
            $st = one('SELECT * FROM storytellers WHERE email = ? ORDER BY id DESC LIMIT 1', [$email]);
            $latest = $st ? one('SELECT token FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$st['id']]) : null;
            if ($latest) {
                Auth::sendTellerLink($st, '/a/' . $latest['token']);
            }
        }
        view('check_email', ['title' => 'Check your email', 'email' => $email]);
    }],

    ['GET', '/safety', function () {
        view('safety', ['title' => 'Is my story safe?']);
    }],

    ['GET', '/privacy', function () {
        view('privacy', ['title' => 'Privacy policy', 'updated' => 'December 13, 2026']);
    }],

    ['GET', '/terms', function () {
        view('terms', ['title' => 'Terms of use', 'updated' => 'December 13, 2026']);
    }],

    ['GET', '/signup', function () {
        view('signup', ['title' => 'Start a life story']);
    }],

    ['POST', '/signup', function () {
        $name = mb_substr(post('name'), 0, 190);
        $email = mb_strtolower(post('email'));
        $for = post('for') === 'self' ? 'self' : 'family';
        if ($name === '' || !valid_email($email)) {
            flash('Please enter your name and a valid email address.');
            redirect('/signup');
        }
        if (rate_limited('signup:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 3600)) {
            abort(429, 'Too many attempts. Please wait a while and try again.');
        }
        $user = one('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$user) {
            db()->beginTransaction();
            $accountId = insert('accounts', ['name' => first_name($name) . "'s family"]);
            $userId = insert('users', ['account_id' => $accountId, 'email' => $email, 'name' => $name, 'role' => 'owner', 'signup_for' => $for]);
            db()->commit();
            $user = one('SELECT * FROM users WHERE id = ?', [$userId]);
            Auth::sendLoginEmail($user, $for === 'self'
                ? 'Welcome to Slickify. Click below to finish setting up your life story.'
                : 'Welcome to Slickify. Click below to set up the first storyteller.');
        } else {
            Auth::sendLoginEmail($user);
        }
        $_SESSION['after_login'] = '/storytellers/new';
        view('check_email', ['title' => 'Check your email', 'email' => $email]);
    }],

    ['GET', '/login', function () {
        if (current_user()) {
            redirect('/dashboard');
        }
        view('login', ['title' => 'Sign in']);
    }],

    ['POST', '/login', function () {
        $email = mb_strtolower(post('email'));
        if (rate_limited('login:' . $email, 5, 3600) || rate_limited('loginip:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) {
            abort(429, 'Too many sign-in emails requested. Please wait a while and try again.');
        }
        if (valid_email($email) && ($user = one('SELECT * FROM users WHERE email = ?', [$email]))) {
            Auth::sendLoginEmail($user);
        }
        // Same response either way, so the form can't be used to check who has an account.
        view('check_email', ['title' => 'Check your email', 'email' => $email]);
    }],

    ['GET', '/auth/(?<token>[a-f0-9]{64})', function (string $token) {
        $user = Auth::consume($token);
        if (!$user) {
            abort(403, 'That sign-in link has expired or was already used. Request a new one from the sign-in page.');
        }
        login_user($user);
        $next = $_SESSION['after_login'] ?? '/dashboard';
        unset($_SESSION['after_login']);
        redirect(str_starts_with($next, '/') && !str_starts_with($next, '//') ? $next : '/dashboard');
    }],

    // "This wasn't me" link from the new-device email. Works without signing in.
    ['GET', '/signout-everywhere/(?<token>[a-f0-9]{64})', function (string $token) {
        $found = Devices::fromRevokeToken($token);
        if (!$found) {
            abort(404, 'That link has expired. Open any Slickify email to sign in, then use "Sign out all other devices".');
        }
        view('signout_everywhere', ['title' => 'Sign out every device', 'done' => false, 'desc' => $found[2]['description']]);
    }],

    ['POST', '/signout-everywhere/(?<token>[a-f0-9]{64})', function (string $token) {
        $found = Devices::fromRevokeToken($token);
        if (!$found) {
            abort(404);
        }
        Devices::signOutEverywhere($found[0], $found[1]);
        q('UPDATE known_devices SET revoke_hash = NULL WHERE id = ?', [$found[2]['id']]);
        view('signout_everywhere', ['title' => 'Signed out', 'done' => true, 'desc' => '']);
    }],

    ['POST', '/account/signout-others', function () {
        $user = require_user();
        Devices::signOutEverywhere('user', (int) $user['id'], true);
        flash('Done. Every other device is signed out.');
        redirect('/account#devices');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/signout-others', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        if ((int) ($_SESSION['storyteller_id'] ?? 0) === (int) $st['id']) {
            Devices::signOutEverywhere('storyteller', (int) $st['id'], true);
        } else {
            Devices::signOutEverywhere('user', (int) current_user()['id'], true);
        }
        flash('Done. Every other device is signed out.');
        redirect("/a/$token/family#devices");
    }],

    ['POST', '/logout', function () {
        $_SESSION = [];
        session_destroy();
        redirect('/');
    }],

    // ---------- Subscriber and family ----------

    ['GET', '/dashboard', function () {
        $user = require_user();
        $storytellers = visible_storytellers($user);
        if (!$storytellers && $user['role'] === 'owner') {
            redirect('/storytellers/new');
        }
        foreach ($storytellers as &$st) {
            $st['summary'] = Coverage::summary($st)['text'];
        }
        unset($st);
        view('dashboard', ['title' => 'Your storytellers', 'user' => $user, 'storytellers' => $storytellers]);
    }],

    ['GET', '/storytellers/new', function () {
        $user = require_owner();
        $hasSelf = (bool) one('SELECT id FROM storytellers WHERE user_id = ?', [$user['id']]);
        $for = $_GET['for'] ?? $user['signup_for'];
        $self = $for === 'self' && !$hasSelf;
        view('storyteller_form', [
            'title'   => $self ? 'Set up your life story' : 'Add a storyteller',
            'st'      => null,
            'self'    => $self,
            'hasSelf' => $hasSelf,
            'user'    => $user,
        ]);
    }],

    ['POST', '/storytellers', function () {
        $user = require_owner();
        $data = storyteller_input();
        $data['account_id'] = $user['account_id'];
        $self = post('for') === 'self' && !one('SELECT id FROM storytellers WHERE user_id = ?', [$user['id']]);
        if ($self) {
            $data['user_id'] = $user['id'];
        }
        $id = insert('storytellers', $data);
        foreach (all("SELECT id FROM users WHERE account_id = ? AND role = 'family'", [$user['account_id']]) as $fam) {
            grant_access($id, (int) $fam['id'], (int) $user['id']);
        }
        flash($self
            ? "You're set. Your first questions arrive at " . hour_label((int) $data['send_hour']) . '. Or send the first set now.'
            : 'Added ' . first_name($data['name']) . '. The first questions go out at ' . hour_label((int) $data['send_hour']) . ' their time. You can also send the first set now.');
        redirect('/storytellers/' . $id);
    }],

    ['GET', '/storytellers/(?<id>\d+)', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        $era = isset($_GET['era']) && isset(Eras::ALL[$_GET['era']]) ? $_GET['era'] : null;
        $params = [$st['id']];
        $sql = "SELECT a.*, COALESCE(q.text, a.title) AS question, COALESCE(q.era, a.era) AS era, q.category, u.name AS added_by_name
                FROM answers a LEFT JOIN questions q ON q.id = a.question_id LEFT JOIN users u ON u.id = a.added_by
                WHERE a.storyteller_id = ?";
        if ($era) {
            $sql .= ' AND COALESCE(q.era, a.era) = ?';
            $params[] = $era;
        }
        $answers = all($sql . ' ORDER BY a.created_at DESC, a.id DESC LIMIT 200', $params);
        $ids = array_column($answers, 'id') ?: [0];
        $in = implode(',', array_map('intval', $ids));
        $media = $reactions = [];
        foreach (all("SELECT * FROM media WHERE answer_id IN ($in)") as $m) {
            $media[$m['answer_id']][] = $m;
        }
        foreach (all("SELECT r.*, u.name AS user_name FROM reactions r JOIN users u ON u.id = r.user_id WHERE r.answer_id IN ($in) ORDER BY r.created_at") as $r) {
            $reactions[$r['answer_id']][] = $r;
        }
        $sendQuestions = [];
        foreach (array_unique(array_filter(array_column($answers, 'send_id'))) as $sid) {
            $sendQuestions[$sid] = Answers::sendQuestions((int) $sid);
        }
        $pending = $user['role'] === 'owner' ? all(
            "SELECT q.*, COALESCE(sq.text, a.title) AS source, a.text_raw AS source_text
             FROM questions q
             LEFT JOIN answers a ON a.id = q.source_answer_id
             LEFT JOIN questions sq ON sq.id = a.question_id
             WHERE q.storyteller_id = ? AND q.approved = 0 ORDER BY q.id",
            [$st['id']]
        ) : [];
        $suggested = all(
            "SELECT q.* FROM questions q
             WHERE q.storyteller_id = ? AND q.approved = 1
               AND NOT EXISTS (SELECT 1 FROM send_questions sq WHERE sq.question_id = q.id)
             ORDER BY q.id LIMIT 20",
            [$st['id']]
        );
        view('storyteller_show', [
            'title'         => $st['name'],
            'user'          => $user,
            'isSelf'        => (int) $st['user_id'] === (int) $user['id'],
            'st'            => $st,
            'answers'       => $answers,
            'media'         => $media,
            'reactions'     => $reactions,
            'sendQuestions' => $sendQuestions,
            'coverage'      => Coverage::report($st),
            'summary'       => Coverage::summary($st),
            'filterEra'     => $era,
            'suggested'     => $suggested,
            'pending'       => $pending,
        ]);
    }],

    ['GET', '/storytellers/(?<id>\d+)/settings', function (string $id) {
        require_owner();
        $st = account_storyteller((int) $id);
        view('storyteller_form', ['title' => 'Settings', 'st' => $st, 'self' => (int) $st['user_id'] === (int) current_user()['id'], 'hasSelf' => true, 'user' => current_user()]);
    }],

    ['POST', '/storytellers/(?<id>\d+)/settings', function (string $id) {
        require_owner();
        $st = account_storyteller((int) $id);
        $data = storyteller_input();
        $data['status'] = post('status') === 'paused' ? 'paused' : 'active';
        $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($data)));
        q("UPDATE storytellers SET $sets WHERE id = ?", [...array_values($data), $st['id']]);
        flash('Settings saved.');
        redirect('/storytellers/' . $st['id']);
    }],

    ['GET', '/storytellers/(?<id>\d+)/badges', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        view('badges', badges_view($st, (int) $st['user_id'] === (int) $user['id'], "/storytellers/$id"));
    }],

    ['GET', '/storytellers/(?<id>\d+)/about', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        about_access($user, $st);
        view('about', about_view($st, (int) $st['user_id'] === (int) $user['id'], "/storytellers/$id/about", "/storytellers/$id"));
    }],

    ['POST', '/storytellers/(?<id>\d+)/about', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        about_access($user, $st);
        save_about($st);
        redirect("/storytellers/$id");
    }],

    ['POST', '/storytellers/(?<id>\d+)/send-now', function (string $id) {
        require_owner();
        $st = account_storyteller((int) $id);
        DailySender::send($st, 'daily');
        flash('Sent today\'s questions to ' . $st['email'] . '.');
        redirect('/storytellers/' . $st['id']);
    }],

    ['POST', '/storytellers/(?<id>\d+)/questions', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        $text = mb_substr(post('text'), 0, 500);
        $category = in_array(post('category'), ['fact', 'story', 'view'], true) ? post('category') : 'story';
        $era = isset(Eras::ALL[post('era')]) ? post('era') : 'whole_life';
        if (mb_strlen($text) < 8) {
            flash('Please write out the question.');
        } else {
            insert('questions', [
                'text' => $text, 'category' => $category, 'era' => $era, 'type' => 'family',
                'storyteller_id' => $st['id'], 'submitted_by' => $user['id'],
            ]);
            flash('Thanks. Your question will be in one of the next sends.');
        }
        redirect('/storytellers/' . $st['id'] . '#suggest');
    }],

    ['POST', '/questions/(?<id>\d+)/review', function (string $id) {
        $user = require_owner();
        $q = one(
            'SELECT q.* FROM questions q JOIN storytellers s ON s.id = q.storyteller_id WHERE q.id = ? AND s.account_id = ?',
            [(int) $id, $user['account_id']]
        );
        if (!$q) {
            abort(404);
        }
        if (post('action') === 'dismiss') {
            q('DELETE FROM questions WHERE id = ?', [$q['id']]);
            flash('Dismissed.');
        } else {
            $text = mb_substr(post('text'), 0, 300) ?: $q['text'];
            q('UPDATE questions SET text = ?, approved = 1 WHERE id = ?', [$text, $q['id']]);
            flash('Added. It will go out in one of the next emails.');
        }
        redirect('/storytellers/' . $q['storyteller_id'] . '#follow-ups');
    }],

    ['GET', '/storytellers/(?<id>\d+)/export', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        // The storyteller sees her own protected words; family sees only what she shared with them.
        book_export($st, (int) ($st['user_id'] ?? 0) === (int) $user['id'] ? 'teller' : 'family');
    }],

    ['GET', '/a/(?<token>[a-f0-9]{32})/about', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        view('about', about_view($st, true, "/a/$token/about", "/a/$token/stories") + ['navToken' => $token], 'layout_teller');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/about', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        save_about($st);
        redirect("/a/$token/stories");
    }],

    ['GET', '/a/(?<token>[a-f0-9]{32})/badges', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        view('badges', badges_view($st, true, "/a/$token/stories") + ['navToken' => $token], 'layout_teller');
    }],

    // An account holder telling their own story: straight to their Share page.
    ['GET', '/share', function () {
        $user = require_user();
        $st = one('SELECT * FROM storytellers WHERE user_id = ? ORDER BY id LIMIT 1', [$user['id']]);
        if (!$st) {
            flash("You're not set up as a storyteller yet. Add yourself to start telling your own story.");
            redirect('/dashboard');
        }
        $send = one("SELECT token FROM sends WHERE storyteller_id = ? AND sent_at > ? ORDER BY sent_at DESC, id DESC LIMIT 1",
            [$st['id'], gmdate('Y-m-d H:i:s', time() - 50 * 86400)]);
        if (!$send) {
            DailySender::extra($st); // first questions, so the Share page has a home
            $send = one('SELECT token FROM sends WHERE storyteller_id = ? ORDER BY id DESC LIMIT 1', [$st['id']]);
        }
        redirect('/a/' . $send['token'] . '/share');
    }],

    // ---------- Share: the storyteller's home, three ways to share ----------

    ['GET', '/a/(?<token>[a-f0-9]{32})/share', function (string $token) {
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        $today = one("SELECT * FROM sends WHERE storyteller_id = ? AND emailed = 1 ORDER BY sent_at DESC, id DESC LIMIT 1", [$st['id']]);
        $todayQuestions = $today ? array_values(Answers::sendQuestions((int) $today['id'])) : [];
        $answered = $today ? array_map('intval', array_column(all('SELECT DISTINCT question_id FROM answers WHERE send_id = ? AND question_id IS NOT NULL', [$today['id']]), 'question_id')) : [];
        $todayLeft = array_values(array_filter($todayQuestions, fn ($q) => !in_array((int) $q['id'], $answered, true)));
        view('share', [
            'title' => 'Share', 'st' => $st, 'navToken' => $token, 'base' => "/a/$token",
            'today' => $today, 'todayQuestions' => $todayQuestions, 'todayLeft' => $todayLeft,
            // Streak and story counts only for the storyteller herself, not a forwarded link.
            'companionOn' => Companion::enabled(), 'signedIn' => teller_signed_in($st),
            'streakMessage' => teller_signed_in($st) ? Achievements::streakMessage($st) : null,
            'summary' => Coverage::summary($st),
        ], 'layout_teller');
    }],

    // ---------- The companion ----------

    ['GET', '/a/(?<token>[a-f0-9]{32})/talk', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        if (!Companion::enabled()) {
            abort(404);
        }
        $recent = all('SELECT * FROM conversations WHERE storyteller_id = ? AND ended_at IS NOT NULL ORDER BY started_at DESC LIMIT 5', [$st['id']]);
        view('talk', ['title' => 'Talk', 'st' => $st, 'navToken' => $token, 'base' => "/a/$token/talk",
            'left' => Companion::secondsLeftToday($st), 'recent' => $recent], 'layout_teller');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/talk/start', function (string $token) {
        header('Content-Type: application/json');
        [, $st] = teller($token);
        if (!teller_signed_in($st)) {
            http_response_code(403);
            echo json_encode(['error' => 'Please sign in again.']);
            return;
        }
        try {
            echo json_encode(Companion::start($st, post('mode') === 'text' ? 'text' : 'voice'));
        } catch (Throwable $e) {
            log_line('error', 'companion start: ' . $e->getMessage());
            http_response_code(502);
            echo json_encode(['error' => "Sorry, I couldn't start a conversation just now. Please try again in a minute."]);
        }
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/talk/(?<cid>\d+)/(?<action>say|turns|end)', function (string $token, string $cid, string $action) {
        header('Content-Type: application/json');
        [, $st] = teller($token);
        $c = one('SELECT * FROM conversations WHERE id = ? AND storyteller_id = ?', [(int) $cid, $st['id']]);
        if (!$c || !teller_signed_in($st)) {
            http_response_code(403);
            echo json_encode(['error' => 'Please sign in again.']);
            return;
        }
        if ($action === 'end') {
            Companion::end((int) $c['id'], post('seconds') !== '' ? (int) post('seconds') : null);
            echo json_encode(['ok' => true]);
            return;
        }
        if ($c['ended_at']) {
            http_response_code(409);
            echo json_encode(['error' => 'This conversation has ended.']);
            return;
        }
        if ($action === 'turns') {
            $turns = json_decode(post('turns'), true);
            foreach (array_slice(is_array($turns) ? $turns : [], 0, 50) as $t) {
                if (is_array($t) && isset($t['role'], $t['text']) && is_string($t['text'])) {
                    Companion::addTurn((int) $c['id'], $t['role'] === 'companion' ? 'companion' : 'storyteller', $t['text']);
                }
            }
            echo json_encode(['ok' => true]);
            return;
        }
        $elapsed = time() - strtotime($c['started_at'] . ' UTC');
        if ($elapsed > Companion::maxSessionSeconds() || Companion::secondsLeftToday($st) <= 0 || rate_limited('companion-say:' . $st['id'], 60, 60)) {
            echo json_encode(['reply' => "Let's stop here for today. Thank you for sharing. I'll save your stories for your family.", 'done' => true]);
            return;
        }
        try {
            echo json_encode(['reply' => Companion::reply((int) $c['id'], $st, mb_substr(post('message'), 0, 4000))]);
        } catch (Throwable $e) {
            log_line('error', 'companion reply: ' . $e->getMessage());
            http_response_code(502);
            echo json_encode(['error' => "Sorry, I didn't catch that. Could you try again?"]);
        }
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/talk/settings', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        $name = trim(mb_substr(preg_replace('/[^\p{L}\p{M} \'-]/u', '', post('companion_name')), 0, 40));
        $voice = isset(Companion::VOICES[post('companion_voice')]) ? post('companion_voice') : 'marin';
        q('UPDATE storytellers SET companion_name = ?, companion_voice = ? WHERE id = ?', [$name !== '' ? $name : 'Ellie', $voice, $st['id']]);
        flash('Saved. Your companion will use this name and voice from the next conversation.');
        redirect("/a/$token/talk");
    }],

    // Her own book draft, with every protected word showing.
    ['GET', '/a/(?<token>[a-f0-9]{32})/book', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        book_export($st, 'teller', "/a/$token/stories");
    }],

    ['POST', '/answers/(?<id>\d+)/react', function (string $id) {
        $user = require_user();
        $a = member_answer((int) $id);
        if (post('kind') === 'comment') {
            $body = mb_substr(post('body'), 0, 2000);
            if ($body !== '') {
                insert('reactions', ['answer_id' => $a['id'], 'user_id' => $user['id'], 'kind' => 'comment', 'body' => enc($body)]);
            }
        } else {
            $existing = one("SELECT id FROM reactions WHERE answer_id = ? AND user_id = ? AND kind = 'heart'", [$a['id'], $user['id']]);
            $existing
                ? q('DELETE FROM reactions WHERE id = ?', [$existing['id']])
                : insert('reactions', ['answer_id' => $a['id'], 'user_id' => $user['id'], 'kind' => 'heart']);
        }
        Achievements::check((int) $a['storyteller_id']);
        Achievements::checkUser((int) $user['id']);
        redirect('/storytellers/' . $a['storyteller_id'] . '#answer-' . $a['id']);
    }],

    ['POST', '/answers/(?<id>\d+)/question', function (string $id) {
        require_owner();
        $a = member_answer((int) $id);
        $qid = (int) post('question_id');
        $valid = $a['send_id'] ? array_column(Answers::sendQuestions((int) $a['send_id']), 'id') : [];
        if (in_array($qid, array_map('intval', $valid), true)) {
            q('UPDATE answers SET question_id = ?, match_confidence = 1.00 WHERE id = ?', [$qid, $a['id']]);
            flash('Updated.');
        }
        redirect('/storytellers/' . $a['storyteller_id'] . '#answer-' . $a['id']);
    }],

    ['GET', '/media/(?<id>\d+)', function (string $id) {
        $m = one('SELECT m.*, a.storyteller_id, s.account_id, s.user_id AS st_user_id FROM media m JOIN answers a ON a.id = m.answer_id JOIN storytellers s ON s.id = a.storyteller_id WHERE m.id = ?', [(int) $id]);
        if (!$m) {
            abort(404);
        }
        $user = current_user();
        $teller = session_storyteller();
        $allowed = ($user && can_see($user, ['id' => $m['storyteller_id'], 'account_id' => $m['account_id'], 'user_id' => $m['st_user_id']]))
            || ($teller && (int) $teller['id'] === (int) $m['storyteller_id']);
        if (!$allowed) {
            abort(403);
        }
        $file = storage_path($m['path']);
        if (!is_file($file)) {
            abort(404);
        }
        $bytes = Crypto::decBytes((string) file_get_contents($file));
        header('Content-Type: ' . $m['mime']);
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, max-age=86400');
        echo $bytes;
    }],

    ['GET', '/account', function () {
        $user = require_user();
        $members = all('SELECT * FROM users WHERE account_id = ? ORDER BY role DESC, id', [$user['account_id']]);
        $storytellers = all('SELECT * FROM storytellers WHERE account_id = ? ORDER BY id', [$user['account_id']]);
        $access = [];
        foreach (all('SELECT a.* FROM storyteller_access a JOIN users u ON u.id = a.user_id WHERE u.account_id = ?', [$user['account_id']]) as $row) {
            $access[$row['user_id']][$row['storyteller_id']] = true;
        }
        view('account', ['title' => 'Account and family', 'user' => $user, 'members' => $members, 'storytellers' => $storytellers, 'access' => $access, 'devicesCard' => devices_card('user', (int) $user['id'], '/account/signout-others')]);
    }],

    ['POST', '/account', function () {
        $user = require_user();
        q('UPDATE users SET name = ?, wants_digest = ? WHERE id = ?', [mb_substr(post('name'), 0, 190) ?: $user['name'], post('wants_digest') === '1' ? 1 : 0, $user['id']]);
        flash('Saved.');
        redirect('/account');
    }],

    ['POST', '/account/invite', function () {
        $user = require_owner();
        $ids = array_map('intval', (array) ($_POST['storytellers'] ?? []));
        $valid = array_column(all('SELECT id FROM storytellers WHERE account_id = ?', [$user['account_id']]), 'id');
        $ids = array_values(array_intersect($ids, array_map('intval', $valid)));
        flash(invite_family((int) $user['account_id'], post('name'), mb_strtolower(post('email')),
            first_name($user['name']) . ' invited you to follow along on Slickify, where your family\'s life stories are being collected.',
            $ids, (int) $user['id']));
        redirect('/account');
    }],

    ['POST', '/account/access', function () {
        $user = require_owner();
        $stIds = array_map('intval', array_column(all('SELECT id FROM storytellers WHERE account_id = ?', [$user['account_id']]), 'id'));
        $members = all("SELECT id FROM users WHERE account_id = ? AND role = 'family'", [$user['account_id']]);
        $grid = (array) ($_POST['access'] ?? []);
        foreach ($members as $m) {
            foreach ($stIds as $sid) {
                if (!empty($grid[$m['id']][$sid])) {
                    grant_access($sid, (int) $m['id'], (int) $user['id']);
                } else {
                    q('DELETE FROM storyteller_access WHERE storyteller_id = ? AND user_id = ?', [$sid, $m['id']]);
                }
            }
        }
        flash('Access updated.');
        redirect('/account#access');
    }],

    ['POST', '/account/members/(?<id>\d+)/remove', function (string $id) {
        $user = require_owner();
        q("DELETE FROM users WHERE id = ? AND account_id = ? AND role = 'family'", [(int) $id, $user['account_id']]);
        flash('Removed.');
        redirect('/account');
    }],

    // ---------- Storyteller (answer link from the email) ----------

    ['GET', '/a/(?<token>[a-f0-9]{32})', function (string $token) {
        $send = answer_send($token);
        $_SESSION['last_send_token'] = $token;
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        $questions = Answers::sendQuestions((int) $send['id']);
        $answered = [];
        foreach (all('SELECT question_id, COUNT(*) c FROM answers WHERE send_id = ? GROUP BY question_id', [$send['id']]) as $r) {
            $answered[(int) $r['question_id']] = (int) $r['c'];
        }
        view('answer', [
            'title' => 'Your questions', 'st' => $st, 'send' => $send,
            'questions' => $questions, 'answered' => $answered, 'navToken' => $token,
        ], 'layout_teller');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/answer', function (string $token) {
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        $qid = send_question_id($send, (int) post('question_id'));
        $text = mb_substr(post('text'), 0, 60000);
        $photo = $_FILES['photo'] ?? null;
        $hasPhoto = $photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
        if ($text === '' && !$hasPhoto) {
            flash('Write a few words first, or record your voice.');
            redirect('/a/' . $token . '#q' . $qid);
        }
        $answerId = Answers::addText($st, $qid, (int) $send['id'], 'web', $text);
        if ($hasPhoto && $photo['size'] <= Answers::MAX_UPLOAD_BYTES) {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']) ?: '';
            if (Answers::isImage($mime)) {
                Answers::addImage($answerId, (int) $st['id'], (string) file_get_contents($photo['tmp_name']), $mime, (string) $photo['name']);
            }
        }
        flash(with_celebration(Protect::$lastMasked
            ? 'Saved. We spotted a card or SIN number in your answer and protected it, so only you can see it.'
            : "Saved. Thank you! Want help writing it up? Open My stories and tap 'Help me write this up'.", $st));
        redirect('/a/' . $token);
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/voice', function (string $token) {
        header('Content-Type: application/json');
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        $qid = send_question_id($send, (int) post('question_id'));
        voice_upload($st, $qid, (int) $send['id']);
    }],

    // ---------- Stories told without a question ----------

    ['GET', '/a/(?<token>[a-f0-9]{32})/tell', function (string $token) {
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        view('tell', ['title' => 'Tell a story', 'st' => $st, 'base' => '/a/' . $token, 'self' => true, 'navToken' => $token], 'layout_teller');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/tell', function (string $token) {
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        save_free_story($st, '/a/' . $token . '/tell');
        flash(with_celebration('Saved. Thank you for sharing that.', $st));
        redirect('/a/' . $token . '/stories');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/tell/voice', function (string $token) {
        header('Content-Type: application/json');
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        voice_upload($st, null, null, free_story_fields($st));
    }],

    ['GET', '/a/(?<token>[a-f0-9]{32})/stories', function (string $token) {
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        require_teller_signin($st, $token);
        $answers = all(
            "SELECT a.*, COALESCE(q.text, a.title) AS question, COALESCE(q.era, a.era) AS era, u.name AS added_by_name
             FROM answers a LEFT JOIN questions q ON q.id = a.question_id LEFT JOIN users u ON u.id = a.added_by
             WHERE a.storyteller_id = ? ORDER BY a.created_at DESC, a.id DESC LIMIT 200",
            [$st['id']]
        );
        $in = implode(',', array_map('intval', array_column($answers, 'id') ?: [0]));
        $media = [];
        foreach (all("SELECT * FROM media WHERE answer_id IN ($in)") as $m) {
            $media[$m['answer_id']][] = $m;
        }
        view('my_stories', [
            'title' => 'My stories', 'st' => $st, 'answers' => $answers, 'media' => $media,
            'summary' => Coverage::summary($st), 'navToken' => $token,
        ], 'layout_teller');
    }],

    // Pause or fewer emails: open to anyone with the question link, on purpose. Stopping emails should be easy.
    ['GET', '/a/(?<token>[a-f0-9]{32})/pause', function (string $token) {
        [, $st] = teller($token);
        view('pause', ['title' => 'Email settings', 'st' => $st, 'navToken' => $token], 'layout_teller');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/pause', function (string $token) {
        [, $st] = teller($token);
        $action = post('action');
        $msg = change_delivery($st, $action, 'page');
        flash($msg);
        redirect('/a/' . $token . '/pause');
    }],

    // Storyteller sign-in: the link only ever goes to the storyteller's own email address.
    ['POST', '/a/(?<token>[a-f0-9]{32})/signin', function (string $token) {
        [, $st] = teller($token);
        if (rate_limited('teller-signin:' . $st['id'], 5, 3600)) {
            abort(429, 'Too many sign-in emails requested. Please wait a while and try again.');
        }
        $next = post('next');
        $next = preg_match('#^/a/' . $token . '(/[a-z0-9/]*)?$#', $next) ? $next : '/a/' . $token . '/stories';
        Auth::sendTellerLink($st, $next);
        view('teller_check_email', ['title' => 'Check your email', 'st' => $st, 'navToken' => $token], 'layout_teller');
    }],

    ['GET', '/t/(?<token>[a-f0-9]{64})', function (string $token) {
        $found = Auth::consumeTeller($token);
        if (!$found) {
            abort(403, 'That sign-in link has expired or was already used. Open any Slickify email and tap My stories to get a new one.');
        }
        [$stId, $next] = $found;
        login_storyteller($stId);
        redirect(str_starts_with($next, '/a/') ? $next : '/');
    }],

    // Family: the storyteller decides who can read and add to their story.
    ['GET', '/a/(?<token>[a-f0-9]{32})/family', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        $members = array_values(array_filter(
            all('SELECT * FROM users WHERE account_id = ? ORDER BY role DESC, id', [$st['account_id']]),
            fn ($u) => can_see($u, $st)
        ));
        $asTeller = (int) ($_SESSION['storyteller_id'] ?? 0) === (int) $st['id'];
        $devicesCard = devices_card($asTeller ? 'storyteller' : 'user', $asTeller ? (int) $st['id'] : (int) current_user()['id'], "/a/$token/signout-others");
        view('family', ['title' => 'Family', 'st' => $st, 'navToken' => $token, 'members' => $members, 'devicesCard' => $devicesCard], 'layout_teller');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/family/invite', function (string $token) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        if (rate_limited('invite:' . $st['id'], 20, 86400)) {
            abort(429, 'That is a lot of invitations for one day. Please try again tomorrow.');
        }
        $msg = invite_family((int) $st['account_id'], post('name'), mb_strtolower(post('email')),
            first_name($st['name']) . ' invited you to read and add to their life story on Slickify.', [(int) $st['id']]);
        flash($msg);
        redirect('/a/' . $token . '/family');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/family/(?<uid>\d+)/remove', function (string $token, string $uid) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        $member = one("SELECT * FROM users WHERE id = ? AND account_id = ? AND role = 'family'", [(int) $uid, $st['account_id']]);
        if ($member && (int) $member['id'] !== (int) ($st['user_id'] ?? 0)) {
            q('DELETE FROM storyteller_access WHERE storyteller_id = ? AND user_id = ?', [$st['id'], $member['id']]);
            // Nothing left to see: remove them from the family account entirely.
            if (!one('SELECT 1 FROM storyteller_access WHERE user_id = ?', [$member['id']])) {
                q('DELETE FROM users WHERE id = ?', [$member['id']]);
            }
        }
        flash('Removed. They can no longer see your stories.');
        redirect('/a/' . $token . '/family');
    }],

    // Editing: only the storyteller edits their own words. The original wording is kept.
    ['GET', '/a/(?<token>[a-f0-9]{32})/stories/(?<aid>\d+)/edit', function (string $token, string $aid) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        $a = own_answer($st, (int) $aid);
        view('edit_story', ['title' => 'Edit your story', 'a' => prefill_version($a), 'action' => "/a/$token/stories/{$a['id']}/edit", 'back' => "/a/$token/stories", 'navToken' => $token], 'layout_teller');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/stories/(?<aid>\d+)/edit', function (string $token, string $aid) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        save_story_edit(own_answer($st, (int) $aid));
        flash('Saved your changes.');
        redirect('/a/' . $token . '/stories');
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/stories/(?<aid>\d+)/delete', function (string $token, string $aid) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        $a = one('SELECT * FROM answers WHERE id = ? AND storyteller_id = ?', [(int) $aid, $st['id']]);
        if (!$a) {
            abort(404);
        }
        delete_answer($a);
        flash('Deleted.');
        redirect('/a/' . $token . '/stories');
    }],

    // "Help me write this up": a polished and a fuller version to choose from. Never applied automatically.
    ['POST', '/a/(?<token>[a-f0-9]{32})/stories/(?<aid>\d+)/help', function (string $token, string $aid) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        story_help(own_answer($st, (int) $aid));
        redirect('/a/' . $token . '/stories#answer-' . (int) $aid);
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/stories/(?<aid>\d+)/use', function (string $token, string $aid) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        $a = one('SELECT * FROM answers WHERE id = ? AND storyteller_id = ? AND added_by IS NULL', [(int) $aid, $st['id']]);
        if (!$a) {
            abort(404);
        }
        flash(StoryHelper::choose($a, post('version')) ? use_message(post('version')) : 'Nothing changed.');
        redirect('/a/' . $token . '/stories#answer-' . (int) $aid);
    }],

    // Protect a detail: the storyteller hides words (any story on their page) behind encryption.
    ['GET', '/a/(?<token>[a-f0-9]{32})/stories/(?<aid>\d+)/protect', function (string $token, string $aid) {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        protect_page($st, (int) $aid, "/a/$token/stories/$aid", "/a/$token/stories#answer-$aid", 'layout_teller', $token);
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/stories/(?<aid>\d+)/protect(?<rest>(/\d+/(remove|visibility))?)', function (string $token, string $aid, string $rest = '') {
        [, $st] = teller($token);
        require_teller_signin($st, $token);
        protect_action($st, (int) $aid, $rest);
        redirect("/a/$token/stories/$aid/protect");
    }],

    ['GET', '/answers/(?<id>\d+)/protect', function (string $id) {
        $user = require_user();
        $st = self_storyteller_for_answer($user, (int) $id);
        protect_page($st, (int) $id, "/answers/$id", "/storytellers/{$st['id']}#answer-$id", 'layout', null);
    }],

    ['POST', '/answers/(?<id>\d+)/protect(?<rest>(/\d+/(remove|visibility))?)', function (string $id, string $rest = '') {
        $user = require_user();
        $st = self_storyteller_for_answer($user, (int) $id);
        protect_action($st, (int) $id, $rest);
        redirect("/answers/$id/protect");
    }],

    // The same for someone telling their own story from their account.
    ['POST', '/answers/(?<id>\d+)/help', function (string $id) {
        $user = require_user();
        $a = self_answer($user, (int) $id);
        story_help($a);
        redirect('/storytellers/' . $a['storyteller_id'] . '#answer-' . $a['id']);
    }],

    ['POST', '/answers/(?<id>\d+)/use', function (string $id) {
        $user = require_user();
        $a = self_answer($user, (int) $id);
        flash(StoryHelper::choose($a, post('version')) ? use_message(post('version')) : 'Nothing changed.');
        redirect('/storytellers/' . $a['storyteller_id'] . '#answer-' . $a['id']);
    }],

    ['GET', '/answers/(?<id>\d+)/edit', function (string $id) {
        $user = require_user();
        $a = self_answer($user, (int) $id);
        view('edit_story', ['title' => 'Edit your story', 'a' => prefill_version($a), 'action' => "/answers/{$a['id']}/edit", 'back' => '/storytellers/' . $a['storyteller_id']]);
    }],

    ['POST', '/answers/(?<id>\d+)/edit', function (string $id) {
        $user = require_user();
        $a = self_answer($user, (int) $id);
        save_story_edit($a);
        flash('Saved your changes.');
        redirect('/storytellers/' . $a['storyteller_id'] . '#answer-' . $a['id']);
    }],

    ['POST', '/answers/(?<id>\d+)/delete', function (string $id) {
        $user = require_user();
        $a = one('SELECT a.* FROM answers a JOIN storytellers s ON s.id = a.storyteller_id WHERE a.id = ? AND s.user_id = ?', [(int) $id, $user['id']]);
        if (!$a) {
            abort(403, 'Only the storyteller can delete a story.');
        }
        delete_answer($a);
        flash('Deleted.');
        redirect('/storytellers/' . $a['storyteller_id']);
    }],

    ['GET', '/storytellers/(?<id>\d+)/tell', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        $self = (int) $st['user_id'] === (int) $user['id'];
        view('tell', ['title' => $self ? 'Tell a story' : 'Add a story', 'st' => $st, 'base' => '/storytellers/' . $st['id'], 'self' => $self]);
    }],

    ['POST', '/storytellers/(?<id>\d+)/tell', function (string $id) {
        $user = require_user();
        $st = account_storyteller((int) $id);
        save_free_story($st, '/storytellers/' . $st['id'] . '/tell', added_by_for($st, $user));
        Achievements::checkUser((int) $user['id']);
        flash((int) $st['user_id'] === (int) $user['id'] ? with_celebration('Saved.', $st) : 'Saved.');
        redirect('/storytellers/' . $st['id']);
    }],

    ['POST', '/storytellers/(?<id>\d+)/tell/voice', function (string $id) {
        header('Content-Type: application/json');
        $user = require_user();
        $st = account_storyteller((int) $id);
        voice_upload($st, null, null, free_story_fields($st) + ['added_by' => added_by_for($st, $user)]);
    }],

    ['POST', '/a/(?<token>[a-f0-9]{32})/more', function (string $token) {
        $send = answer_send($token);
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        $next = DailySender::extra($st);
        if (!$next) {
            flash('You have answered everything we have for now. New questions are on the way.');
            redirect('/a/' . $token);
        }
        redirect('/a/' . $next);
    }],
];

// ---------- Route helpers ----------

function storyteller_input(): array
{
    $name = mb_substr(post('name'), 0, 190);
    $email = mb_strtolower(post('email'));
    $year = (int) post('birth_year');
    $tz = post('timezone');
    $errors = [];
    if ($name === '') {
        $errors[] = 'name';
    }
    if (!valid_email($email)) {
        $errors[] = 'a valid email';
    }
    if ($year < 1900 || $year > (int) gmdate('Y') - 10) {
        $errors[] = 'a birth year';
    }
    if (!in_array($tz, DateTimeZone::listIdentifiers(), true)) {
        $tz = (string) config('default_timezone');
    }
    if ($errors) {
        flash('Please add ' . implode(', ', $errors) . '.');
        redirect($_SERVER['REQUEST_URI'] === '/storytellers' ? '/storytellers/new?for=' . (post('for') === 'self' ? 'self' : 'family') : $_SERVER['REQUEST_URI']);
    }
    return [
        'name'       => $name,
        'email'      => $email,
        'birth_year' => $year,
        'timezone'   => $tz,
        'send_hour'  => max(0, min(23, (int) post('send_hour', '9'))),
        'frequency'  => in_array(post('frequency'), ['daily', 'every_other_day', 'weekly'], true) ? post('frequency') : 'daily',
    ];
}

/** Handle a recorded answer upload (JSON response). */
function voice_upload(array $st, ?int $questionId, ?int $sendId, array $extra = []): void
{
    $file = $_FILES['audio'] ?? null;
    if (!$file || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || $file['size'] > Answers::MAX_UPLOAD_BYTES) {
        http_response_code(400);
        echo json_encode(['error' => 'The recording did not upload. Please try again.']);
        return;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    if (!Answers::isAudio($mime)) {
        $mime = (string) ($file['type'] ?? '');
    }
    try {
        $id = Answers::addVoice($st, $questionId, $sendId, (string) file_get_contents($file['tmp_name']), $mime, $extra);
    } catch (InvalidArgumentException) {
        http_response_code(400);
        echo json_encode(['error' => 'That recording format is not supported.']);
        return;
    }
    echo json_encode(['ok' => true, 'answer_id' => $id]);
}

/** Title and chapter for a story told without a question. The age picks the chapter. */
function free_story_fields(array $st): array
{
    $title = mb_substr(post('title'), 0, 190);
    $age = (int) post('age');
    $maxAge = Eras::age((int) $st['birth_year']);
    return [
        'title' => $title !== '' ? $title : null,
        'era'   => $age > 0 && $age <= $maxAge ? Eras::forAge($age) : 'whole_life',
    ];
}

function save_free_story(array $st, string $backTo, ?int $addedBy = null): int
{
    $text = mb_substr(post('text'), 0, 60000);
    $photo = $_FILES['photo'] ?? null;
    $hasPhoto = $photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
    if ($text === '' && !$hasPhoto) {
        flash('Write a few words first, or record your voice.');
        redirect($backTo);
    }
    $id = Answers::addText($st, null, null, 'web', $text, 1.0, free_story_fields($st) + ['added_by' => $addedBy]);
    if ($hasPhoto && $photo['size'] <= Answers::MAX_UPLOAD_BYTES) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']) ?: '';
        if (Answers::isImage($mime)) {
            Answers::addImage($id, (int) $st['id'], (string) file_get_contents($photo['tmp_name']), $mime, (string) $photo['name']);
        }
    }
    return $id;
}

/** The send and storyteller behind an answer link. Signs the storyteller in for media and their own pages. */
/** The send and storyteller behind a question link. A question link alone only lets someone answer. */
function teller(string $token): array
{
    $send = answer_send($token);
    $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
    return [$send, $st];
}

/** Is this browser signed in as this storyteller (by their emailed sign-in link, or as their own account)? */
function teller_signed_in(array $st): bool
{
    $user = current_user();
    return (int) ($_SESSION['storyteller_id'] ?? 0) === (int) $st['id']
        || ($user && (int) ($st['user_id'] ?? 0) === (int) $user['id']);
}

/** My stories, editing and Family need the storyteller signed in, so a forwarded question email can't be used for them. */
function require_teller_signin(array $st, string $token): void
{
    if (teller_signed_in($st)) {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        abort(403, 'Please sign in to make changes to your stories.');
    }
    view('teller_signin', ['title' => 'Sign in to your stories', 'st' => $st, 'navToken' => $token,
        'next' => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)], 'layout_teller');
    exit;
}

/** A story the storyteller told themselves (not one family added for them). */
function own_answer(array $st, int $answerId): array
{
    $a = one('SELECT * FROM answers WHERE id = ? AND storyteller_id = ?', [$answerId, $st['id']]);
    if (!$a) {
        abort(404);
    }
    if ($a['added_by'] !== null) {
        abort(403, 'This story was added by a family member, so only they wrote it. You can delete it if you like.');
    }
    return $a;
}

/** Your own story, when you are the storyteller signed in to your account. */
function self_answer(array $user, int $answerId): array
{
    $a = one('SELECT a.* FROM answers a JOIN storytellers s ON s.id = a.storyteller_id WHERE a.id = ? AND s.user_id = ?', [$answerId, $user['id']]);
    if (!$a) {
        abort(403, 'Only the storyteller can edit their stories. You can add a comment instead.');
    }
    if ($a['added_by'] !== null) {
        abort(403, 'This story was added by a family member.');
    }
    return $a;
}

/** An answer on this storyteller's page (their own or one family added). */
function teller_answer(array $st, int $answerId): array
{
    $a = one(
        'SELECT a.*, COALESCE(q.text, a.title) AS question FROM answers a LEFT JOIN questions q ON q.id = a.question_id WHERE a.id = ? AND a.storyteller_id = ?',
        [$answerId, $st['id']]
    );
    if (!$a) {
        abort(404);
    }
    return $a;
}

/** The storyteller you are, when an account holder tells their own story. */
function self_storyteller_for_answer(array $user, int $answerId): array
{
    $st = one('SELECT s.* FROM storytellers s JOIN answers a ON a.storyteller_id = s.id WHERE a.id = ? AND s.user_id = ?', [$answerId, $user['id']]);
    if (!$st) {
        abort(403, 'Only the storyteller can protect details in their stories.');
    }
    return $st;
}

function protect_page(array $st, int $answerId, string $base, string $back, string $layout, ?string $navToken): void
{
    $a = teller_answer($st, $answerId);
    $details = all('SELECT * FROM protected_details WHERE answer_id = ? ORDER BY id', [$a['id']]);
    view('protect', ['title' => 'Protect a detail', 'a' => $a, 'details' => $details, 'base' => $base, 'back' => $back, 'navToken' => $navToken, 'st' => $st], $layout);
}

/** POST .../protect (add), .../protect/<id>/remove, .../protect/<id>/visibility */
function protect_action(array $st, int $answerId, string $rest): void
{
    $a = teller_answer($st, $answerId);
    if ($rest === '') {
        $id = Protect::add($a, post('words'), post('visibility'));
        flash($id ? 'Protected. Others will see "private detail" instead.' : "We couldn't find those exact words in this story. Try selecting them in the story above.");
        return;
    }
    [, $pid, $what] = explode('/', $rest);
    $d = one('SELECT * FROM protected_details WHERE id = ? AND answer_id = ?', [(int) $pid, $a['id']]);
    if (!$d) {
        abort(404);
    }
    if ($what === 'remove') {
        Protect::remove($d);
        flash('No longer protected.');
    } else {
        Protect::setVisibility($d, post('visibility'));
        flash(post('visibility') === 'family' ? 'Your family can now see this detail in the app.' : 'Now only you can see this detail.');
    }
}

function devices_card(string $kind, int $id, string $action): string
{
    $col = $kind === 'user' ? 'user_id' : 'storyteller_id';
    return render_partial('devices_card', [
        'devices'    => all("SELECT * FROM known_devices WHERE $col = ? ORDER BY last_seen_at DESC LIMIT 10", [$id]),
        'thisDevice' => hash('sha256', Devices::id()),
        'action'     => $action,
    ]);
}

/** The account owner, or the storyteller themselves, can set life facts. */
function about_access(array $user, array $st): void
{
    if ($user['role'] !== 'owner' && (int) $st['user_id'] !== (int) $user['id']) {
        abort(403, 'Only the account owner or the storyteller can change this.');
    }
}

function about_view(array $st, bool $isSelf, string $action, string $back): array
{
    return ['title' => 'About', 'st' => $st, 'facts' => Facts::forStoryteller((int) $st['id']), 'isSelf' => $isSelf, 'action' => $action, 'back' => $back];
}

function save_about(array $st): void
{
    foreach (array_keys(Facts::KEYS) as $key) {
        $ans = post($key);
        if ($ans === 'yes' || $ans === 'no') {
            Facts::set((int) $st['id'], $key, $ans, post($key . '_names'));
        } else {
            Facts::clear((int) $st['id'], $key);
        }
    }
    Achievements::check((int) $st['id']);
    flash('Saved. Questions will follow what you set here.');
}

/** A save message with any new badge or streak note added on. */
function badges_view(array $st, bool $isSelf, string $back): array
{
    return ['title' => 'Badges', 'st' => $st, 'isSelf' => $isSelf, 'back' => $back,
        'earned' => Achievements::earned((int) $st['id']), 'streak' => Achievements::streak($st)];
}

function badge_strip(array $st, string $link): string
{
    return render_partial('badge_strip', ['st' => $st, 'link' => $link,
        'earned' => Achievements::earned((int) $st['id']), 'streak' => Achievements::streak($st)]);
}

function with_celebration(string $message, array $st): string
{
    $extra = Achievements::celebration((int) $st['id']);
    return $extra ? "$message $extra" : $message;
}

function book_export(array $st, string $mode, ?string $back = null): void
{
    $answers = all(
        "SELECT a.*, COALESCE(q.text, a.title) AS question, COALESCE(q.era, a.era) AS era, u.name AS added_by_name
         FROM answers a LEFT JOIN questions q ON q.id = a.question_id LEFT JOIN users u ON u.id = a.added_by
         WHERE a.storyteller_id = ? AND COALESCE(a.text_raw, '') <> '' ORDER BY a.created_at",
        [$st['id']]
    );
    if (($_GET['format'] ?? '') === 'json') {
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="slickify-' . $st['id'] . '.json"');
        echo json_encode(['storyteller' => [
            'name' => $st['name'], 'birth_year' => (int) $st['birth_year'],
        ], 'answers' => array_map(fn ($a) => [
            'question' => $a['question'], 'era' => $a['era'], 'answer' => html_entity_decode(strip_tags(str_replace('<br />', '', Protect::html($a['text_raw'], $mode)))),
            'channel' => $a['channel'], 'answered_at' => $a['created_at'] . 'Z',
        ], $answers)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return;
    }
    $byEra = [];
    foreach ($answers as $a) {
        $byEra[$a['era'] ?? 'whole_life'][] = $a;
    }
    $ordered = [];
    foreach (array_keys(Eras::ALL) as $e) {
        if (!empty($byEra[$e])) {
            $ordered[$e] = $byEra[$e];
        }
    }
    view('export', ['title' => $st['name'] . ': life story draft', 'st' => $st, 'chapters' => $ordered, 'protectMode' => $mode, 'back' => $back ?? '/storytellers/' . $st['id']], 'print');
}

function story_help(array $a): void
{
    if ($a['transcript_status'] === 'pending' || trim((string) $a['text_raw']) === '') {
        flash('There is nothing to tidy up yet.');
        return;
    }
    if (!Ai::available()) {
        flash('Writing help is not switched on yet.');
        return;
    }
    if (rate_limited('help:' . $a['storyteller_id'], 40, 86400)) {
        flash("That's a lot of help for one day. Please try again tomorrow.");
        return;
    }
    $question = $a['question_id'] ? (one('SELECT text FROM questions WHERE id = ?', [$a['question_id']])['text'] ?? null) : $a['title'];
    try {
        StoryHelper::generate($a, $question);
        flash('Here are two versions to look at. Nothing changes unless you choose one.');
    } catch (Throwable $e) {
        log_line('ai', 'story help failed answer=' . $a['id'] . ': ' . $e->getMessage());
        flash("Sorry, the writing help isn't working right now. Please try again in a few minutes.");
    }
}

function use_message(string $which): string
{
    return [
        'polished' => 'Now using the tidied version. Your original is kept.',
        'enhanced' => 'Now using the fuller version. Your original is kept.',
        'original' => 'Back to your original words.',
    ][$which] ?? 'Saved.';
}

/** On the edit page, start from a chosen version when asked (?from=polished|enhanced|original). */
function prefill_version(array $a): array
{
    $from = $_GET['from'] ?? '';
    $text = match ($from) {
        'polished' => $a['ai_polished'],
        'enhanced' => $a['ai_enhanced'],
        'original' => $a['text_original'] ?? $a['text_raw'],
        default    => null,
    };
    if ($text) {
        $a['text_raw'] = $text;
    }
    return $a;
}

function save_story_edit(array $a): void
{
    $text = mb_substr(post('text'), 0, 60000);
    $title = mb_substr(post('title'), 0, 190);
    q(
        "UPDATE answers SET text_raw = ?, title = ?, text_original = COALESCE(text_original, ?), edited_at = ?, version_used = 'edited' WHERE id = ?",
        [enc($text), enc($a['question_id'] ? $a['title'] : ($title !== '' ? $title : null)), enc($a['text_raw']), now(), $a['id']]
    );
    Facts::queue((int) $a['id']);
    if (Protect::autoMask((int) $a['id'])) {
        flash('Saved. We spotted a card or SIN number and protected it, so only you can see it.');
    }
}

function delete_answer(array $a): void
{
    foreach (all('SELECT path FROM media WHERE answer_id = ?', [$a['id']]) as $m) {
        $file = storage_path($m['path']);
        if (is_file($file)) {
            unlink($file);
        }
    }
    q('DELETE FROM answers WHERE id = ?', [$a['id']]);
}

/** Who to credit when a story is added from the account side: nobody if it's your own story. */
function added_by_for(array $st, array $user): ?int
{
    return (int) $st['user_id'] === (int) $user['id'] ? null : (int) $user['id'];
}

/** Add a family member to an account and email them a sign-in link. Returns a message for the page. */
/** Add a family member (or give an existing one more access) and email new people a sign-in link. */
function invite_family(int $accountId, string $name, string $email, string $intro, array $storytellerIds, ?int $by = null): string
{
    $name = mb_substr(trim($name), 0, 190);
    if ($name === '' || !valid_email($email)) {
        return 'Please enter a name and a valid email address.';
    }
    $existing = one('SELECT * FROM users WHERE email = ?', [$email]);
    if ($existing && (int) $existing['account_id'] !== $accountId) {
        return 'That email already belongs to another Slickify family. For now, each person can belong to one family.';
    }
    if ($existing) {
        foreach ($storytellerIds as $sid) {
            grant_access((int) $sid, (int) $existing['id'], $by);
        }
        return first_name($existing['name'] ?: $name) . ' already had an account here, so they now have access.';
    }
    $id = insert('users', ['account_id' => $accountId, 'email' => $email, 'name' => $name, 'role' => 'family']);
    foreach ($storytellerIds as $sid) {
        grant_access((int) $sid, $id, $by);
    }
    Auth::sendLoginEmail(one('SELECT * FROM users WHERE id = ?', [$id]), $intro);
    return "Invited $name. They'll get an email with a link to sign in.";
}

/** Pause, resume or slow down question emails. Owners hear about a pause so someone can check in. */
function change_delivery(array $st, string $action, string $via): string
{
    $first = first_name($st['name']);
    switch ($action) {
        case 'weekly':
        case 'every_other_day':
            q("UPDATE storytellers SET frequency = ?, status = 'active' WHERE id = ?", [$action, $st['id']]);
            return $action === 'weekly' ? 'Done. Questions will now come once a week.' : 'Done. Questions will now come every other day.';
        case 'resume':
            q("UPDATE storytellers SET status = 'active' WHERE id = ?", [$st['id']]);
            return 'Welcome back. Your questions will start again.';
        case 'pause':
            if ($st['status'] !== 'paused') {
                q("UPDATE storytellers SET status = 'paused' WHERE id = ?", [$st['id']]);
                $owners = all("SELECT * FROM users WHERE account_id = ? AND role = 'owner' AND id <> ?", [$st['account_id'], (int) ($st['user_id'] ?? 0)]);
                foreach ($owners as $owner) {
                    $text = "$first paused their Slickify questions" . ($via === 'one-click' ? ' using the unsubscribe button in their email' : '') . ". "
                        . "Their stories are safe. If it was a mistake, or they'd like fewer emails instead, you can change it in their settings: "
                        . url('/storytellers/' . $st['id'] . '/settings');
                    Mailer::send($owner['email'], "$first paused their questions", Mailer::layout('<p style="margin:0;">' . e($text) . '</p>'), $text, ['tag' => 'paused']);
                }
            }
            return 'Your questions are paused. Your stories are safe.';
    }
    return 'Nothing changed.';
}

function hour_label(int $h): string
{
    return ($h % 12 === 0 ? 12 : $h % 12) . ($h < 12 ? ' a.m.' : ' p.m.');
}

/** Answer belonging to the current user's account, or 404. */
function member_answer(int $id): array
{
    $user = require_user();
    $a = one('SELECT a.* FROM answers a WHERE a.id = ?', [$id]);
    if (!$a) {
        abort(404);
    }
    account_storyteller((int) $a['storyteller_id']); // 404 unless this user can see the storyteller
    return $a;
}

/** A send from an answer link. Links stay valid for 60 days. */
function answer_send(string $token): array
{
    $send = one('SELECT * FROM sends WHERE token = ?', [$token]);
    if (!$send) {
        abort(404, 'We could not find these questions. Please use the link in your most recent email.');
    }
    if (time() - strtotime($send['sent_at'] . ' UTC') > 60 * 86400) {
        abort(403, 'This link is more than 60 days old. Please use the link in your most recent email.');
    }
    return $send;
}

function send_question_id(array $send, int $questionId): int
{
    foreach (Answers::sendQuestions((int) $send['id']) as $q) {
        if ((int) $q['id'] === $questionId) {
            return $questionId;
        }
    }
    abort(404);
}

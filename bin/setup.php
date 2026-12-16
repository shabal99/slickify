<?php
// Creates tables and loads the question library. Safe to run again: existing questions are skipped.
// Usage: php bin/setup.php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

// Encryption key: create one if config.php doesn't have it yet.
if (empty($GLOBALS['config']['encryption_key'])) {
    $GLOBALS['config']['encryption_key'] = base64_encode(random_bytes(32));
    $cfgFile = ROOT . '/config.php';
    file_put_contents($cfgFile, "<?php\n// Written by bin/setup.php. Keep this file out of backups and never commit it.\nreturn " . var_export($GLOBALS['config'], true) . ";\n");
    echo "\n  ENCRYPTION KEY (new): " . $GLOBALS['config']['encryption_key'] . "\n"
        . "  Save this in your password manager now. Stories are encrypted with it,\n"
        . "  and without it they cannot be recovered. It is stored in config.php.\n\n";
}

$accessIsNew = !one("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'storyteller_access'");
$schema = (string) file_get_contents(ROOT . '/database/schema.sql');
foreach (array_filter(array_map('trim', explode(';', $schema))) as $stmt) {
    if ($stmt !== '' && !str_starts_with($stmt, '--')) {
        db()->exec($stmt);
    }
}
// Columns added after the first release (CREATE TABLE IF NOT EXISTS won't add them to existing tables).
function add_column(string $table, string $column, string $ddl): void
{
    $exists = one(
        'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column]
    );
    if (!$exists) {
        db()->exec("ALTER TABLE $table ADD COLUMN $ddl");
        echo "Added $table.$column\n";
    }
}
add_column('questions', 'fact_key', 'fact_key VARCHAR(16) NULL AFTER type');
add_column('questions', 'requires', 'requires VARCHAR(32) NULL AFTER fact_key');
add_column('questions', 'prompts', 'prompts TEXT NULL AFTER requires');
q("ALTER TABLE questions MODIFY type ENUM('library','age_prompt','family','followup','foundation') NOT NULL DEFAULT 'library'");
q("ALTER TABLE answers MODIFY channel ENUM('email','web','voice','companion') NOT NULL");
add_column('storytellers', 'companion_name', "companion_name VARCHAR(40) NOT NULL DEFAULT 'Ellie'");
add_column('storytellers', 'companion_voice', "companion_voice VARCHAR(20) NOT NULL DEFAULT 'marin'");
add_column('storytellers', 'best_streak', 'best_streak INT UNSIGNED NOT NULL DEFAULT 0');
add_column('storytellers', 'best_before', 'best_before INT UNSIGNED NOT NULL DEFAULT 0');
add_column('storytellers', 'streak_note', 'streak_note VARCHAR(200) NULL');
add_column('storytellers', 'streak_noted', 'streak_noted INT UNSIGNED NOT NULL DEFAULT 0');
add_column('users', 'session_gen', 'session_gen INT UNSIGNED NOT NULL DEFAULT 0');
add_column('storytellers', 'session_gen', 'session_gen INT UNSIGNED NOT NULL DEFAULT 0');
add_column('users', 'signup_for', "signup_for ENUM('self','family') NOT NULL DEFAULT 'family' AFTER role");
add_column('storytellers', 'user_id', 'user_id INT UNSIGNED NULL AFTER account_id');
add_column('answers', 'title', 'title VARCHAR(190) NULL AFTER channel');
add_column('answers', 'era', 'era VARCHAR(32) NULL AFTER title');
add_column('questions', 'source_answer_id', 'source_answer_id INT UNSIGNED NULL AFTER submitted_by');
add_column('answers', 'added_by', 'added_by INT UNSIGNED NULL AFTER era');
add_column('answers', 'text_original', 'text_original MEDIUMTEXT NULL AFTER text_raw');
add_column('answers', 'edited_at', 'edited_at DATETIME NULL AFTER text_original');
add_column('answers', 'ai_polished', 'ai_polished MEDIUMTEXT NULL AFTER edited_at');
add_column('answers', 'ai_enhanced', 'ai_enhanced MEDIUMTEXT NULL AFTER ai_polished');
add_column('answers', 'ai_at', 'ai_at DATETIME NULL AFTER ai_enhanced');
add_column('answers', 'version_used', "version_used ENUM('original','polished','enhanced','edited') NOT NULL DEFAULT 'original' AFTER ai_at");

if ($accessIsNew) {
    // Existing family members keep seeing every storyteller in their account.
    $n = q("INSERT IGNORE INTO storyteller_access (storyteller_id, user_id)
            SELECT s.id, u.id FROM storytellers s JOIN users u ON u.account_id = s.account_id WHERE u.role = 'family'")->rowCount();
    echo "Created storyteller_access ($n existing family links kept)\n";
}

echo "Schema OK\n";

// Encrypt anything still stored as plain text (stories written before encryption, comments, photos, audio).
$enc = 0;
foreach (q("SELECT id, title, text_raw, text_original, ai_polished, ai_enhanced FROM answers")->fetchAll() as $row) {
    $sets = [];
    $vals = [];
    foreach (['title', 'text_raw', 'text_original', 'ai_polished', 'ai_enhanced'] as $f) {
        if ($row[$f] !== null && $row[$f] !== '' && !str_starts_with($row[$f], Crypto::PREFIX)) {
            $sets[] = "$f = ?";
            $vals[] = Crypto::enc($row[$f]);
        }
    }
    if ($sets) {
        q('UPDATE answers SET ' . implode(', ', $sets) . ' WHERE id = ?', [...$vals, $row['id']]);
        $enc++;
    }
}
foreach (q("SELECT id, body FROM reactions WHERE body IS NOT NULL AND body <> ''")->fetchAll() as $row) {
    if (!str_starts_with($row['body'], Crypto::PREFIX)) {
        q('UPDATE reactions SET body = ? WHERE id = ?', [Crypto::enc($row['body']), $row['id']]);
        $enc++;
    }
}
$files = 0;
$paths = array_merge(
    array_column(q("SELECT path FROM media")->fetchAll(), 'path'),
    array_column(q("SELECT audio_path AS path FROM answers WHERE audio_path IS NOT NULL")->fetchAll(), 'path')
);
foreach ($paths as $rel) {
    $f = storage_path($rel);
    if (is_file($f) && !Crypto::isEncryptedFile($f)) {
        file_put_contents($f, Crypto::encBytes((string) file_get_contents($f)));
        $files++;
    }
}
if ($enc || $files) {
    echo "Encrypted $enc stories/comments and $files files\n";
}

// Questions reworded so they don't ask for answers banks use as security questions.
foreach ([
    'Where were you born, and what do you know about the day you arrived?'
        => 'What do you know about the day you arrived in the world? Who told you the story?',
    'What were your parents\' full names, and where did they come from?'
        => 'Tell me about your parents. Where did they come from, and what were they like?',
    'Did you have any pets when you were little? What were their names?'
        => 'Did you have any pets when you were little? What were they like?',
    'What was the name of your first school, and how did you get there each day?'
        => 'What was your first school like, and how did you get there each day?',
    'What was your first car?'
        => 'Tell me about your first car. What did it mean to you?',
    'If you have children, what are their names and the years they were born?'
        => 'If you have children, what was each of them like as a baby?',
    'What is your full name, and is there a story behind it?'
        => 'Is there a story behind your name?',
    'If you have children, what was each of them like as a baby?'
        => 'What was each of your children like as a baby?',
    'If you are a parent, tell me about the day your first child was born.'
        => 'Tell me about the day your first child was born.',
    'If you are a parent, what did you hope your children would learn from you?'
        => 'What did you hope your children would learn from you?',
    'When did you become a grandparent, if you have?'
        => 'When did you become a grandparent?',
    'Tell me about the first time you held a grandchild, if you have one.'
        => 'Tell me about the first time you held a grandchild.',
] as $old => $new) {
    q('UPDATE questions SET text = ? WHERE text = ? AND storyteller_id IS NULL', [$new, $old]);
}

function add_question(string $text, string $category, string $era, string $type = 'library', ?int $minAge = null): bool
{
    if (one('SELECT id FROM questions WHERE text = ? AND storyteller_id IS NULL', [$text])) {
        return false;
    }
    insert('questions', [
        'text'     => $text,
        'category' => $category,
        'era'      => $era,
        'type'     => $type,
        'min_age'  => $minAge,
        'easy'     => $category === 'fact' ? 1 : 0,
    ]);
    return true;
}

$added = 0;
foreach (require ROOT . '/database/questions.php' as $era => $cats) {
    foreach ($cats as $category => $list) {
        foreach ($list as $text) {
            $added += (int) add_question($text, $category, $era);
        }
    }
}

// Age prompts: every age from 5 to 25, then every 5 years to 85.
$ages = array_merge(range(5, 25), range(30, 85, 5));
foreach ($ages as $age) {
    $added += (int) add_question("Tell me a story from when you were $age.", 'story', Eras::forAge($age), 'age_prompt', $age);
}
foreach ([10, 13, 16, 18, 21, 25, 30, 35, 40, 50, 60, 70] as $age) {
    $added += (int) add_question("What do you remember about the year you turned $age? Where were you living, and what was going on?", 'fact', Eras::forAge($age), 'age_prompt', $age);
}

// Getting to know you: foundational questions whose answers decide which questions make sense.
$foundation = [
    'children'      => ["Do you have any children? If you do, what are their first names, and roughly how old are they?",
                        ["Include stepchildren and children you raised, if you like.", "If you don't have children, just say so. We'll ask about the young people in your life instead."]],
    'grandchildren' => ["Do you have any grandchildren? If you do, what are their first names?",
                        ["Include step-grandchildren if you like.", "Great-grandchildren too, if you have any."]],
    'partner'       => ["Have you been married, or had a long-term partner?",
                        ["You can share their first name, if you'd like.", "If you'd rather not say, that's fine too."]],
    'siblings'      => ["Did you grow up with brothers or sisters? If you did, what are their first names?",
                        ["Include half and step siblings if you like.", "Were you the oldest, youngest, or somewhere in the middle?"]],
];
foreach ($foundation as $fact => [$text, $ideas]) {
    $row = one("SELECT id FROM questions WHERE fact_key = ? AND type = 'foundation' AND storyteller_id IS NULL", [$fact]);
    if ($row) {
        q('UPDATE questions SET text = ?, prompts = ? WHERE id = ?', [$text, json_encode($ideas), $row['id']]);
    } else {
        insert('questions', ['text' => $text, 'category' => 'fact', 'era' => 'whole_life', 'type' => 'foundation',
            'fact_key' => $fact, 'prompts' => json_encode($ideas), 'easy' => 1]);
        $added++;
    }
}

// Prompts ("Need ideas?") and who each question is for.
foreach (require ROOT . '/database/prompts.php' as $text => $p) {
    q(
        'UPDATE questions SET prompts = ?, requires = ?, min_age = COALESCE(?, min_age) WHERE text = ? AND storyteller_id IS NULL',
        [json_encode($p['prompts']), $p['requires'] ?? null, $p['min_age'] ?? null, $text]
    );
}
echo 'Questions with prompts: ' . one('SELECT COUNT(*) c FROM questions WHERE prompts IS NOT NULL AND storyteller_id IS NULL')['c'] . "\n";

$total = (int) one('SELECT COUNT(*) c FROM questions WHERE storyteller_id IS NULL')['c'];
echo "Questions added: $added (library total: $total)\n";

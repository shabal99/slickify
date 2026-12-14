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

$total = (int) one('SELECT COUNT(*) c FROM questions WHERE storyteller_id IS NULL')['c'];
echo "Questions added: $added (library total: $total)\n";

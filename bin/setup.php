<?php
// Creates tables and loads the question library. Safe to run again: existing questions are skipped.
// Usage: php bin/setup.php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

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

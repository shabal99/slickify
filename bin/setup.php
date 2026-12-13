<?php
// Creates tables and loads the question library. Safe to run again: existing questions are skipped.
// Usage: php bin/setup.php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$schema = (string) file_get_contents(ROOT . '/database/schema.sql');
foreach (array_filter(array_map('trim', explode(';', $schema))) as $stmt) {
    if ($stmt !== '' && !str_starts_with($stmt, '--')) {
        db()->exec($stmt);
    }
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

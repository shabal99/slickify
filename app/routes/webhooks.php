<?php
declare(strict_types=1);

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST only']);
    return;
}

$key = (string) ($_GET['key'] ?? '');
$expected = (string) config('postmark.webhook_key', '');
if ($expected === '' || !hash_equals($expected, $key)) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    return;
}

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'bad json']);
    return;
}

try {
    $status = Inbound::handle($payload);
    // Always 200 for handled mail (even unknown tokens) so Postmark doesn't retry forever.
    echo json_encode(['status' => $status]);
} catch (Throwable $e) {
    log_line('inbound', 'error: ' . $e->getMessage());
    http_response_code(500); // Postmark retries on 5xx
    echo json_encode(['error' => 'server error']);
}

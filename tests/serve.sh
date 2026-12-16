#!/bin/sh
# Dev server for the end-to-end tests. Writing help returns this canned answer instead of calling OpenAI.
cd "$(dirname "$0")/.."
export SLICKIFY_FAKE_AI_HELP='{"polished":"I met him at the dance hall in 1965. He asked me twice. I said no the first time.","enhanced":"I met him at the dance hall in 1965 — he asked me twice, and I said no the first time."}'
export SLICKIFY_FAKE_AI_COMPANION='That sounds lovely. What happened next?'
export SLICKIFY_FAKE_REALTIME='ek_test_key'
exec php -S localhost:8080 -t public public/index.php

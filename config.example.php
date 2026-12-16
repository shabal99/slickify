<?php
// Copy to config.php and fill in. config.php is git-ignored; never commit it.
return [
    'app_name' => 'Slickify',
    'app_url'  => 'https://slickify.com',   // no trailing slash
    'debug'    => false,

    // Shown on the privacy and terms pages. Set up forwarding for it, or use an address you already read.
    'contact_email' => 'hello@slickify.com',

    'db' => [
        'host' => '127.0.0.1',
        'name' => 'slickify',
        'user' => 'slickify',
        'pass' => 'change-me',
    ],

    // 'postmark' sends real email. 'log' writes each message to storage/mail/ (for local testing).
    'mail_driver' => 'postmark',
    'postmark' => [
        'server_token'   => 'your-postmark-server-token',
        'from'           => 'Slickify <stories@slickify.com>',
        'message_stream' => 'outbound',
        // Point this subdomain's MX record at inbound.postmarkapp.com and set it as the
        // server's inbound domain in Postmark. Every send gets <token>@reply.slickify.com as Reply-To.
        'inbound_domain' => 'reply.slickify.com',
        // Long random string. Postmark inbound webhook URL:
        // https://slickify.com/webhooks/postmark?key=THIS_VALUE
        'webhook_key'    => 'generate-a-long-random-string',
    ],

    // Voice transcription (OpenAI audio API). Leave the key empty to store audio without transcripts.
    'transcription' => [
        'openai_api_key' => '',
        'model'          => 'gpt-transcribe',
    ],

    // AI follow-up questions. Uses the OpenAI key above. Set 'followups' => false to turn off.
    // The companion: voice and text conversations that become stories. Uses the OpenAI key above.
    'companion' => [
        'enabled'        => true,
        'voice_model'    => 'gpt-realtime',
        'daily_minutes'  => 30,   // per storyteller, voice and text together
        'max_session'    => 20,   // minutes in one conversation
    ],

    'ai' => [
        'model'     => 'gpt-5.6-luna',
        'followups' => true,
    ],

    // Encrypts stories, comments, protected details, recordings and photos. bin/configure.php creates it.
    // Keep a copy in your password manager. Without it the stories cannot be read, by anyone.
    // Keep config.php out of database backups, so a stolen backup is useless on its own.
    'encryption_key' => '',

    // Outside the web root. Audio, photos and the dev mail log live here.
    'storage_path' => __DIR__ . '/storage',

    'default_timezone' => 'America/Edmonton',
];

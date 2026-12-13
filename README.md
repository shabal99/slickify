# Slickify

Life stories that deserve to be told. One question at a time.

Slickify emails a storyteller (usually a parent or grandparent) three questions from one time of their life: a fact, a story and a view on life. They answer by replying to the email, typing online, or recording their voice. Answers build into a family feed, a chapter-by-chapter progress view and a printable book draft.

This is the Phase 1 MVP from the product spec: plain PHP 8.1+ and MySQL/MariaDB, Postmark for email, OpenAI for voice transcription.

## What's in it

- **Accounts:** passwordless sign-in links (hashed, single use, 30 minutes). The owner (usually the adult child) adds storytellers and invites family.
- **Daily send:** one fact, one story and one view, all from one era. Eras rotate (no repeat within 3 sends) and lean toward the thinnest chapters, so days stay varied. At most one family-suggested or AI follow-up question per email. Every day, every other day or weekly, at the storyteller's local time.
- **Gentle mode:** after 3 unanswered sends, the next email has just one easy question.
- **Stalled alert:** after 14 quiet days the owner is told once, so someone can nudge in person.
- **Email replies:** each send has its own reply address (`<token>@reply.slickify.com`). Replies are cleaned (quoted history, signatures, "Sent from my iPhone") and split by number ("1.", "2)", "Q3:", a bare "2" on its own line). Unnumbered replies are matched by keywords and flagged so the owner can fix the match. Photo and audio attachments are saved.
- **Answer page:** from the email link, no login. A question link only lets someone answer or tell a story, so a forwarded email can't do more. My stories, editing and Family ask the storyteller to sign in with a link sent to their own email. Type, add a photo, or record in the browser. "Give me more questions" for motivated days.
- **AI follow-ups:** after each story (answered or told freely) the AI suggests up to two follow-up questions about what it left open. For a family member they wait on the story page for the owner to edit, approve or dismiss; your own go straight into the queue. Approved follow-ups go out in the next emails. Uses the OpenAI key and `ai.model` (default `gpt-5.6-luna`); set `ai.followups` to false to turn off.
- **Writing help:** on My stories (and your own story page), "Help me write this up" asks the AI for a tidied version (same words, cleaned up) and a fuller version (short notes as full sentences, nothing invented). Never applied automatically; the storyteller can use, edit or ignore either, and switch back to the original any time. Family sees "Tidied with Slickify" on stories that used it.
- **Transcription:** audio is always kept; a background job transcribes it. Without an API key, the audio is still playable.
- **Who can do what:** the storyteller can view everything, edit or delete what they wrote (the first version is kept), and invite or remove family from their own Family page. Family can read, react, comment, suggest questions and add stories on the storyteller's behalf, credited to them. Nobody else can change the storyteller's words. The account owner manages the schedule and settings, and sets who sees whose stories (Account > Who sees whose stories; everyone sees everyone by default). People a storyteller invites see only that storyteller, and a storyteller can remove anyone from their own stories.
- **Family feed:** stories with audio and photos, hearts, comments, coverage by chapter, and a form to suggest questions.
- **Weekly digest:** the best stories of the week to the owner and family. Nothing is sent in a quiet week.
- **Pause and fewer emails:** every question email links to a page to switch to weekly, every other day, or pause (owners are told about a pause). Mail apps get one-click unsubscribe headers that pause questions.
- **Home screen:** a web app manifest, icons and service worker make Slickify installable from the browser on Android and iPhone. `/start` opens the dashboard, or a storyteller's latest questions.
- **Privacy and terms:** plain-language drafts at `/privacy` and `/terms`. Have them reviewed before charging customers. Set `contact_email` in config.
- **Book draft and export:** a print-ready page (6 x 9 in, a chapter per era) to print or save as PDF, plus a full JSON export.

## Layout

```
app/            bootstrap, helpers, lib/ (one class per file), routes/, views/
bin/setup.php   creates tables and loads the question library (safe to re-run)
cron/run.php    send due questions, work the job queue, send digests
database/       schema.sql, questions.php (the question library)
public/         web root: index.php, assets/
storage/        uploads, logs, dev mail (outside the web root, git-ignored)
tests/e2e.php   end-to-end test (needs a local server and mail_driver = log)
```

## Deploy on the VPS (CyberPanel / OpenLiteSpeed)

1. **Create the site** `slickify.com` in CyberPanel with PHP 8.1 or newer. Check these PHP extensions are on: `pdo_mysql`, `curl`, `mbstring`, `fileinfo`.
2. **Get the code** outside the public folder:
   ```
   cd /home/slickify.com
   git clone git@github.com:shabal99/slickify.git app
   ```
3. **Point the web root at `app/public`.** Either change the vhost `docRoot` to `/home/slickify.com/app/public`, or replace `public_html` with a symlink:
   ```
   mv public_html public_html.old && ln -s /home/slickify.com/app/public public_html
   ```
   Keep `config.php` and `storage/` out of the web root. Only `public/` should be reachable.
4. **Database:** create a database and user in CyberPanel, then:
   ```
   cd /home/slickify.com/app
   php bin/configure.php              # asks for the database, Postmark token and keys, writes config.php
   php bin/setup.php
   ```
5. **Permissions:** the web server user needs to write to `storage/`:
   ```
   chown -R slick1234:slick1234 storage   # the site's CyberPanel user
   chmod -R 750 storage
   chmod 640 config.php
   ```
6. **Upload limits** (voice notes up to 25 MB): in the site's PHP settings set `upload_max_filesize = 30M` and `post_max_size = 32M`.
7. **Rewrite rules:** OpenLiteSpeed reads `public/.htaccess` only at startup. After the first upload (or any change to it), run `/usr/local/lsws/bin/lswsctrl restart`. If `/login` still returns 404, paste the same four lines into CyberPanel > Websites > slickify.com > Rewrite Rules.
8. **SSL:** issue the certificate in CyberPanel. If it fails, it's the known vhost issue: the `.well-known/acme-challenge` context points at the example folder. Patch it to the real web root, restart LiteSpeed and use `certbot certonly --webroot`.
9. **Cron** (as the site user):
   ```
   */5 * * * * php /home/slickify.com/app/cron/run.php >> /home/slickify.com/app/storage/logs/cron-out.log 2>&1
   ```

## Postmark setup

1. Create a Postmark **server** for Slickify. Copy its **Server API token** into `config.php`.
2. **Sending domain:** add `slickify.com` under Sender Signatures and add the DKIM and Return-Path DNS records it gives you. New Postmark accounts must be approved before they can email addresses outside your own domain, so request approval early.
3. **Inbound replies:**
   - DNS: add an MX record for `reply.slickify.com` pointing to `inbound.postmarkapp.com` (priority 10).
   - In the server's **Inbound** stream settings, set the inbound domain to `reply.slickify.com`.
   - Set the inbound webhook URL to `https://slickify.com/webhooks/postmark?key=YOUR_WEBHOOK_KEY` (the `webhook_key` from `config.php`). Turn on "Include raw email content" only if you need it; it isn't used.
4. Send yourself a test: add yourself as a storyteller, press **Send questions now**, reply with "1. test". It should appear in the feed within seconds. Problems show in `storage/logs/inbound.log`, `mail.log` and the `inbound_log` table.

## Voice transcription

Put an OpenAI API key in `transcription.openai_api_key`. Recordings are queued and transcribed by the cron job (`gpt-transcribe` by default, about US$0.0045 per minute of audio; `whisper-1` shuts down on Feb 26, 2027). The original audio is always kept.

## Local development

```
cp config.example.php config.php     # set app_url http://localhost:8080, mail_driver 'log', debug true
php bin/setup.php
php -S localhost:8080 -t public public/index.php
php tests/e2e.php                    # in another terminal; wipes the dev database first
```

With `mail_driver = 'log'`, every email is written to `storage/mail/` as JSON, including sign-in links.

## Security notes

- All queries use prepared statements; all output is escaped; every form has a CSRF token.
- Strict Content Security Policy (no inline scripts or styles), `X-Frame-Options: DENY`, `nosniff`.
- Session cookies are `HttpOnly`, `SameSite=Lax`, and `Secure` when `app_url` is https.
- Sign-in links are stored as SHA-256 hashes, expire in 30 minutes and work once. Sign-in and signup are rate limited.
- Sessions last 30 days from the last visit (renewed on every page load) and are stored in `storage/sessions`, so the server's default 24-minute clean-up doesn't sign people out.
- Uploads are stored outside the web root under random names and served only to the family or the storyteller.
- The inbound webhook requires the shared key.

## Next (Phase 2 in the spec)

Timeline extraction, people and places, and AI gap detection across the whole life story, then Stripe billing and print-on-demand books through the Lulu Print API.

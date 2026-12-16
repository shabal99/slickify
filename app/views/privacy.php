<?php $contact = e((string) config('contact_email', 'hello@slickify.com')); ?>
<article class="card legal">
  <h1>Privacy policy</h1>
  <p class="muted">Last updated <?= e($updated) ?></p>

  <p>Slickify is run by BitWide Inc., 214 11 Ave SE, Calgary, Alberta, Canada. This page explains what we collect, why, who we share it with, and what you can do about it. We wrote it in plain language. If anything is unclear, email <a href="mailto:<?= $contact ?>"><?= $contact ?></a>.</p>

  <h2>The short version</h2>
  <ul>
    <li>Your stories belong to you and your family. We don't sell them, rent them or use them for advertising.</li>
    <li>Only the people you give access to can see them.</li>
    <li>You can download everything or delete it whenever you like.</li>
  </ul>

  <h2>What we collect</h2>
  <ul>
    <li><strong>Account details:</strong> names and email addresses of the people who set up an account and the family they invite.</li>
    <li><strong>Storyteller details:</strong> name, email address, birth year and time zone, so we can send questions at the right time and match them to the right part of life.</li>
    <li><strong>Stories:</strong> written answers, voice recordings, transcripts, photos, titles, comments and reactions.</li>
    <li><strong>Technical details:</strong> a sign-in cookie, and basic server logs (such as IP address and pages visited) used to keep the service secure and working. We don't use advertising or tracking cookies.</li>
  </ul>

  <h2>How we use it</h2>
  <ul>
    <li>To send questions, sign-in links, weekly summaries and service messages.</li>
    <li>To turn voice recordings into text, and to suggest follow-up questions based on stories that have been told.</li>
    <li>To show stories to the people who have been given access, and to build book drafts.</li>
    <li>To keep the service secure, fix problems and improve it.</li>
  </ul>

  <h2>Who we share it with</h2>
  <p>We use a small number of service providers to run Slickify. They only receive what they need to do their job:</p>
  <ul>
    <li><strong>Postmark</strong> sends and receives our emails, including the replies storytellers send.</li>
    <li><strong>OpenAI</strong> transcribes voice recordings, suggests follow-up questions, writes tidied versions of a story when the storyteller asks for help, and runs the companion's voice and typed conversations. Details a storyteller protects are never sent. OpenAI does not use what we send through its API to train its models.</li>
    <li><strong>Our hosting provider</strong> runs the servers where your stories are stored.</li>
    <li>If you order a printed book in the future, our printing partner will receive the book file and shipping address.</li>
  </ul>
  <p>Some of these providers are outside Canada, so your information may be processed in other countries, including the United States, under those countries' laws. We'll share information with authorities only if the law requires it.</p>

  <h2>Who can see your stories</h2>
  <p>The storyteller, the person who set up the account, and the family members they give access to. The account owner chooses who sees which storyteller, and each storyteller can remove anyone from their own stories. Only the storyteller can edit or delete what they wrote.</p>

  <h2>How long we keep it</h2>
  <p>We keep stories for as long as the account is open, because keeping them is the point of Slickify. If an account is closed, we delete its stories, recordings and photos within 30 days, apart from routine backups, which are overwritten within a further 30 days.</p>

  <h2>Your choices</h2>
  <ul>
    <li><strong>See and download:</strong> every story page has a download of all stories.</li>
    <li><strong>Correct or delete:</strong> storytellers can edit or delete their own stories at any time.</li>
    <li><strong>Pause:</strong> every question email has a link to pause or get fewer emails.</li>
    <li><strong>Close an account:</strong> email us and we'll delete it.</li>
    <li><strong>Questions or complaints:</strong> email <a href="mailto:<?= $contact ?>"><?= $contact ?></a>. You can also contact the Office of the Privacy Commissioner of Canada.</li>
  </ul>

  <h2>Security</h2>
  <p>Connections are encrypted, and sign-in links work once and expire quickly. Stories, comments, recordings and photos are encrypted when stored, with a key kept apart from the database and its backups. Storytellers can also protect single details, like a maiden name, so that only they (or only they and family) can see them. No system is perfect, and if something goes wrong that affects your information, we'll tell you. <a href="/safety">Is my story safe?</a> explains more.</p>

  <h2>Children</h2>
  <p>Accounts are for adults. Stories may mention children in the family, and only the people given access can see them.</p>

  <h2>Changes</h2>
  <p>If we change this policy in a way that matters, we'll email account owners before it takes effect.</p>
</article>

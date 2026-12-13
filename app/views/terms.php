<?php $contact = e((string) config('contact_email', 'hello@slickify.com')); ?>
<article class="card legal">
  <h1>Terms of use</h1>
  <p class="muted">Last updated <?= e($updated) ?></p>

  <p>These terms are an agreement between you and BitWide Inc. ("we"), 214 11 Ave SE, Calgary, Alberta, Canada, which runs Slickify. By using Slickify you agree to them.</p>

  <h2>The service</h2>
  <p>Slickify sends questions to a storyteller, collects their answers and stories, and shares them with the family members who have been given access. Slickify is free while it is in early access. If we introduce paid plans, we'll tell you before you're charged anything, and nothing is charged without your agreement.</p>

  <h2>Your account</h2>
  <ul>
    <li>You must be 18 or older to set up an account.</li>
    <li>Only set someone up as a storyteller if they know about it and are happy to take part. They can pause or stop at any time.</li>
    <li>Only invite people the storyteller would be comfortable sharing their stories with.</li>
    <li>Keep your email account secure, since sign-in links are sent there.</li>
  </ul>

  <h2>Your stories</h2>
  <p>Stories belong to the people who tell them. You give us permission to store them, process them (for example, transcribing recordings and suggesting follow-up questions), and show them to the people with access, only so that we can provide Slickify. We don't claim ownership and we don't use them for advertising.</p>
  <p>Please don't post anything you don't have the right to share, anything unlawful, or anything meant to harm or harass someone. We may remove content or close accounts that break these rules.</p>

  <h2>Availability</h2>
  <p>We work hard to keep Slickify running and your stories safe, and we keep backups. Even so, the service is provided as it is, and we can't promise it will always be available or free of errors. Download your stories from time to time if you'd like your own copy.</p>

  <h2>Liability</h2>
  <p>To the extent the law allows, we're not responsible for indirect or unexpected losses, and our total responsibility to you is limited to the amount you've paid us in the past 12 months (which, during early access, is nothing). Nothing in these terms limits rights you have under consumer protection law.</p>

  <h2>Ending</h2>
  <p>You can stop using Slickify at any time and ask us to delete your account. If we ever decide to shut Slickify down, we'll give at least 60 days' notice so you can download everything.</p>

  <h2>Changes and law</h2>
  <p>We'll email account owners about important changes before they take effect. These terms are governed by the laws of Alberta and the federal laws of Canada that apply there.</p>

  <p>Questions: <a href="mailto:<?= $contact ?>"><?= $contact ?></a></p>
</article>

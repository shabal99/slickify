<!doctype html>
<html lang="en">
<body style="margin:0;padding:0;background:#f6f1ea;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f1ea;padding:24px 12px;">
<tr><td align="center">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px;">
    <tr><td style="padding:24px 32px 0;"><img src="<?= e(url('/assets/logo-email.png')) ?>" width="171" height="64" alt="Slickify" style="display:block;border:0;outline:none;font-family:Georgia,serif;font-size:22px;color:#7a3e2b;font-weight:bold;"></td></tr>
    <tr><td style="padding:16px 32px 32px;font-family:Georgia,'Times New Roman',serif;font-size:18px;line-height:1.55;color:#2b2522;">
      <?= $inner ?>
    </td></tr>
  </table>
  <?php if ($footer): ?>
  <p style="max-width:600px;font-family:Arial,sans-serif;font-size:12px;color:#8a7f78;line-height:1.5;margin:16px auto 0;"><?= e($footer) ?></p>
  <?php endif; ?>
</td></tr>
</table>
</body>
</html>

<?php $logoHref ??= null; $tag = $logoHref ? 'a' : 'span'; ?>
<<?= $tag ?> class="logo"<?= $logoHref ? ' href="' . e($logoHref) . '"' : '' ?> aria-label="Slickify">
  <span class="logo-bubble">
    <svg class="logo-q" width="11" height="11" fill="#f0c9b5" viewBox="0 0 100 100" aria-hidden="true"><g transform="rotate(180 50 50)"><path d="M30 58a12 12 0 1 1 12-12c0 13-6 23-17 28l-3-5c6-3 9-7 10-11zM62 58a12 12 0 1 1 12-12c0 13-6 23-17 28l-3-5c6-3 9-7 10-11z"/></g></svg>
    <span class="logo-word">Slickify</span>
    <svg class="logo-q" width="11" height="11" fill="#f0c9b5" viewBox="0 0 100 100" aria-hidden="true"><path d="M30 58a12 12 0 1 1 12-12c0 13-6 23-17 28l-3-5c6-3 9-7 10-11zM62 58a12 12 0 1 1 12-12c0 13-6 23-17 28l-3-5c6-3 9-7 10-11z"/></svg>
  </span>
  <svg class="logo-tail" width="16" height="11" fill="#7a3e2b" viewBox="0 0 16 11" aria-hidden="true"><path d="M0 0H16L3 11Z"/></svg>
</<?= $tag ?>>

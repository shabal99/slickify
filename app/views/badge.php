<?php
// One badge medallion. $icon, $earned (bool), $small (bool).
$paths = [
    'book' => '<path d="M4 5h7v14H4zM13 5h7v14h-7z"/>',
    'hand' => '<path d="M4 5h16v10H9l-5 4z"/>',
    'mic' => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M6 11a6 6 0 0 0 12 0M12 17v4"/>',
    'photo' => '<rect x="3" y="6" width="18" height="13" rx="2"/><circle cx="12" cy="12.5" r="3.5"/>',
    'pen' => '<path d="M4 20l4-1 11-11-3-3L5 16z"/>',
    'chair' => '<path d="M7 3v18M7 12h10v9M17 3v9M7 6h10"/>',
    'flame' => '<path d="M12 3c3 4 6 6 6 11a6 6 0 0 1-12 0c0-3 2-5 3-7 1 2 2 3 3 3 0-2 0-4 0-7z"/>',
    'shelf' => '<path d="M3 20h18M5 20V6h3v14M10 20V8h3v12M15 20l2-13 3 1-2 12"/>',
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'quill' => '<path d="M20 4C10 4 6 10 5 20M5 20c6-2 9-5 10-9"/>',
    'leaf' => '<path d="M5 19c0-9 6-14 14-14 0 8-5 14-14 14zM5 19l8-8"/>',
    'door' => '<rect x="6" y="3" width="12" height="18" rx="1"/><circle cx="15" cy="12" r="1"/>',
    'patch' => '<rect x="4" y="4" width="16" height="16" rx="3"/><rect x="7.5" y="7.5" width="9" height="9" rx="1" stroke-dasharray="2 2"/>',
    'map' => '<path d="M3 6l6-2 6 2 6-2v14l-6 2-6-2-6 2zM9 4v14M15 6v14"/>',
    'quilt' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18M15 3v18M3 9h18M3 15h18"/>',
    'ear' => '<path d="M9 9a3 3 0 1 1 4 3c-1 .5-1 1-1 2M12 17v1"/>',
    'star' => '<path d="M12 3l2.7 5.6 6.3.9-4.5 4.4 1 6.1L12 17l-5.5 3 1-6.1L3 9.5l6.3-.9z"/>',
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'heart' => '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/>',
    'gift' => '<rect x="4" y="9" width="16" height="11" rx="1"/><path d="M3 9h18M12 9v11M12 9c-2-4-6-3-4-1M12 9c2-4 6-3 4-1"/>',
    'key' => '<circle cx="8" cy="12" r="4"/><path d="M12 12h9M18 12v3M21 12v3"/>',
];
$small = !empty($small);
$px = $small ? 18 : 26;
?><span class="medal<?= $small ? ' small' : '' ?><?= $earned ? ' earned' : '' ?>"><svg width="<?= $px ?>" height="<?= $px ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $paths[$icon] ?? $paths['star'] ?></svg></span>

<?php
// config/helpers.php - small view and request helpers used everywhere.

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string {
    return APP_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never {
    header('Location: ' . (preg_match('#^https?://#i', $path) ? $path : url($path)));
    exit;
}

// ---- Flash messages -------------------------------------------------------
function flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_result(array $result): void {
    flash($result['success'] ? 'success' : 'error', $result['message']);
}

function take_flashes(): array {
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    // Older code paths may still use these keys.
    if (!empty($_SESSION['flash_success'])) { $items[] = ['type' => 'success', 'message' => $_SESSION['flash_success']]; unset($_SESSION['flash_success']); }
    if (!empty($_SESSION['flash_error']))   { $items[] = ['type' => 'error',   'message' => $_SESSION['flash_error']];   unset($_SESSION['flash_error']); }
    return $items;
}

// ---- Formatting -----------------------------------------------------------
function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out !== '' ? $out : 'U';
}

function fmt_date(?string $dt, string $format = 'd M Y'): string {
    return $dt ? date($format, strtotime($dt)) : '-';
}

function fmt_datetime(?string $dt): string {
    return $dt ? date('d M Y, h:i A', strtotime($dt)) : '-';
}

function time_ago(?string $dt): string {
    if (!$dt) return '-';
    $diff = time() - strtotime($dt);
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60) . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600) . ' h ago';
    if ($diff < 604800) return floor($diff / 86400) . ' d ago';
    return fmt_date($dt);
}

function pct(float|int $part, float|int $whole, int $decimals = 1): string {
    return $whole > 0 ? number_format($part / $whole * 100, $decimals) : '0';
}

function mask_nid(string $nid): string {
    $len = strlen($nid);
    return $len > 6 ? substr($nid, 0, 3) . str_repeat('*', $len - 6) . substr($nid, -3) : $nid;
}

// ---- Candidate photo URLs ---------------------------------------------------
// Old rows may contain absolute URLs from another machine. Keep only the path under /assets/.
function resolveCandidatePhotoUrl(?string $url): string {
    $url = trim((string)$url);
    if ($url === '') return '';
    $appUrl = rtrim(APP_URL, '/');
    if (preg_match('#/assets/images/candidates/[^?\#]+#i', $url, $m)) {
        return $appUrl . $m[0];
    }
    if (preg_match('#^https?://#i', $url)) return $url;
    return $appUrl . '/' . ltrim($url, '/');
}

// ---- Icons (inline SVG, stroke based, inherit text colour) ------------------------
function icon(string $name, string $class = ''): string {
    static $paths = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'ballot'   => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 12.5l3 3 5-6"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 010 6.8"/><path d="M18 14.3c2 .7 3.5 2.5 3.5 5.7"/>',
        'shield'   => '<path d="M12 3l8 3v6c0 4.5-3.2 8.2-8 9-4.8-.8-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'chart'    => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'flag'     => '<path d="M5 21V4"/><path d="M5 4h12l-2 4 2 4H5"/>',
        'pin'      => '<path d="M12 21s7-6.2 7-12a7 7 0 10-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/>',
        'list'     => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'alert'    => '<path d="M12 3l10 18H2z"/><path d="M12 10v5"/><path d="M12 18.2v.1"/>',
        'check'    => '<path d="M5 12.5l4.5 4.5L19 7"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/>',
        'x-circle' => '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
        'x'        => '<path d="M6 6l12 12M18 6L6 18"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 7.8v.1"/>',
        'pause'    => '<rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/>',
        'play'     => '<path d="M7 4.5v15l12-7.5z"/>',
        'trophy'   => '<path d="M8 4h8v6a4 4 0 01-8 0z"/><path d="M8 6H4v1a4 4 0 004 4"/><path d="M16 6h4v1a4 4 0 01-4 4"/><path d="M12 14v4"/><path d="M8 21h8"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'menu'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'chevron'  => '<path d="M9 6l6 6-6 6"/>',
        'refresh'  => '<path d="M20 11a8 8 0 00-14-4L4 9"/><path d="M4 4v5h5"/><path d="M4 13a8 8 0 0014 4l2-2"/><path d="M20 20v-5h-5"/>',
        'cpu'      => '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9.5" y="9.5" width="5" height="5"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'eye'      => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'  => '<path d="M3 3l18 18"/><path d="M10.6 6.1A9.8 9.8 0 0112 6c6.4 0 10 6 10 6a17 17 0 01-3.2 3.9"/><path d="M6.6 6.7A17 17 0 002 12s3.6 6 10 6c1.5 0 2.8-.3 4-.8"/><path d="M9.9 9.9a3 3 0 004.2 4.2"/>',
        'file'     => '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/>',
        'key'      => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9"/><path d="M16 7l3 3"/>',
        'ban'      => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        'send'     => '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4z"/>',
        'download' => '<path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M4 21h16"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'trash'    => '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/>',
        'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 6l4 4"/>',
        'map'      => '<path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>',
        'receipt'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'sparkle'  => '<path d="M12 3l2 6 6 2-6 2-2 6-2-6-6-2 6-2z"/>',
        'link'     => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
        'inbox'    => '<path d="M3 13l3-8h12l3 8"/><path d="M3 13v6h18v-6h-5l-1 3H9l-1-3z"/>',
        'flask'    => '<path d="M9 3h6"/><path d="M10 3v6L4.5 19a1.5 1.5 0 001.3 2h12.4a1.5 1.5 0 001.3-2L14 9V3"/><path d="M7.5 15h9"/>',
    ];
    $inner = $paths[$name] ?? $paths['info'];
    return '<svg class="icon ' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
}

// ---- Small UI fragments ---------------------------------------------------------
function pill(string $text, string $tone = 'gray', ?string $iconName = null): string {
    return '<span class="pill pill-' . e($tone) . '">' . ($iconName ? icon($iconName) : '') . e($text) . '</span>';
}

function avatar(string $name, string $photoUrl = '', string $color = '', string $size = ''): string {
    $style = $color !== '' ? ' style="--ring:' . e($color) . '"' : '';
    $cls = 'avatar' . ($size ? ' avatar-' . e($size) : '');
    if ($photoUrl !== '') {
        return '<span class="' . $cls . '"' . $style . '><img src="' . e($photoUrl) . '" alt="" loading="lazy"></span>';
    }
    return '<span class="' . $cls . '"' . $style . '>' . e(initials($name)) . '</span>';
}

// Table cell with a label shown when the table collapses to cards on small screens.
function td(string $label, string $html, string $class = ''): string {
    return '<td data-label="' . e($label) . '"' . ($class ? ' class="' . e($class) . '"' : '') . '>' . $html . '</td>';
}

// Circular risk gauge. $score is 0-100, $level is low | medium | high.
function risk_meter(float $score, string $level, bool $small = false): string {
    return '<span class="meter meter-' . e($level) . ($small ? ' meter-sm' : '') . '" style="--v:' . (int)round($score)
         . '" role="img" aria-label="Risk score ' . (int)round($score) . ' out of 100, ' . e($level) . '"><span>' . (int)round($score) . '</span></span>';
}

function level_pill(string $level): string {
    return pill(ucfirst($level) . ' risk', ['high' => 'red', 'medium' => 'amber', 'low' => 'green'][$level] ?? 'gray');
}

function engine_note(?string $engine): string {
    if (!$engine) return '';
    $fallback = str_contains($engine, 'fallback');
    return '<span class="small ' . ($fallback ? '' : 'muted') . '" ' . ($fallback ? 'style="color:var(--amber)"' : '') . '>'
         . ($fallback ? 'Rule-based fallback (AI service offline)' : 'Model: ' . e($engine)) . '</span>';
}

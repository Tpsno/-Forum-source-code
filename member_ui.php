<?php
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) { http_response_code(404); exit; }

function member_ui_role($role) {
    $key = ['owner' => 'account_owner', 'admin' => 'account_admin', 'vip' => 'account_vip', 'user' => 'account_member'][$role] ?? 'account_member';
    return t($key);
}

function member_ui_icon($name) {
    $paths = [
        'overview' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'shield' => '<path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6z"/><path d="m9 12 2 2 4-4"/>',
        'message' => '<path d="M21 12a8 8 0 0 1-8 8H4l-2 2V12a9 9 0 0 1 19 0Z"/><path d="M7 9h9M7 13h6"/>',
        'post' => '<rect x="4" y="3" width="16" height="18" rx="3"/><path d="M8 8h8M8 12h8M8 16h4"/>',
        'wallet' => '<rect x="3" y="5" width="18" height="15" rx="3"/><path d="M3 8V6a3 3 0 0 1 3-3h12M16 11h5v5h-5a2 2 0 0 1 0-5Z"/>',
        'star' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'shop' => '<path d="m3 8 2-5h14l2 5v13H3zM3 8h18M8 12a4 4 0 0 0 8 0"/>',
        'ticket' => '<path d="M3 7h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4zM15 7v3m0 4v2m0 2v1"/>',
        'gift' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13M12 8H8a3 3 0 1 1 3-3Zm0 0h4a3 3 0 1 0-3-3Z"/>',
    ];
    return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['overview']) . '</svg>';
}

function member_ui_avatar($user, $profile) {
    if (!empty($profile['avatar'])) {
        return '<img class="account-avatar" src="../' . h($profile['avatar']) . '" alt="' . h(t('mp_avatar_alt')) . '">';
    }
    return '<span class="account-avatar account-avatar-fallback" aria-hidden="true">' . h(mb_strtoupper(mb_substr($user['username'], 0, 1))) . '</span>';
}

function member_ui_counts($db, $userId, $publicOnly = false) {
    $filter = $publicOnly ? ' AND is_anonymous=0' : '';
    return $db->fetch('SELECT (SELECT COUNT(*) FROM forum_posts WHERE user_id=?' . $filter . ') AS topics, (SELECT COUNT(*) FROM forum_replies WHERE user_id=?) AS replies', [$userId, $userId]);
}

<?php
declare(strict_types=1);

/**
 * Render the house-roof and leaf brand emblem SVG matching the portal identity.
 */
function brand_emblem_svg(string $class = 'brand-emblem-svg'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 80 46" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
        . '<path d="M12 27L40 6L61 21.8" stroke="#0B3B18" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<rect x="52" y="9" width="6" height="8" rx="0.8" fill="#0B3B18"/>'
        . '<rect x="35.5" y="15" width="3.8" height="3.8" rx="0.5" fill="#B88416"/>'
        . '<rect x="40.7" y="15" width="3.8" height="3.8" rx="0.5" fill="#B88416"/>'
        . '<rect x="35.5" y="20.2" width="3.8" height="3.8" rx="0.5" fill="#B88416"/>'
        . '<rect x="40.7" y="20.2" width="3.8" height="3.8" rx="0.5" fill="#B88416"/>'
        . '<path d="M14 29C25 22 36 25 46 31C36 28 24 27 14 29Z" fill="#5CA62E"/>'
        . '<path d="M36 31C48 20 62 20 71 29C60 25 49 27 39 33C37 32.5 36.2 31.8 36 31Z" fill="#468C21"/>'
        . '</svg>';
}

/**
 * Render a clean 1.75px stroke icon from a compact map.
 */
function ui_icon(string $name, string $class = 'ui-icon'): string
{
    $paths = [
        'home' => '<path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'box' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3.3 8.2L12 13l8.7-4.8"/><path d="M12 22V13"/>',
        'plus-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        'inbox' => '<path d="M4 4h16l2 10v6a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1v-6L4 4z"/><path d="M2 14h6l2 3h4l2-3h6"/>',
        'repeat' => '<path d="M17 2l4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0 1 16 0"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20a7 7 0 0 1 14 0"/><path d="M16 5.2a3.5 3.5 0 0 1 0 6.6"/><path d="M18 14a6 6 0 0 1 4 6"/>',
        'tag' => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'alert' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><circle cx="12" cy="17" r="0.8"/>',
        'bar-chart' => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
        'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.35-4.35"/>',
        'shield' => '<path d="M12 2l7 3.5v6c0 5-3.5 9-7 10.5-3.5-1.5-7-5.5-7-10.5v-6L12 2z"/><path d="M9 12l2 2 4-4"/>',
        'leaf' => '<path d="M17 3C10 3 4 9 4 16c0 1.5.5 3 1.5 4.5C7 19.5 8.5 19 10 19c7 0 11-6 11-14 0-.7-.1-1.3-.3-2H17z"/><path d="M4 20c3-4 7-7 12-9"/>',
        'monitor' => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'eye' => '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 7 11 7a21.8 21.8 0 0 1-3.17 4.49"/><path d="M1 1l22 22"/>',
        'user-plus' => '<circle cx="9" cy="8" r="4"/><path d="M2 20a7 7 0 0 1 14 0"/><path d="M19 8v6M16 11h6"/>',
        'log-in' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
        'log-out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>',
        'map-pin' => '<path d="M21 10c0 7-9 12-9 12S3 17 3 10a9 9 0 1 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
    ];

    $body = $paths[$name] ?? $paths['grid'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

/**
 * Return the sidebar navigation items for the active user role.
 */
function sidebar_nav_items(?array $me): array
{
    if (!$me) {
        return [
            ['page' => 'home', 'label' => 'Home', 'icon' => 'home', 'match' => ['home']],
            ['page' => 'catalog', 'label' => 'Browse Resources', 'icon' => 'box', 'match' => ['catalog', 'item']],
            ['page' => 'login', 'label' => 'Sign In', 'icon' => 'log-in', 'match' => ['login']],
            ['page' => 'register', 'label' => 'Create Account', 'icon' => 'user-plus', 'match' => ['register']],
        ];
    }

    if ($me['role'] === 'admin') {
        return [
            ['page' => 'home', 'label' => 'Home', 'icon' => 'home', 'match' => ['home']],
            ['page' => 'admin-dashboard', 'label' => 'Overview', 'icon' => 'grid', 'match' => ['admin-dashboard']],
            ['page' => 'catalog', 'label' => 'Browse Resources', 'icon' => 'box', 'match' => ['catalog', 'item']],
            ['page' => 'admin-users', 'label' => 'Members', 'icon' => 'users', 'match' => ['admin-users']],
            ['page' => 'admin-items', 'label' => 'Manage Resources', 'icon' => 'file-text', 'match' => ['admin-items', 'edit-item']],
            ['page' => 'admin-categories', 'label' => 'Categories', 'icon' => 'tag', 'match' => ['admin-categories']],
            ['page' => 'admin-requests', 'label' => 'Requests', 'icon' => 'inbox', 'match' => ['admin-requests']],
            ['page' => 'admin-borrowings', 'label' => 'Active Loans', 'icon' => 'repeat', 'match' => ['admin-borrowings']],
            ['page' => 'admin-overdue', 'label' => 'Overdue Items', 'icon' => 'alert', 'match' => ['admin-overdue']],
            ['page' => 'admin-history', 'label' => 'History', 'icon' => 'clock', 'match' => ['admin-history']],
            ['page' => 'admin-reports', 'label' => 'Reports', 'icon' => 'bar-chart', 'match' => ['admin-reports']],
            ['page' => 'admin-logs', 'label' => 'Activity Logs', 'icon' => 'activity', 'match' => ['admin-logs']],
            ['page' => 'notifications', 'label' => 'Notifications', 'icon' => 'bell', 'match' => ['notifications'], 'badge' => unread_count((int)$me['user_id'])],
            ['page' => 'profile', 'label' => 'My Profile', 'icon' => 'user', 'match' => ['profile']],
        ];
    }

    return [
        ['page' => 'home', 'label' => 'Home', 'icon' => 'home', 'match' => ['home']],
        ['page' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'grid', 'match' => ['dashboard']],
        ['page' => 'catalog', 'label' => 'Browse Resources', 'icon' => 'box', 'match' => ['catalog', 'item']],
        ['page' => 'my-items', 'label' => 'My Listings', 'icon' => 'file-text', 'match' => ['my-items', 'add-item', 'edit-item']],
        ['page' => 'requests', 'label' => 'Requests & Returns', 'icon' => 'inbox', 'match' => ['requests']],
        ['page' => 'my-borrowings', 'label' => 'My Borrowings', 'icon' => 'repeat', 'match' => ['my-borrowings']],
        ['page' => 'notifications', 'label' => 'Notifications', 'icon' => 'bell', 'match' => ['notifications'], 'badge' => unread_count((int)$me['user_id'])],
        ['page' => 'profile', 'label' => 'My Profile', 'icon' => 'user', 'match' => ['profile']],
    ];
}

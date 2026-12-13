<?php

/*
 * Sections of the platform admin and the ready-made access presets. An admin
 * whose permission list is empty-null keeps full access, so existing admins
 * are unaffected until a super admin restricts them.
 */
return [
    'sections' => [
        'overview',
        'organizations',
        'users',
        'subscriptions',
        'plans',
        'manual-payments',
        'promotions',
        'releases',
        'tools',
        'website',
        'seo',
        'contacts',
        'team',
        'system',
        'settings',
        'admins',
        'features',
        'restore',
    ],

    'presets' => [
        'full' => [
            'overview', 'organizations', 'users', 'subscriptions', 'plans', 'manual-payments',
            'promotions', 'releases', 'tools', 'website', 'seo', 'contacts', 'team', 'system', 'settings', 'features', 'restore',
        ],
        'marketing' => ['overview', 'promotions', 'releases', 'website', 'seo', 'contacts'],
        'support' => ['overview', 'organizations', 'users', 'subscriptions', 'contacts'],
        'finance' => ['overview', 'subscriptions', 'plans', 'manual-payments', 'promotions', 'team'],
    ],
];

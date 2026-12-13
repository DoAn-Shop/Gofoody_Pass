<?php

return [
    'password_reset' => [
        'subject' => '[GoFoody] Password reset code',
        'heading' => 'Reset your password',
        'intro' => 'Your password reset code is:',
        'expiry' => 'The code is valid for :minutes minutes and can be used only once.',
        'ignore' => 'If you did not request a password reset, please ignore this email.',
        'warning' => 'Do not share this code with anyone, including GoFoody staff.',
    ],
    'account_link' => [
        'reset' => [
            'subject' => '[GoFoody] Reset your admin password',
            'heading' => 'Reset your password',
            'intro' => 'Click the button below to set a new password for your GoFoody admin account.',
            'action' => 'Set new password',
            'expiry' => 'The link is valid for :minutes minutes and can be used only once.',
            'ignore' => 'If you did not request a password reset, please ignore this email.',
        ],
        'invite' => [
            'subject' => '[GoFoody] You are invited',
            'heading' => 'You are invited to GoFoody',
            'intro' => 'An administrator created a :role account for you. Click the button below to set your password.',
            'action' => 'Set password',
            'expiry' => 'The link is valid for :hours hours and can be used only once.',
            'ignore' => 'If you were not expecting this invitation, please ignore this email.',
        ],
    ],
];

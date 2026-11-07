<?php

// Source: User Manual sections 2.9 and 2.10.
return [
    'id' => 'account',
    'title' => 'Managing Your Account',
    'blocks' => [
        ['type' => 'p', 'text' => 'Click Account in the menu. Your name, ID number and other details are shown for reading only. Contact the clinic if one of them is wrong.'],
        ['type' => 'h', 'text' => 'Change your email'],
        ['type' => 'steps', 'items' => [
            'Type your new email address under Contact details.',
            'Type your current password when asked, then save.',
        ]],
        ['type' => 'h', 'text' => 'Change your password'],
        ['type' => 'steps', 'items' => [
            'Under the password section click Send code. A 6 character code is sent to your email.',
            'Type the code. It is valid for 10 minutes and you have 5 tries. Use Resend if needed, after waiting 60 seconds.',
            'Type your new password (at least 8 characters) and confirm it, then save.',
        ]],
        ['type' => 'h', 'text' => 'Notification preferences'],
        ['type' => 'p', 'text' => 'Tick the email opt-out box if you no longer want appointment emails. You still see your notices inside the portal.'],
        ['type' => 'h', 'text' => 'Forgot your password'],
        ['type' => 'steps', 'items' => [
            'On the Patient Login page click Forgot your password?.',
            'Type the email address registered in ACMS and submit. For your privacy ACMS shows the same message whether or not the email is on file.',
            'Open your email, copy the 6 character code and enter it on the verification page.',
            'Type and confirm your new password (at least 8 characters), then log in.',
        ]],
        ['type' => 'note', 'text' => 'Only activated accounts can reset a password. If you never activated your account, use your activation email instead.'],
    ],
];

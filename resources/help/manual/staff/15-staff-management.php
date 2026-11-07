<?php

// Source: User Manual section 6.2.
return [
    'id' => 'staff-management',
    'title' => 'Staff Management',
    'permissions' => ['staff_management'],
    'blocks' => [
        ['type' => 'p', 'text' => 'Click Staff Management. The table lists each staff member with their email, employee ID, role, assigned branch and whether the account is active.'],
        ['type' => 'list', 'items' => [
            'To add a staff member, click the add button and enter the name, email, employee ID and role. A Director can create Nurse, Physician and Dentist accounts. The new account cannot log in until you set a password with Reset password.',
            'Click Manage to change a staff member\'s role or branch, to give or remove individual permissions (Use role default, Grant or Revoke), or to reset their password. Enter the new password twice.',
            'To stop someone from logging in, click their Active button and confirm. Click it again to reactivate the account.',
        ]],
        ['type' => 'h', 'text' => 'Limits'],
        ['type' => 'list', 'items' => [
            'You cannot change your own role, branch, permissions or active status.',
            'A Director cannot change a Super Admin and cannot reset the password of another Director or a Super Admin.',
            'Only a Super Admin can give or remove the Staff Management permission.',
        ]],
    ],
];

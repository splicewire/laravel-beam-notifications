<?php

return [
    'submission' => [
        'new' => 'New submission',
        'titled' => 'New submission: :title',
    ],
    'notification' => 'Notification',
    'hook_health' => [
        'disabled' => [
            'subject' => 'Webhook disabled: :endpoint',
            'body' => 'The webhook to :endpoint was disabled after :failures consecutive delivery failures. Fix the endpoint, then reset the hook to resume delivery.',
        ],
        'verified' => [
            'subject' => 'Webhook verified: :endpoint',
            'body' => 'The webhook to :endpoint answered its verification ping and is now verified.',
        ],
    ],
];

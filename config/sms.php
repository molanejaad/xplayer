<?php
return [
    'sms_user' => getenv('XPLAYER_SMS_USER') ?: '',
    'sms_pass' => getenv('XPLAYER_SMS_PASS') ?: '',
    'sms_body_id' => 607871,
    'sms_url' => 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber',
    'sms_test_show_code' => false,
    'code_digits' => 5,
    'code_ttl' => 120,
    'max_attempts' => 30,
    'resend_after' => 60,
    'max_per_mobile_hour' => 30,
    'max_per_ip_hour' => 10,
];

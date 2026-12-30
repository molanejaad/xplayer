<?php
return [
    'sms_user' => getenv('XPLAYER_SMS_USER') ?: '',
    'sms_pass' => getenv('XPLAYER_SMS_PASS') ?: '',
    'sms_body_id' => 631361, // the login code: {0} the code
    // Ready-made texts of the SMS panel for «ارتباط با ما». 0: that message is not sent.
    'sms_answer_body_id' => 631362, // to the person whose ticket was answered: {0} their name
    'sms_owner_body_id' => 0, // to the site owner: {0} «تیکت تازه» or «درخواست تماس», {1} the number
    'sms_plan_body_id' => 637752, // to a teacher whose plan is about to end: {0} their name, {1} «۷ روز دیگر» or «فردا»
    'owner_mobile' => '', // where the owner's messages go
    'sms_url' => 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber',
    'sms_test_show_code' => false,
    'code_digits' => 5,
    'code_ttl' => 120,
    'max_attempts' => 30,
    'resend_after' => 60,
    'max_per_mobile_hour' => 30,
    'max_per_ip_hour' => 10,
];

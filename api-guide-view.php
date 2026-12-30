<?php
declare(strict_types=1);

// The guide a teacher sends to the shop's programmer. It is public and holds no keys. Keep it in step with api.php.
$apiUrl = (($config['site_origin'] ?? null) ?: 'https://videro.ir') . '/api.php';

$codeBox = static function (string $title, string $code): void {
    ?><div class="code-box"><div class="code-head"><span><?= e($title) ?></span><button type="button" data-copy-code><?= icon('copy', 15) ?><span>کپی</span></button></div><pre dir="ltr" tabindex="0"><code><?= e($code) ?></code></pre></div>
<?php
};

$phpSample = str_replace('API_URL', $apiUrl, <<<'CODE'
<?php
const VIDERO_API = 'API_URL';

function videroRequest(string $method, string $query, ?array $body = null): array
{
    $curl = curl_init(VIDERO_API . '?' . $query);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . getenv('VIDERO_API_KEY'),
            'Content-Type: application/json',
        ],
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    $text = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    return ['status' => $status, 'body' => json_decode((string) $text, true)];
}

// Call this only after your server has verified the payment.
function issueLicense(string $orderId, string $name, string $mobile, array $courseIds): ?string
{
    $result = videroRequest('POST', 'resource=licenses', [
        'order_id' => $orderId,
        'label' => $name,
        'watermark' => $mobile,
        'courses' => array_map(fn ($id) => ['id' => (int) $id], $courseIds),
    ]);
    if ($result['status'] === 201 || $result['status'] === 200) {
        return $result['body']['key']; // save it with the order and show it to the buyer
    }
    // Keep the order as "waiting for license" and send the same request again later.
    error_log('Videro ' . $result['status'] . ' ' . json_encode($result['body'], JSON_UNESCAPED_UNICODE));
    return null;
}
CODE);

$errors = [
    ['401', 'invalid_api_key', 'کلید API اشتباه است یا مدرس آن را عوض کرده. کلید تازه را از مدرس بگیرید.'],
    ['402', 'wallet_payment_required', 'موجودی کیف پول مدرس کافی نیست یا پلن فضایش تمام شده است. لایسنس ساخته نشده؛ بعد از رفع مشکل، همان درخواست را دوباره بفرستید.'],
    ['403', 'account_disabled', 'حساب مدرس غیرفعال است.'],
    ['404', 'license_not_found', 'لایسنسی با این شناسه در این حساب نیست.'],
    ['409', 'order_already_used', 'این order_id قبلاً با مشخصات دیگری استفاده شده است. برای خرید تازه، شمارهٔ تازه بفرستید.'],
    ['415', 'expected_json', 'هدر Content-Type باید application/json باشد.'],
    ['400', 'invalid_json', 'بدنهٔ درخواست JSON درستی نیست.'],
    ['422', 'validation_error', 'یکی از مقدارها اشتباه است. توضیح فارسی در message می‌آید. تا اصلاح نشود، دوباره فرستادنش فایده ندارد.'],
    ['500', 'service_error', 'مشکل موقت از ویدرو است. چند دقیقه بعد همان درخواست را دوباره بفرستید.'],
];
?>
<div class="shell api-guide">
    <header>
        <p class="eyebrow">برای برنامه‌نویس فروشگاه</p>
        <h1>راهنمای اتصال فروشگاه به ویدرو</h1>
        <p>بعد از هر خرید موفق، سرور فروشگاه یک درخواست به ویدرو می‌فرستد و کلید لایسنس خریدار را می‌گیرد.</p>
        <nav aria-label="بخش‌های راهنما"><a href="#start">شروع</a><a href="#courses">فهرست دوره‌ها</a><a href="#issue">صدور لایسنس</a><a href="#retry">تکرار امن</a><a href="#php">نمونهٔ PHP</a><a href="#errors">خطاها</a><a href="#edit">خواندن و ویرایش</a></nav>
    </header>

    <section class="card" id="start">
        <h2>شروع</h2>
        <ol>
            <li>مدرس در پنل ویدرو، صفحهٔ «اتصال به فروشگاه»، کلید API می‌سازد و به شما می‌دهد.</li>
            <li>با همان کلید، شناسهٔ دوره‌ها را یک بار می‌گیرید و کنار محصول‌های فروشگاه ذخیره می‌کنید.</li>
            <li>هر بار که پرداختی <b>در سرور شما تأیید شد</b>، درخواست صدور لایسنس را می‌فرستید.</li>
            <li>کلید لایسنس (<code dir="ltr">key</code>) را با سفارش ذخیره می‌کنید و به خریدار نشان می‌دهید. خریدار آن را در پلیر وب یا نرم‌افزار ویدرو وارد می‌کند.</li>
        </ol>
        <?php $codeBox('آدرس و هدرها', "$apiUrl\n\nAuthorization: Bearer YOUR_API_KEY\nContent-Type: application/json"); ?>
        <p class="notice"><?= icon('lock', 17) ?> کلید API را فقط در سرور فروشگاه نگه دارید، نه در کد صفحه، جاوااسکریپت یا اپ. هر کسی این کلید را داشته باشد، می‌تواند از کیف پول مدرس لایسنس بسازد.</p>
    </section>

    <section class="card" id="courses">
        <h2>فهرست دوره‌ها</h2>
        <p>شناسهٔ هر دوره (<code dir="ltr">id</code>) را از اینجا بردارید.</p>
        <?php $codeBox('درخواست', "curl \"$apiUrl?resource=courses\" \\\n  -H \"Authorization: Bearer YOUR_API_KEY\"");
        $codeBox('جواب', <<<'CODE'
{
  "courses": [
    {
      "title": "موشن گرافیک",
      "id": 12,
      "chapters": [
        { "title": "فصل اول", "id": 40, "lessons": [ { "id": 301, "title": "معرفی" } ] }
      ]
    }
  ]
}
CODE); ?>
    </section>

    <section class="card" id="issue">
        <h2>صدور لایسنس</h2>
        <?php $codeBox('درخواست', "curl -X POST \"$apiUrl?resource=licenses\" \\\n  -H \"Authorization: Bearer YOUR_API_KEY\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '" . <<<'CODE'
{
    "order_id": "shop-10542",
    "label": "علی رضایی",
    "watermark": "09121234567",
    "courses": [ { "id": 12 } ]
  }'
CODE);
        $codeBox('جواب، با وضعیت 201', <<<'CODE'
{
  "id": "4f1c0a9be27d5836c1e0b7a2",
  "key": "XP-…",
  "replayed": false
}
CODE); ?>
        <div class="table-scroll"><table>
            <thead><tr><th>فیلد</th><th>توضیح</th></tr></thead>
            <tbody>
                <tr><td><code dir="ltr">order_id</code><small>لازم</small></td><td>شمارهٔ سفارش فروشگاه، به صورت متن و تا ۱۲۸ نویسه. برای هر خرید فقط یک شماره.</td></tr>
                <tr><td><code dir="ltr">label</code><small>لازم</small></td><td>نام خریدار یا عنوان لایسنس، تا ۱۸۰ حرف. مدرس لایسنس را با همین نام می‌بیند.</td></tr>
                <tr><td><code dir="ltr">courses</code><small>لازم</small></td><td>دوره‌هایی که خریده شده‌اند. برای چند دوره: <code dir="ltr">[{"id":12},{"id":15}]</code>. هر دوره کامل باز می‌شود.</td></tr>
                <tr><td><code dir="ltr">watermark</code></td><td>متنی که روی ویدئوی خریدار دیده می‌شود، از ۳ تا ۱۸۰ حرف؛ معمولاً شمارهٔ حساب کاربری او در سایت شما. واترمارک هر لایسنس مخصوص خودش است: اگر لایسنس دیگری همین را داشته باشد، ویدرو آخرش علامت می‌گذارد (مثل <code dir="ltr">09121234567#2</code>) و خطا نمی‌دهد. بعد از ساخت لایسنس عوض نمی‌شود. اگر نفرستید، از <code dir="ltr">label</code> و <code dir="ltr">viewer_contact</code> ساخته می‌شود.</td></tr>
                <tr><td><code dir="ltr">viewer_contact</code></td><td>شماره یا ایمیل خریدار، فقط برای ساختن همان واترمارک.</td></tr>
                <tr><td><code dir="ltr">device_limits</code></td><td>تعداد دستگاه در هر بستر، از ۰ تا ۹: <code dir="ltr">{"web":1,"android":1,"windows":1}</code>. هر کدام را نفرستید، از تنظیمات لایسنس‌های مدرس می‌آید.</td></tr>
                <tr><td><code dir="ltr">total_device_limit</code></td><td>سقف کل دستگاه‌ها، از ۱ تا ۹. اگر نفرستید، از تنظیمات مدرس می‌آید.</td></tr>
                <tr><td><code dir="ltr">enabled</code></td><td>اگر <code dir="ltr">false</code> باشد، لایسنس غیرفعال ساخته می‌شود. در حالت عادی نفرستید.</td></tr>
            </tbody>
        </table></div>
        <p class="muted">هزینهٔ هر لایسنس از کیف پول مدرس کم می‌شود. اگر مدرس نمایش دوره‌های دیگرش را روشن کرده باشد، ویدرو خودش آن‌ها را با قفل اضافه می‌کند و لازم نیست شما چیزی بفرستید.</p>
    </section>

    <section class="card" id="retry">
        <h2>تکرار امن</h2>
        <p>اگر جواب نرسید یا ارتباط قطع شد، <b>همان درخواست را با همان <code dir="ltr">order_id</code></b> دوباره بفرستید. لایسنس دوم ساخته نمی‌شود و هزینه‌ای هم دوباره کم نمی‌شود؛ همان کلید قبلی با وضعیت ۲۰۰ و <code dir="ltr">"replayed": true</code> برمی‌گردد.</p>
        <p class="notice">اگر پرداخت خریدار موفق بود ولی لایسنس صادر نشد، سفارش را «در انتظار لایسنس» نگه دارید و به خریدار بگویید کلیدش به‌زودی می‌رسد. بعد همان درخواست را دوباره بفرستید.</p>
    </section>

    <section class="card" id="php">
        <h2>نمونهٔ آمادهٔ PHP</h2>
        <p>کلید API را در متغیر محیطی <code dir="ltr">VIDERO_API_KEY</code> سرور بگذارید و بعد از تأیید پرداخت، <code dir="ltr">issueLicense()</code> را صدا بزنید.</p>
        <?php $codeBox('videro.php', $phpSample); ?>
        <p class="muted">برای تست، یک <code dir="ltr">order_id</code> آزمایشی بفرستید. لایسنسی که ساخته می‌شود واقعی است و هزینه‌اش از کیف پول کم می‌شود.</p>
    </section>

    <section class="card" id="errors">
        <h2>خطاها</h2>
        <p>در هر خطا، بدنهٔ جواب یک <code dir="ltr">error</code> دارد و گاهی یک <code dir="ltr">message</code> فارسی.</p>
        <div class="table-scroll"><table>
            <thead><tr><th>وضعیت</th><th>معنی و کاری که باید بکنید</th></tr></thead>
            <tbody><?php foreach ($errors as [$status, $code, $meaning]): ?>
                <tr><td><b dir="ltr"><?= $status ?></b><code dir="ltr"><?= $code ?></code></td><td><?= e($meaning) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>

    <section class="card" id="edit">
        <h2>خواندن و ویرایش لایسنس</h2>
        <p>شناسهٔ لایسنس همان <code dir="ltr">id</code> در جواب صدور است.</p>
        <?php $codeBox('خواندن', "curl \"$apiUrl?resource=licenses&id=LICENSE_ID\" \\\n  -H \"Authorization: Bearer YOUR_API_KEY\"");
        $codeBox('ویرایش، مثلاً باز کردن دورهٔ دوم', "curl -X POST \"$apiUrl?resource=licenses&id=LICENSE_ID\" \\\n  -H \"Authorization: Bearer YOUR_API_KEY\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '" . <<<'CODE'
{
    "label": "علی رضایی",
    "enabled": true,
    "courses": [ { "id": 12 }, { "id": 15 } ]
  }'
CODE); ?>
        <ul>
            <li>فهرست <code dir="ltr">courses</code> جای فهرست قبلی را می‌گیرد؛ دوره‌ای که در آن نباشد، از خریدار گرفته می‌شود.</li>
            <li><code dir="ltr">order_id</code> و <code dir="ltr">watermark</code> را در ویرایش نفرستید.</li>
            <li>اگر <code dir="ltr">enabled</code> را نفرستید، لایسنس فعال می‌شود.</li>
            <li>برای خاموش یا روشن کردن لایسنس (مثلاً بعد از لغو سفارش) فقط <code dir="ltr">{"enabled": false}</code> یا <code dir="ltr">{"enabled": true}</code> را بفرستید؛ چیز دیگری عوض نمی‌شود.</li>
            <li><code dir="ltr">GET ?resource=account</code> نام حساب، لینک پلیر و اپ‌ها را می‌دهد و اگر پلن یا کیف پول جلوی ساخت لایسنس را بگیرد، دلیلش در <code dir="ltr">problem</code> هست.</li>
            <li>هر دورهٔ تازه‌ای که باز شود، هزینه‌اش از کیف پول مدرس کم می‌شود.</li>
        </ul>
    </section>
</div>

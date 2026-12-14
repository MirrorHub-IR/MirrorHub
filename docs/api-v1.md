# MirrorHub Public API v1

API عمومی نسخهٔ ۱ برای جست‌وجوی میرورها، دریافت اطلاعات ارائه‌دهندگان و پایش و ثبت پیشنهادهای نیازمند بررسی مدیر. مسیر نسخه‌دار زیر `/api/v1/` است و API قدیمی `api.php?action=...` برای سازگاری حفظ شده است.

## سند ماشین‌خوان

- OpenAPI 3.1 JSON: `/api/v1/openapi.json`
- نمونه‌های curl: `examples/api-v1.sh`
- آدرس نمونهٔ نصب: `https://mirrorhub.ir/beta/api/v1`؛ برای نصب خودتان بخش پایه را بر اساس `SITE_URL` تغییر دهید.

## مسیرها

| متد | مسیر | کاربرد |
|---|---|---|
| GET | `/api/v1/mirrors` | فهرست و جست‌وجوی میرورهای فعال |
| GET | `/api/v1/mirrors/{slug}` | جزئیات میرور فعال |
| GET | `/api/v1/categories` | فهرست دسته‌بندی‌ها |
| GET | `/api/v1/providers` | فهرست ارائه‌دهندگان |
| GET | `/api/v1/providers/{slug}` | جزئیات ارائه‌دهنده و Base URL |
| GET | `/api/v1/stats` | آمار عمومی سایت |
| GET | `/api/v1/status` | وضعیت میرورها؛ امکان پالایش با `provider_id` |
| GET | `/api/v1/status/{slug}/history` | تاریخچهٔ صفحه‌بندی‌شدهٔ بررسی HTTP و آپتایم |
| POST | `/api/v1/contributions` | پیشنهاد میرور جهت بررسی مدیر |
| GET | `/api/v1/openapi.json` | سند OpenAPI |

پاسخ موفق دارای `success=true`، `data` و `meta` است. خطاها دارای `success=false`، `data=null` و `error.code` / `error.message` هستند. پاسخ‌های فهرستی، `page`، `per_page`، `total` و `pages` را در `meta` برمی‌گردانند.

## فیلترهای `/mirrors` و `/status`

- `q`: جست‌وجو در نام فارسی/انگلیسی، توضیحات و URL؛ حداکثر ۱۲۰ نویسه.
- `category` یا `category_id`: نامک یا شناسهٔ دسته‌بندی.
- `provider_id`: شناسهٔ دستهٔ ارائه‌دهنده. دسته باید Base URL معتبر HTTP(S) داشته باشد؛ فیلتر با رابطهٔ اتصال میرور به دسته انجام می‌شود و URL خود میرور با Base URL مقایسه نمی‌شود.
- `protocol`: یکی از `https`، `http`، `ftp`، `rsync` یا `custom`.
- `http_status`: یکی از `up`، `slow`، `down` یا `unknown`.
- `repository_health`: یکی از `healthy`، `stale`، `invalid`، `error`، `unknown` یا `not_configured`.
- `page`: از ۱ تا ۱۰۰۰۰؛ `per_page`: از ۱ تا ۱۰۰ برای فهرست میرورها و حداکثر ۵۰ برای history.

## نمونهٔ درخواست

```sh
API_BASE="https://mirrorhub.ir/beta/api/v1"
curl -fsS "$API_BASE/mirrors?q=debian&per_page=10"
curl -fsS "$API_BASE/mirrors?provider_id=12&protocol=https"
curl -fsS "$API_BASE/categories?type=software"
curl -fsS "$API_BASE/providers"
curl -fsS "$API_BASE/providers/example-provider"
curl -fsS "$API_BASE/stats"
curl -fsS "$API_BASE/status?provider_id=12"
curl -fsS "$API_BASE/status/example-mirror/history?page=2&per_page=20"
curl -fsS "$API_BASE/openapi.json"
```

## ثبت پیشنهاد

این مسیر میرور را فعال نمی‌کند؛ فقط درخواست `pending` ایجاد می‌کند تا مدیر آن را بررسی کند. هر IP حداکثر ۸ تلاش در ساعت دارد. IP خام ذخیره نمی‌شود؛ محدودیت از HMAC کلیددار روی `REMOTE_ADDR` استفاده می‌کند. نصب‌های پشت reverse proxy باید proxy مورد اعتماد را در لایهٔ وب‌سرور تنظیم کنند.

```sh
curl -fsS -X POST "$API_BASE/contributions" \
  -H 'Content-Type: application/json' \
  --data '{
    "name_fa": "نام میرور",
    "name_en": "Example Mirror",
    "urls": ["https://mirror.example.invalid/repository"],
    "protocols": ["https"],
    "description": "توضیح کوتاه",
    "phone": "+989121234567",
    "email": "you@example.com",
    "website": ""
  }'
```

نمونه از دادهٔ ساختگی استفاده می‌کند. اگر جدول‌های `request_links` یا `request_protocols` موجود نباشند، API خطا می‌دهد و پیشنهاد ناقص ذخیره نمی‌کند.

## حدود اعتبارسنجی سلامت

وضعیت HTTP و Metadata جدا هستند. برچسب `healthy` به معنی تازه/قابل‌دسترسی بودن Metadata بر اساس پروفایل پیکربندی‌شده است؛ این نتیجه امضای GPG یا صحت همهٔ بسته‌ها را اثبات نمی‌کند.

## نکته‌های امنیتی و رفتار

- Endpointهای خواندنی عمومی‌اند و API Key نمی‌خواهند.
- خروجی‌ها صفحه‌بندی و cache کوتاه دارند.
- ارسال پیشنهاد دارای اعتبارسنجی ورودی و URL، سقف ۱۰ لینک، honeypot و محدودیت نرخ است.
- پیشنهاد تنها پس از بررسی مدیر منتشر می‌شود.
- جزئیات داخلی و خطاهای SQL در پاسخ عمومی ظاهر نمی‌شوند.
- مصرف‌کننده‌ها باید پاسخ‌های موفق را cache کنند و خطاهای موقت را با backoff مدیریت کنند.

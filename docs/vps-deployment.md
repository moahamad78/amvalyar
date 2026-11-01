# استقرار اموال‌یار روی VPS

این راهنما برای Ubuntu 24.04 و Docker Compose تهیه شده است. هیچ رمز، کلید
برنامه یا خروجی پایگاه‌داده نباید در Git یا گفت‌وگوهای عمومی قرار گیرد.

## معماری

- `caddy`: ورودی HTTPS و گواهی TLS خودکار
- `app`: Laravel/Apache و زمان‌بند برنامه
- `postgres`: پایگاه‌داده PostgreSQL 16
- Docker volumes: دادهٔ PostgreSQL، تصاویر و فایل‌های برنامه و گواهی‌ها

فقط پورت‌های 80 و 443 از بیرون منتشر می‌شوند. PostgreSQL و اپلیکیشن مستقیماً
قابل دسترسی عمومی نیستند.

## نخستین راه‌اندازی

```bash
git clone --branch feature/organizational-asset-plate-workflow https://github.com/moahamad78/amvalyar.git /opt/amvalyar
cd /opt/amvalyar
cp .env.production.example .env.production
chmod 600 .env.production
```

مقادیر `APP_KEY` و `POSTGRES_PASSWORD` و `LETSENCRYPT_EMAIL` را در
`.env.production` جایگزین کنید. برای ساخت APP_KEY:

```bash
openssl rand -base64 32
```

سرویس پایگاه‌داده را پیش از انتقال داده بالا بیاورید:

```bash
docker compose --env-file .env.production -f docker-compose.vps.yml up -d postgres
```

پس از انتقال کامل داده و فایل‌ها، کل سرویس‌ها را اجرا کنید:

```bash
docker compose --env-file .env.production -f docker-compose.vps.yml up -d --build
```

## بررسی

```bash
docker compose --env-file .env.production -f docker-compose.vps.yml ps
docker compose --env-file .env.production -f docker-compose.vps.yml logs --tail=100 app
curl -I http://127.0.0.1
```

DNS را فقط بعد از تأیید سلامت برنامه تغییر دهید. برای `amvalyar.ir` و `www`
رکورد A را به IP سرور جدید تغییر دهید؛ سپس Caddy گواهی HTTPS را صادر می‌کند.

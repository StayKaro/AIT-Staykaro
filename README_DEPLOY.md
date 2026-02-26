# Deployment Guide: Supabase + Vercel PHP

This app runs PHP pages on Vercel (serverless) with **Supabase Postgres** for all persistence, **JWT HttpOnly cookies** for auth, and **Cloudinary** for image storage. There are no filesystem reads/writes at runtime.

---

## 1. Supabase Setup

1. Create a new project at [supabase.com](https://supabase.com).
2. Open **SQL Editor** and paste the contents of `supabase/migrations/001_init.sql`. Run it.  
   This creates all tables, enums, indexes, and seed data (admin/client users + default content).
3. Go to **Project Settings → Database → Connection String → Transaction Pooler** and copy the `postgres://` URI.

**Default seed credentials** (change after first login):
| Role  | Username | Password   |
|-------|----------|------------|
| Admin | `admin`  | `admin123` |
| Client| `client` | `client123`|

---

## 2. Vercel Setup

### vercel.json
The `vercel.json` is already configured:
```json
{
  "functions": { "api/**/*.php": { "runtime": "vercel-php@0.9.0" } },
  "routes": [
    { "src": "/assets/(.*)", "dest": "/assets/$1" },
    { "src": "/api/(.*)",    "dest": "/api/$1" },
    { "src": "/(.*)",        "dest": "/api/index.php" }
  ]
}
```

> **Note**: Runtime `vercel-php@0.9.0` is required. `0.6.0` fails on Node 18+ (Vercel default).

### Environment Variables

Set these in **Vercel Dashboard → Project → Settings → Environment Variables**:

| Variable | Required | Description |
|---|---|---|
| `DATABASE_URL` | ✅ | Supabase transaction pooler postgres URI |
| `JWT_SECRET` | ✅ | Random secret (min 32 chars) for signing JWT cookies |
| `CLOUDINARY_CLOUD_NAME` | ✅ | Your Cloudinary cloud name |
| `CLOUDINARY_API_KEY` | ✅ | Cloudinary API key |
| `CLOUDINARY_API_SECRET` | ✅ | Cloudinary API secret |
| `APP_ENV` | optional | Set to `local` for HTTP dev (disables `secure` cookie flag) |
| `JWT_TTL_SECONDS` | optional | JWT lifetime in seconds (default: 3600) |
| `GALLERY_MAX_BYTES` | optional | Max upload size in bytes (default: 5 MiB) |

### Deploy

```bash
# Install CLI
npm i -g vercel

# Link and deploy
vercel --prod
```

---

## 3. Website Routing

All pages are served through `api/index.php` (front controller). Clean URLs work out of the box:

| URL | Renders |
|-----|---------|
| `/` | index.php |
| `/about` | about.php |
| `/service` | service.php |
| `/gallery` | gallery.php |
| `/contact` | contact.php |
| `/login` | login.php |
| `/admin/dashboard` | admin/dashboard.php |
| `/client/dashboard` | client/dashboard.php |

---

## 4. API Endpoints

All return `{ "success": bool, "data": {...}, "error": null|string }`.

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| POST | `/api/auth/login.php` | — | Login, sets JWT cookie |
| POST | `/api/auth/logout.php` | — | Clears JWT + remember-me |
| GET | `/api/auth/me.php` | JWT | Current user info |
| GET | `/api/public/site_settings.php` | — | Site settings KV |
| GET | `/api/public/page.php?slug=home` | — | Page content |
| GET | `/api/public/gallery.php` | — | Visible gallery images |
| POST | `/api/public/contact_submit.php` | — | Submit contact form |
| POST | `/api/client/request_create.php` | client | New service request |
| GET | `/api/client/requests_list.php` | client | My requests |
| POST | `/api/admin/page_update.php` | admin | Update page content |
| POST | `/api/admin/site_settings_update.php` | admin | Update site settings |
| GET | `/api/admin/requests_list.php` | admin | All service requests |
| POST | `/api/admin/request_update_status.php` | admin | Update request status |
| POST | `/api/gallery/upload.php` | admin | Upload image to Cloudinary |

---

## 5. Local Development

```bash
# Set environment variables
export DATABASE_URL="postgres://user:pass@host:5432/dbname?sslmode=require"
export JWT_SECRET="change-me-32-chars-minimum-secret"
export APP_ENV="local"
export CLOUDINARY_CLOUD_NAME="..."
export CLOUDINARY_API_KEY="..."
export CLOUDINARY_API_SECRET="..."

# Run PHP built-in server from repo root
php -S localhost:8000
```

Visit `http://localhost:8000/` — the front controller (`api/index.php`) handles routing.

> ⚠️ **Filesystem uploads are not supported on Vercel**. All gallery images must go through Cloudinary (`/api/gallery/upload.php` or the admin Edit Gallery page).

---

## 6. Migrate Existing JSON Data

If you have data in `data/users.json` or `data/site_content.json` from the old JSON-based version:

```bash
# With DATABASE_URL set in your shell:
php scripts/migrate_json_to_db.php
```

The script upserts users, site settings, and page content idempotently. Safe to run multiple times.

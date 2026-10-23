# AduMed - Clinic Appointment Management System

A Laravel-based clinic appointment management system built with modern web technologies including Vue 3, Inertia.js, Tailwind CSS, and PostgreSQL.

## Table of Contents

- [Prerequisites](#prerequisites)
- [Installation](#installation)
- [Configuration](#configuration)
- [Deploying to Render](#deploying-to-render)
- [Collaboration Notes](#collaboration-notes)
- [Notifications (Appointment Reminders)](#notifications-appointment-reminders)
- [Database Setup](#database-setup)
- [Development](#development)
- [Testing](#testing)
- [Epidemic Curve Chart](#epidemic-curve-chart-outbreak-analytics)
- [Project Structure](#project-structure)

## Prerequisites

Before you begin, ensure you have the following installed on your machine:

- **PHP**: Version 8.3 or higher
- **Node.js**: Version 18+ and npm
- **Composer**: PHP dependency manager
- **Git**: Version control
- **PostgreSQL**: Version 12+ (or use Supabase cloud database)

### Verification

```bash
php --version           # Should be 8.3+
node --version         # Should be 18+
npm --version          # Should be 9+
composer --version     # Latest version
```

## Installation

### 1. Clone the Repository

```bash
git clone <repository-url>
cd AduMed
```

### 2. Install PHP Dependencies

```bash
composer install
```

### 3. Install Node Dependencies

```bash
npm install
```

### 4. Generate Application Key

If not already generated:

```bash
php artisan key:generate
```

## Configuration

### 1. Environment Setup

Copy the example environment file:

```bash
cp .env.example .env
```

This will create your `.env` file with default values. You'll need to customize it with the values below.

### 2. Supabase Database Setup

This project uses **PostgreSQL via Supabase** for the database.

#### Getting Your Supabase Credentials

1. Go to [supabase.com](https://supabase.com)
2. Sign in or create an account
3. Create a new project (or use existing one)
4. Go to **Project Settings** → **Database**
5. Copy the connection string under "Connection Pooling" — use the **Session pooler (port 5432)**, not the Transaction pooler (6543). `config/database.php` requires native prepared statements for correct boolean/JSON binding, and transaction-mode pooling does not reliably support them.
6. It should look like: `postgresql://postgres.[project]:[password]@aws-[region].pooler.supabase.com:5432/postgres?sslmode=require`

#### Update `.env` File

Add to your `.env`:

```env
DB_CONNECTION=pgsql
DATABASE_URL=postgresql://postgres.[project]:[password]@aws-[region].pooler.supabase.com:5432/postgres?sslmode=require
```

Replace:
- `[project]` - Your Supabase project ID
- `[password]` - Your database password (URL-encode any `@ : / ? # &` characters)
- `[region]` - Your database region (e.g., ap-south-1)

### 3. AI API Configuration

This project uses **OpenRouter** for AI capabilities.

#### Getting Your OpenRouter API Key

1. Go to [openrouter.ai](https://openrouter.ai)
2. Sign up or log in
3. Navigate to **Keys** section
4. Create a new API key
5. Copy the key

#### Update `.env` File

Add to your `.env`:

```env
AI_PROVIDER=openrouter
OPENROUTER_API_KEY=sk-or-v1-your-api-key-here
AI_MODEL=qwen/qwen3-32b:free
```

**Note**: `qwen/qwen3-32b:free` is a free model. You can change it to other available models if needed.

### 4. Application Settings

Update these in `.env` as needed:

```env
APP_NAME=Aduclinic
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
```

## Deploying to Render

`render.yaml` supplies most environment variables automatically. The ones declared
`sync: false` are deliberately left blank by the blueprint and **must be entered by hand**
under Settings → Environment on the Render service, or the container will not boot:

| Variable | Value |
| --- | --- |
| `APP_KEY` | Output of `php artisan key:generate --show` (the full `base64:...` string). Do **not** use Render's "Generate" button — it produces a random string, not a valid 32-byte AES-256-CBC cipher key. |
| `APP_URL` | The real service URL, e.g. `https://adumed-mybx-gq21.onrender.com`. Activation links are *signed* URLs whose signature covers scheme and host, so a wrong value silently breaks new-patient activation. |
| `DATABASE_URL` | The Supabase Session pooler string from [Supabase Database Setup](#2-supabase-database-setup) above. |

The mail and SMS secrets (`RESEND_API_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_REPLY_TO_ADDRESS`,
`SMS_API_KEY`, `SMS_SENDER_ID`) can stay unset while `MAIL_MAILER` and `SMS_PROVIDER` are
`log`; set them when flipping those drivers over to real delivery.

Optional: `CLINIC_RESCHEDULE_OFFER_DAYS` sets how long an unanswered reschedule offer holds
its slot. Leave it unset for the 3-day default in `config/clinic.php`.

### How the blueprint and the dashboard interact

The service is blueprint-managed, and the rule is easy to get backwards in the alarming
direction. Render **preserves** environment variables that exist on the service but are
not listed in `render.yaml` — omitting a key does not delete it, and
[syncing a Blueprint never deletes an existing resource](https://render.com/docs/infrastructure-as-code).

What does get clobbered is a *conflict*. A key declared here with a committed `value:`
overwrites whatever the dashboard holds, every time the blueprint syncs, and a sync runs on
each push that modifies `render.yaml`. That is why the delivery drivers (`MAIL_MAILER`,
`SMS_PROVIDER`) are `sync: false` instead of `value: log`.

So when adding a variable: use `sync: false` when the dashboard should own the value
(secrets, per-service tuning), or a committed `value:` when the blueprint should own it and
dashboard edits *should* be reverted. Be aware that Render only prompts for `sync: false`
variables during the initial Blueprint creation flow and ignores them on later syncs — on
an existing service you set them by hand under Settings → Environment.

#### If your settings appear to "vanish"

If env vars, the custom domain, and the service URL all seem to disappear at once, nothing
was deleted — you are looking at a **different service**. A blueprint sync can *create* a
new web service alongside the one you configured, and Render appends a suffix to the name
when `adumed` is taken (hence `adumed-mybx`). The new service has none of your
dashboard-entered values, because Render only prompts for `sync: false` variables during
the initial Blueprint creation flow and ignores them on later syncs.

That new service then fails to boot, by design: `docker-entrypoint.sh` hard-exits when
`APP_KEY` or `DATABASE_URL` is empty, so the deploy shows `FATAL: APP_KEY is not set.` and
the blueprint goes to **Failed sync**. Meanwhile the service you actually use keeps
deploying on its own branch and looks fine, which makes the whole thing hard to read.

To recover: fill the `sync: false` variables in on the new service under
Settings → Environment and re-run **Manual sync**, then delete the orphans. Check
Settings → Custom Domains on each service *before* deleting — deleting a service releases
its domain, and moving it means repointing the DNS CNAME at the surviving service.

Do **not** try to fix this by editing `name:` in `render.yaml` to match the real service.
Render binds the blueprint to the service it created; a changed name reads as a new service
and creates yet another one.

Saving an environment variable on Render triggers a redeploy on its own — no code push needed.

## Collaboration Notes

If you are sharing this project with another developer, decide whether you want to share the live backend services or keep them separate.

### Shared Supabase Project

Use the same Supabase project if you want both collaborators to see the same data and schema. In that setup:

- Invite your collaborator to the same Supabase project, or share the same `DATABASE_URL` privately.
- Keep the database connection string consistent across both `.env` files.
- Treat the Supabase project as the single source of truth for data.

### Shared AI Provider

If both collaborators use the same OpenRouter API key, they will share the same AI quota, usage, and billing.

- Share the same `OPENROUTER_API_KEY` only if you want one common AI account for the project.
- If you want separate usage and billing, each collaborator should use their own OpenRouter account and API key.
- Keep `AI_PROVIDER` and `AI_MODEL` aligned if you want identical AI behavior between environments.

### Security Reminder

Do not commit `.env` or share credentials in public channels. The file contains database and AI secrets that should stay private.

## Notifications (Appointment Reminders)

The app sends a day-before email + SMS reminder to students for approved appointments (see `app/Notifications/AppointmentReminderNotification.php`, scheduled daily in `routes/console.php`).

**Current status:**

- **Email — live.** `MAIL_MAILER=resend` on Render, verified end to end. Locally the default stays `log`, writing to `storage/logs/laravel.log`.
- **SMS — blocked on Semaphore, not on code.** `App\Services\Sms\SemaphoreSmsProvider` is implemented and wired up, but Semaphore refuses to deliver anything until a **sender name is applied for and approved** on the account. There is no usable default and `SEMAPHORE` is not one: with none approved the gateway answers `No active sender name found`, and with an unapproved one supplied, `The senderName supplied is not valid`. Until that approval lands, leave `SMS_PROVIDER=log`.

Two Semaphore behaviours worth knowing before debugging a failure:

- It answers **HTTP 200 for errors** as well as successes, so the status code alone proves nothing — `SemaphoreSmsProvider` parses the body to tell them apart.
- It **rate-limits per source IP**, not per key, and stays tripped for minutes. Roughly four requests in quick succession is enough. Never poll it on a per-request path; the credit-balance lookup on the staff Notification Test page is cached for this reason.

Relevant `.env` variables:

```env
SMS_PROVIDER=log
SMS_API_KEY=
# Blank until a sender name is approved; then set it to the approved name.
SMS_SENDER_ID=
```

Staff can send a sample of any patient notification to a chosen address or number from
**Notification Test** in the clinic staff portal, or with
`php artisan notifications:test --to="you@example.com,09171234567" --only=account-created`.
Both render against an unsaved in-memory patient, so neither writes clinic data.

The daily reminder job requires the Laravel scheduler (`php artisan schedule:run`) to be running via cron/supervisor in production. Since Render's free plan has no Cron Job service, a GitHub Actions workflow (`.github/workflows/scheduler.yml`) pings `GET /internal/run-scheduled-tasks` every 10 minutes to trigger it — see `CRON_SECRET` below.

## Database Setup

### 1. Run Migrations

Initialize the database schema:

```bash
php artisan migrate
```

### 2. (Optional) Seed the Database

If you want sample data:

```bash
php artisan db:seed
```

## Development

### Running the Development Server

Use the combined dev command (runs Laravel server, queue listener, logs, and Vite):

```bash
composer run dev
```

This starts:
- **Laravel Server**: http://localhost:8000
- **Queue Listener**: Background job processing
- **Pail Logs**: Real-time log streaming
- **Vite Dev Server**: Frontend asset compilation with hot reload

### Individual Commands

If you prefer to run components separately:

```bash
# In separate terminals:

# Terminal 1 - Laravel Server
php artisan serve

# Terminal 2 - Vite (Frontend assets with hot reload)
npm run dev

# Terminal 3 - Queue (if using queued jobs)
php artisan queue:listen --tries=1 --timeout=0

# Terminal 4 - Logs
php artisan pail --timeout=0
```

### Building Frontend Assets

For production builds:

```bash
npm run build
```

For development with linting:

```bash
npm run lint
```

## Testing

### Run All Tests

```bash
composer run test
```

### Run Specific Test File

```bash
php artisan test tests/Feature/YourTest.php
```

### Run Tests with Coverage

```bash
php artisan test --coverage
```

Tests are written using **Pest** - see `tests/` directory for examples.

### Run Frontend Tests

```bash
npm test
```

Frontend unit tests use **Vitest** with jsdom (`vitest.config.ts`). Test files sit next to the code they test as `*.test.ts`. ApexCharts is replaced by a small stub in these tests.

## Epidemic Curve Chart (Outbreak Analytics)

The Epidemic curve on the Outbreak Analytics dashboard is an [ApexCharts](https://apexcharts.com) line chart. ApexCharts is used under its Community License (free features only, no pro features); its license and attribution must stay intact.

**One options file defines the look.** `resources/js/Components/Analytics/chartOptions.ts` is the single source of truth for how dashboard line charts look: fonts, colours, the fixed symptom palette, line width, markers, data labels (and when they hide), grid, axes, tooltip, the dashed mean and threshold lines, responsive rules, and the classes around the chart. To change how the chart looks, change that file and nothing else. Do not add inline styles or one-off options in pages.

**One component draws it.** `resources/js/Components/Analytics/EpidemicLineChart.vue` is the only place the chart is rendered. It takes prepared data, builds its options with `buildOptions()`, and emits events. It fetches nothing and computes no cases.

| Prop | Meaning |
| --- | --- |
| `dates` | Dates in the window |
| `series` | `{ symptomKey, label, color, counts }[]`, one count per date |
| `meanLine`, `thresholdLine` | Optional values for the dashed reference lines |
| `isolatedSymptomKey` | Symptom currently shown alone, or null |

Events: `isolate` (symptom key or null) and `point-select` (date and symptom key).

**Adding another chart that looks the same:** import `buildOptions` and the constants from `chartOptions.ts`, pass your data, and render with `vue3-apexcharts` registered locally (`defineAsyncComponent`) so the library only loads where it is used. If the new chart needs a different look, extend `chartOptions.ts` so every chart stays consistent.

**Isolating a symptom**

- Click a line or a legend item to show only that symptom. Click it again, use the Show all button, or press Escape to show all.
- Click a point (marker) to open the records for that day and symptom. Points win over lines, so one click never does both.
- The Y axis rescales to the visible line. The mean and the Outbreak threshold are computed on all cases, so they are hidden while one symptom is shown.
- The state is kept in the address as `?isolate=cough` (the normalized symptom name; `~other` for the grouped Other series). It is kept when other filters or the date window change, and removed if that symptom is not in the new data.
- Series, legend and colours come from the analytics symptom list, not from code. A symptom's colour comes from its key and is the same in the chart, the cluster table and the drill-through. When there are more symptoms than the chart shows well, the least frequent are grouped as Other.

Reference screenshots of the agreed look (desktop, mobile, isolated, empty, 30 days) are in `docs/epidemic-chart/`. Compare against them when changing the chart.

## Project Structure

```
AduMed/
├── app/                          # Application code
│   ├── Http/                     # Controllers, middleware, requests
│   ├── Models/                   # Eloquent models
│   ├── Services/                 # Business logic
│   └── Providers/                # Service providers
├── database/
│   ├── migrations/               # Database schema changes
│   ├── seeders/                  # Database seeding
│   └── factories/                # Model factories for testing
├── resources/
│   ├── js/                       # Vue 3 components & JavaScript
│   ├── css/                      # Tailwind CSS & styling
│   └── views/                    # Blade templates
├── routes/                       # Route definitions
│   ├── web.php                   # Web routes
│   ├── auth.php                  # Authentication routes
│   └── console.php               # Console commands
├── tests/                        # Test files
│   ├── Feature/                  # Feature tests
│   └── Unit/                     # Unit tests
├── config/                       # Configuration files
├── storage/                      # File storage, logs, cache
└── .env.example                  # Example environment file
```

## Key Technologies

- **Backend**: Laravel 13
- **Frontend**: Vue 3 with Inertia.js
- **Database**: PostgreSQL (via Supabase)
- **Styling**: Tailwind CSS
- **Build Tool**: Vite
- **Testing**: Pest
- **AI Integration**: Laravel AI with OpenRouter
- **Type Safety**: TypeScript

## Troubleshooting

### Database Connection Issues

- Verify your `DATABASE_URL` in `.env` is correct
- Check that your Supabase project is active
- Ensure `sslmode=require` is in your connection string
- Test connection: `php artisan tinker` → `DB::connection()->getPdo()`

If the error names host `127.0.0.1`, port `5432`, database `laravel` and user `root`, those are
Laravel's stock defaults from `config/database.php` — it means `DATABASE_URL` is unset or empty,
not that the database is unreachable. On Render, check Settings → Environment (see
[Deploying to Render](#deploying-to-render)); note the `pgsql` connection reads `DATABASE_URL`,
whereas every other connection in that file reads `DB_URL`, so a value entered under `DB_URL` is
silently ignored.

### Frontend Not Updating

After frontend changes:

```bash
php artisan optimize:clear
npm run build
# Refresh browser (Ctrl+Shift+R for hard refresh)
```

### AI API Not Working

- Verify `OPENROUTER_API_KEY` is set correctly in `.env`
- Check that your OpenRouter account has available credits
- Ensure `AI_PROVIDER=openrouter` is set

### Port Already in Use

If port 8000 is in use:

```bash
php artisan serve --port=8001
```

## Contributing

When making changes:

1. Create a feature branch: `git checkout -b feature/your-feature`
2. Commit with clear messages
3. Push to your branch
4. Create a pull request

## Support

For issues or questions, contact the development team or refer to:

- [Laravel Documentation](https://laravel.com/docs)
- [Inertia.js Guide](https://inertiajs.com)
- [Supabase Docs](https://supabase.com/docs)
- [OpenRouter API Docs](https://openrouter.ai/docs)

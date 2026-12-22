# Online QCM & Evaluation Platform

A full-stack multiple-choice quiz and evaluation platform. Teachers create, publish and review quizzes; students take timed attempts, save answers and view results.

## Architecture

- **BackEnd/**: Laravel 12 JSON API, MySQL-compatible schema, Sanctum bearer-token authentication, role middleware, quiz policies, and scheduled attempt/token cleanup.
- **FrontEnd/**: React 19, Vite, Tailwind CSS 4 SPA. It uses Axios with `VITE_API_URL` and stores bearer tokens in browser local storage. Exam answer recovery uses tab-scoped session storage.

## Requirements

- PHP 8.2+, Composer, and MySQL 8+ (SQLite in-memory is used by PHPUnit).
- Node.js 20.19+ or 22.12+, npm.

## Local setup

### Backend

1. `cd BackEnd`, run `composer install`, then copy `.env.example` to `.env`.
2. Generate an application key: `php artisan key:generate`.
3. Configure the `DB_*` settings for a local MySQL database, and set `FRONTEND_URL=http://localhost:5173`. To allow teacher self-registration, set `TEACHER_INVITE_CODE` to a private value; leave it empty to disable it.
4. Run `php artisan migrate`, then `php artisan serve`.
5. In a second backend terminal, run `php artisan schedule:work` to process timed attempt expiry and Sanctum token pruning locally.

### Frontend

1. In `FrontEnd/`, copy `.env.example` to `.env`; set `VITE_API_URL=http://127.0.0.1:8000/api` (Vite embeds this value into the build).
2. Run `npm install` and `npm run dev`.

### Demo data

After configuring the backend database and running migrations:

```sh
cd BackEnd
php artisan db:seed --class=DemoSeeder
```

This creates a teacher (`teacher@qcm.test`) and five students (`student1@qcm.test` through `student5@qcm.test`). The password printed by the seeder is `DemoTeacher123!` for the teacher and `DemoStudent123!` for all students. The seeder is never called by `DatabaseSeeder`, is safe to rerun, and exits without adding data in production. Production requires an explicit `--force` flag.

To create a teacher without enabling public teacher registration:

```sh
php artisan user:make-teacher "Teacher Name" teacher@example.com
```

The password and confirmation are entered through hidden prompts.

## Environment variables

| Variable | App | Purpose |
|---|---|---|
| `APP_KEY` | Backend | Laravel encryption key; generate it locally and use a strong secret in production. |
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | Backend | Runtime environment, debug behavior, and API origin. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Backend | Database connection. PHPUnit overrides these to SQLite `:memory:`. |
| `FRONTEND_URL` | Backend | Single allowed CORS origin for the browser application. |
| `TEACHER_INVITE_CODE` | Backend | Optional invite secret; empty disables teacher self-registration. |
| `SANCTUM_EXPIRATION` | Backend | Personal access token expiry in minutes; defaults to 1440. |
| `VITE_API_URL` | Frontend | API base URL included at build time; use the deployed HTTPS API URL for production. |

Never commit real environment files or secrets. Values beginning with `VITE_` are public in the compiled frontend.

## Tests and checks

```sh
cd BackEnd
php artisan test

cd ../FrontEnd
npm run lint
npm run build
```

`BackEnd/phpunit.xml` sets `APP_ENV=testing`, `DB_CONNECTION=sqlite`, and `DB_DATABASE=:memory:`; the test suite does not target a real database.

## API endpoint and access table

All endpoints use JSON except the streamed CSV export. Every non-authentication endpoint requires a Sanctum bearer token. The teacher and student groups also enforce their role; resource ownership is checked by `QuizPolicy` / `AttemptPolicy` in controllers and form requests.

| Method | Path | Access / authorization |
|---|---|---|
| POST | `/api/register` | Public; 5/minute/IP; teacher role requires configured invite code. |
| POST | `/api/login` | Public; 5/minute/IP. |
| POST | `/api/logout` | Sanctum; revokes current token. |
| GET | `/api/me` | Sanctum. |
| PATCH | `/api/me` | Sanctum; name/email, current password required when email changes. |
| PUT | `/api/me/password` | Sanctum; changes password and revokes other tokens. |
| GET | `/api/teacher/dashboard` | Sanctum + teacher role; aggregate dashboard. |
| GET | `/api/teacher/results-overview` | Sanctum + teacher role; paginated, searchable quiz summary. |
| GET/POST | `/api/classrooms` | Sanctum + teacher role; list/create owned classes. |
| GET/PATCH | `/api/classrooms/{classroom}` | Sanctum + teacher role + owner policy. |
| POST | `/api/classrooms/{classroom}/archive` | Sanctum + teacher role + owner policy; hides access and keeps membership/history. |
| POST | `/api/classrooms/{classroom}/unarchive` | Sanctum + teacher role + owner policy. |
| POST | `/api/classrooms/{classroom}/regenerate-code` | Sanctum + teacher role + owner policy; invalidates previous code. |
| GET | `/api/classrooms/{classroom}/students` | Sanctum + teacher role + owner policy; paginated attempt and average stats. |
| DELETE | `/api/classrooms/{classroom}/students/{student}` | Sanctum + teacher role + owner policy; removes membership only. |
| GET/PUT | `/api/classrooms/{classroom}/quizzes` | Sanctum + teacher role + owner policy; assigned quizzes and sync. |
| POST | `/api/student/classes/join` | Sanctum + student role; 10 requests/minute/user. |
| GET | `/api/student/classes` | Sanctum + student role; active memberships. |
| DELETE | `/api/student/classes/{classroom}` | Sanctum + student role; leave a class. |
| GET | `/api/student/dashboard` | Sanctum + student role; aggregate dashboard. |
| GET | `/api/quizzes` | Sanctum + teacher role; own quizzes. |
| POST | `/api/quizzes` | Sanctum + teacher role + create policy. |
| GET | `/api/quizzes/{quiz}` | Sanctum + teacher role + owner policy. |
| POST | `/api/quizzes/{quiz}/duplicate` | Sanctum + teacher role + owner policy; duplicates as a draft. |
| PUT/PATCH | `/api/quizzes/{quiz}` | Sanctum + teacher role + owner policy. |
| DELETE | `/api/quizzes/{quiz}` | Sanctum + teacher role + owner policy; blocked if attempts exist. |
| POST | `/api/quizzes/{quiz}/publish` | Sanctum + teacher role + owner/update policy. |
| POST | `/api/quizzes/{quiz}/unpublish` | Sanctum + teacher role + owner/update policy. |
| POST | `/api/quizzes/{quiz}/questions` | Sanctum + teacher role + owner policy; blocked after attempts. |
| PUT/PATCH | `/api/questions/{question}` | Sanctum + teacher role + owning quiz policy; blocked after attempts. |
| DELETE | `/api/questions/{question}` | Sanctum + teacher role + owning quiz policy; blocked after attempts. |
| GET | `/api/quizzes/{quiz}/attempts` | Sanctum + teacher role + owner policy; attempts list. |
| GET | `/api/quizzes/{quiz}/attempts/export` | Sanctum + teacher role + owner policy; CSV export. |
| GET | `/api/quizzes/{quiz}/attempts/{attempt}` | Sanctum + teacher role + owner policy; attempt must belong to quiz. |
| GET | `/api/quizzes/{quiz}/stats` | Sanctum + teacher role + owner policy. |
| GET | `/api/student/quizzes` | Sanctum + student role. |
| GET | `/api/student/quizzes/{quiz}` | Sanctum + student role. |
| POST | `/api/student/quizzes/{quiz}/attempts` | Sanctum + student role + attempt create policy. |
| GET | `/api/student/attempts` | Sanctum + student role; own attempts. |
| GET | `/api/student/attempts/{attempt}` | Sanctum + student role + ownership policy. |
| PUT | `/api/student/attempts/{attempt}/answers` | Sanctum + student role + ownership policy; 120/minute/user. |
| POST | `/api/student/attempts/{attempt}/submit` | Sanctum + student role + ownership policy. |
| GET | `/api/student/attempts/{attempt}/result` | Sanctum + student role + ownership/result policy. |

### Phase 1 dashboard response examples

Dashboard endpoints wrap their payload in `data`. Teacher dashboard fields include:

```json
{
  "data": {
    "quizzes": { "total": 3, "published": 2, "draft": 1 },
    "finished_attempts": 8,
    "attempts_last_7_days": 1,
    "distinct_students": 5,
    "average_percentage": 76.25,
    "weekly_trend": [{ "week_start": "2026-12-14", "attempts_count": 2, "average_percentage": 80 }],
    "recent_attempts": [{ "id": 12, "student": { "id": 7, "name": "Demo Student 1" }, "quiz": { "id": 3, "title": "Foundations" }, "percentage": 80, "status": "submitted", "date": "2026-12-18T10:00:00.000000Z" }],
    "needs_attention": { "drafts_without_questions": [], "closing_within_7_days": [] }
  }
}
```

Student dashboard includes `finished_attempts_count`, `average_percentage`, `best_percentage`, `open_quizzes_count`, `in_progress_attempts` (with `remaining_seconds`), `closing_soon`, `recent_results`, and `score_trend`. The results overview returns Laravel pagination keys (`data`, `links`, `meta`); rows contain `id`, `title`, `status`, `attempts_count`, `average_percentage`, `pass_rate`, and `last_attempt_at`. Its `search`, `sort`, `direction`, and `page` query parameters control the listing. Quiz-list filters use `search/status/sort/direction` for teachers and `search/availability` for students. Student quiz items also expose `completed` and `last_attempt_id`.

For a local walkthrough, seed the demo accounts and sign in as the teacher to explore the dashboard, duplicate a quiz, and review results. Then sign in as `student1@qcm.test` to see a live resume card, closing-soon quiz, and completed results. The first demo quiz closes five days after seeding, and an active second attempt is seeded for the first student.

Authenticated API routes are limited to 60 requests/minute per user, except answer saves which have a 120/minute limit. Public login/registration share a 5/minute/IP limit.

Quiz create/update accepts `visibility` (`all_students` or `classes_only`) and optional `classroom_ids`. Class-only quiz list items include `classes: [{id, name}]` for classes the student currently belongs to. An active attempt stays visible and resumable after removal; subsequent starts require active class membership. The join response is `{"data":{"id":12,"name":"Biology 101","joined":true}}`; invalid and archived codes return the same 404 message. A teacher class item has `id`, `name`, `description`, `join_code`, `archived_at`, `students_count`, and `quizzes_count`. Assigned quiz items include `attempts_count`, `class_average`, and `assigned_at`.

Classroom foreign keys use `RESTRICT` from teacher to class, so deleting a teacher cannot erase owned classes implicitly. Membership and quiz assignment pivots cascade when their classroom is deleted; student deletion cascades membership rows, and quiz deletion cascades assignment rows. Archiving never deletes membership, assignments, attempts, or results.

## Production checklist (deployment is not included here)

- Set `APP_ENV=production`, `APP_DEBUG=false`, a correct `APP_URL`, and HTTPS for both frontend and API.
- Generate and protect a strong `APP_KEY`; keep `TEACHER_INVITE_CODE` private or blank.
- Configure CORS with only the exact HTTPS `FRONTEND_URL` origin.
- Use MySQL and a database account with only the privileges the app needs; never point a deployment setup at a developer database.
- Back up the database and test restore procedures. Configure log rotation and storage permissions.
- Run `php artisan migrate --force`, `php artisan config:cache`, and `php artisan route:cache` as part of the reviewed release process.
- Ensure Laravel can write to `storage/` and `bootstrap/cache/`; serve the frontend build from a web server and set the production `VITE_API_URL` before `npm run build`.
- Run Laravel's scheduler every minute: `* * * * * cd /path/to/BackEnd && php artisan schedule:run >> /dev/null 2>&1`. Locally, use `php artisan schedule:work`.

### SPA route fallback examples

Nginx site root should point to `FrontEnd/dist`:

```nginx
location / {
    try_files $uri $uri/ /index.html;
}
```

For Apache, place this `.htaccess` in the built frontend directory (with `mod_rewrite` enabled):

```apache
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteBase /
  RewriteRule ^index\.html$ - [L]
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteCond %{REQUEST_FILENAME} !-d
  RewriteRule . /index.html [L]
</IfModule>
```


# QCM Studio frontend

React + Vite frontend for the Laravel QCM API. The teacher workspace includes authentication, quiz and question management, publishing controls, and a role-protected student placeholder.

## Run locally

1. In `BackEnd/.env`, set `FRONTEND_URL=http://localhost:5173` for API CORS.
2. Start Laravel from `BackEnd` with `php artisan serve`.
3. Copy `.env.example` to `.env` in this directory and keep `VITE_API_URL=http://127.0.0.1:8000/api` (or change it to the API origin).
4. Run `npm install` and `npm run dev` from `FrontEnd`.

The API uses Sanctum bearer tokens. This client stores the token in browser `localStorage`; see the project notes for the associated XSS trade-off.

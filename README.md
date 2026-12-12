# SeatPass — Community Event Ticketing System

SeatPass gives campus clubs and local community groups one place to publish free events with a fixed seat limit. Attendees claim a digital QR ticket or join an automatic FIFO waitlist when an event fills up, and organisers check guests in at the door without spreadsheets or paper lists.

## Live Interactive Demo (GitHub Pages)
Because GitHub Pages hosts static files (HTML/CSS/JS) rather than PHP/MySQL, the `docs/` folder provides a browser-based interactive simulation of the complete SeatPass UI (`localStorage`-backed, with a 1-click role switcher, QR codes, waitlist promotion, live check-in, dashboard, and CSV export).

To enable it on GitHub:
1. Open your repository **Settings** → **Pages**.
2. Under **Build and deployment**, set **Source** to **Deploy from a branch**.
3. Select branch **`main`** and folder **`/docs`**, then click **Save**.
4. Your demo will be live at `https://<your-username>.github.io/<your-repo>/`.

## Tech Stack
- **Frontend:** HTML5, CSS3, Bootstrap 5, Vanilla JS (`fetch`)
- **Backend:** PHP 8+ (OOP, PDO prepared statements, `password_hash()` / `password_verify()`, CSRF & session security)
- **Database:** MySQL / MariaDB (`users`, `events`, `tickets`, `checkins`)

## Entity-Relationship Diagram

```mermaid
erDiagram
    users ||--o{ events : "organises"
    users ||--o{ tickets : "registers"
    events ||--o{ tickets : "issues"
    tickets ||--o| checkins : "checked_in_once"
    users ||--o{ checkins : "checks_in"

    users {
        int id PK
        string name
        string email UK
        string password_hash
        enum role "attendee | organiser | admin"
        datetime created_at
    }

    events {
        int id PK
        int organiser_id FK
        string title
        string category
        string venue
        date event_date
        time event_time
        int seat_limit
        text description
        string banner_path
        enum status "open | closed"
    }

    tickets {
        int id PK
        int event_id FK
        int user_id FK
        string ticket_code UK
        enum status "confirmed | waitlisted | cancelled"
        datetime created_at
        datetime confirmed_at
    }

    checkins {
        int id PK
        int ticket_id FK,UK
        int checked_in_by FK
        datetime checked_in_at
    }
```

## Local Setup (XAMPP / Laragon)

1. Copy `config/database.example.php` to `config/database.php` and update your MySQL credentials if needed.
2. Create the database and import the schema and sample seed data:
   ```sql
   SOURCE database/schema.sql;
   SOURCE database/seed.sql;
   ```
   *(Or import both files in phpMyAdmin.)*
3. Point your Apache virtual host to `public/` (or run PHP's built-in server from the project root):
   ```bash
   php -S localhost:8000 -t public public/router.php
   ```
4. Open `http://localhost:8000` (or `http://localhost/seatpass/public/` in XAMPP).

## Seed Test Accounts
All seed accounts use the password **`Password123!`**:
- **Admin:** `admin@seatpass.local`
- **Organiser:** `organiser@seatpass.local`
- **Attendee:** `attendee@seatpass.local`

## Build Phases
- **Phase 1 (Complete):** Repo & Git workflow, ER schema & seed SQL, PDO Database layer, Session/CSRF/Validator helpers, Signup/Login/Logout/Profile, Role middleware, custom 404.
- **Phase 2 (Complete):** Manage Events CRUD, 2 MB JPG/PNG banner uploads, Home & Events search/filter/pagination (10 per page), Event Details.
- **Phase 3 (Complete):** Transactional seat-limit registration, My Tickets QR code view, live `fetch()` cancellation & FIFO waitlist promotion.
- **Phase 4 (Complete):** Live `fetch()` door Check-In (one-time enforcement), Admin/Organiser Dashboard stats, CSV roster export.

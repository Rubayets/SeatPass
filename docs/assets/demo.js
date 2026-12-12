(() => {
    const STORAGE_KEY = 'seatpass_demo_state_v1';
    const EVENTS_PER_PAGE = 10;
    const MAX_BANNER_BYTES = 2 * 1024 * 1024;
    const CATEGORIES = ['Workshop', 'Tech Talk', 'Club Meetup', 'Hackathon', 'Cultural', 'Sports', 'Other'];

    let state = null;
    let flashMessage = null;
    const eventFilters = { q: '', category: '', availability: '', page: 1 };
    let checkinEventId = null;
    let checkinSearch = '';
    let editingEventId = null;

    const esc = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const pad2 = (n) => String(n).padStart(2, '0');

    const futureDate = (daysAhead) => {
        const d = new Date();
        d.setDate(d.getDate() + daysAhead);
        return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
    };

    const nowTimestamp = () => {
        const d = new Date();
        return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())} ${pad2(d.getHours())}:${pad2(d.getMinutes())}:${pad2(d.getSeconds())}`;
    };

    const formatDateLabel = (isoDate) => {
        const parts = String(isoDate).split('-').map(Number);
        if (parts.length !== 3) return isoDate;
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    };

    const formatTimeLabel = (timeStr) => {
        const [hRaw, mRaw] = String(timeStr).split(':').map(Number);
        const h = Number.isFinite(hRaw) ? hRaw : 0;
        const m = Number.isFinite(mRaw) ? mRaw : 0;
        const suffix = h >= 12 ? 'PM' : 'AM';
        const hour12 = h % 12 === 0 ? 12 : h % 12;
        return `${hour12}:${pad2(m)} ${suffix}`;
    };

    const makeBannerSvg = (label, colorA, colorB) => {
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="800" height="360" viewBox="0 0 800 360">
            <defs><linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="${colorA}"/><stop offset="100%" stop-color="${colorB}"/>
            </linearGradient></defs>
            <rect width="800" height="360" fill="url(#g)"/>
            <circle cx="710" cy="70" r="90" fill="rgba(255,255,255,0.12)"/>
            <circle cx="110" cy="300" r="120" fill="rgba(255,255,255,0.08)"/>
            <text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="Segoe UI, Arial, sans-serif" font-size="36" font-weight="700">${esc(label)}</text>
        </svg>`;
        return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg);
    };

    const createSeedState = () => {
        const users = [
            { id: 1, name: 'SeatPass Admin', email: 'admin@seatpass.local', password: 'Password123!', role: 'admin' },
            { id: 2, name: 'Campus Club Organiser', email: 'organiser@seatpass.local', password: 'Password123!', role: 'organiser' },
            { id: 3, name: 'Alex Attendee', email: 'attendee@seatpass.local', password: 'Password123!', role: 'attendee' },
            { id: 4, name: 'Maya Patel', email: 'maya@seatpass.local', password: 'Password123!', role: 'attendee' },
        ];

        const events = [
            {
                id: 1,
                organiser_id: 2,
                title: 'Intro to Web Security Workshop',
                category: 'Workshop',
                venue: 'Engineering Hall 204',
                event_date: futureDate(5),
                event_time: '15:00:00',
                seat_limit: 1,
                description: 'Hands-on session covering SQL injection defense, CSRF tokens, and secure password hashing in PHP. Includes a 1-seat waitlist demo ready to test!',
                banner_path: makeBannerSvg('Web Security Workshop', '#0d6efd', '#084298'),
                status: 'open',
            },
            {
                id: 2,
                organiser_id: 2,
                title: 'Campus Winter Hackathon Kickoff',
                category: 'Hackathon',
                venue: 'Main Innovation Hub',
                event_date: futureDate(8),
                event_time: '10:00:00',
                seat_limit: 120,
                description: 'Team formation, challenge briefing, and lightning talks for this semester\'s community hackathon.',
                banner_path: makeBannerSvg('Winter Hackathon', '#6610f2', '#0d6efd'),
                status: 'open',
            },
            {
                id: 3,
                organiser_id: 2,
                title: 'Open Source Coffee Meetup',
                category: 'Club Meetup',
                venue: 'Student Union Lounge',
                event_date: futureDate(10),
                event_time: '17:30:00',
                seat_limit: 25,
                description: 'Casual evening meetup for students and local developers to demo side projects and share ideas.',
                banner_path: makeBannerSvg('Open Source Meetup', '#198754', '#0d6efd'),
                status: 'open',
            },
            { id: 4, organiser_id: 2, title: 'Modern CSS & Bootstrap 5 Clinic', category: 'Workshop', venue: 'Design Lab 102', event_date: futureDate(12), event_time: '14:00:00', seat_limit: 35, description: 'Build responsive mobile-first layouts cleanly with Bootstrap 5 grid utilities.', banner_path: '', status: 'open' },
            { id: 5, organiser_id: 2, title: 'AI Study Group: RAG Basics', category: 'Tech Talk', venue: 'Auditorium B', event_date: futureDate(14), event_time: '16:00:00', seat_limit: 60, description: 'Practical walk-through of embeddings, retrieval, and evaluation.', banner_path: '', status: 'open' },
            { id: 6, organiser_id: 2, title: 'Acoustic Open Mic Night', category: 'Cultural', venue: 'Campus Amphitheater', event_date: futureDate(16), event_time: '19:00:00', seat_limit: 80, description: 'Student musicians and spoken-word performers take the stage.', banner_path: '', status: 'open' },
            { id: 7, organiser_id: 2, title: 'Intramural 5v5 Futsal Qualifier', category: 'Sports', venue: 'Sports Complex Court 1', event_date: futureDate(18), event_time: '16:30:00', seat_limit: 40, description: 'Club qualifier matches and supporter seating.', banner_path: '', status: 'open' },
            { id: 8, organiser_id: 2, title: 'Git & Collaborative Workflows 101', category: 'Workshop', venue: 'CS Building Room 301', event_date: futureDate(20), event_time: '13:00:00', seat_limit: 30, description: 'Learn branching, pull requests, and clean merge workflows.', banner_path: '', status: 'open' },
            { id: 9, organiser_id: 2, title: 'Local Founders Fireside Chat', category: 'Tech Talk', venue: 'Business Center 110', event_date: futureDate(22), event_time: '18:00:00', seat_limit: 75, description: 'Q&A with alumni founders on building early community products.', banner_path: '', status: 'open' },
            { id: 10, organiser_id: 2, title: 'Board Games & Pizza Social', category: 'Club Meetup', venue: 'Commons Room', event_date: futureDate(24), event_time: '18:30:00', seat_limit: 45, description: 'Strategy games, casual mingling, and club announcements.', banner_path: '', status: 'open' },
            { id: 11, organiser_id: 2, title: 'Database Indexing & Transactions Deep Dive', category: 'Workshop', venue: 'Engineering Hall 108', event_date: futureDate(27), event_time: '15:00:00', seat_limit: 30, description: 'Understand InnoDB row locking and preventing race conditions.', banner_path: '', status: 'open' },
            { id: 12, organiser_id: 1, title: 'Community Volunteer Orientation', category: 'Other', venue: 'Town Hall Annex', event_date: futureDate(30), event_time: '11:00:00', seat_limit: 50, description: 'Welcome session for event volunteers and door check-in coordinators.', banner_path: '', status: 'open' },
        ];

        const tickets = [
            { id: 1, event_id: 1, user_id: 3, ticket_code: 'SP-SEC1001', status: 'confirmed', created_at: '2026-12-10 09:00:00', confirmed_at: '2026-12-10 09:00:00', cancelled_at: null },
            { id: 2, event_id: 1, user_id: 4, ticket_code: null, status: 'waitlisted', created_at: '2026-12-10 09:05:00', confirmed_at: null, cancelled_at: null },
            { id: 3, event_id: 2, user_id: 4, ticket_code: 'SP-HACK201', status: 'confirmed', created_at: '2026-12-10 10:00:00', confirmed_at: '2026-12-10 10:00:00', cancelled_at: null },
            { id: 4, event_id: 3, user_id: 3, ticket_code: 'SP-COFF301', status: 'confirmed', created_at: '2026-12-10 11:00:00', confirmed_at: '2026-12-10 11:00:00', cancelled_at: null },
        ];

        const checkins = [
            { id: 1, ticket_id: 4, checked_in_by: 2, checked_in_at: '2026-12-11 17:35:00' },
        ];

        return {
            currentUserId: 3,
            nextIds: { user: 5, event: 13, ticket: 5, checkin: 2 },
            users,
            events,
            tickets,
            checkins,
        };
    };

    const loadState = () => {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && Array.isArray(parsed.users) && Array.isArray(parsed.events)) {
                    return parsed;
                }
            }
        } catch (_) {
            // Fall back to fresh seed state
        }
        const seed = createSeedState();
        localStorage.setItem(STORAGE_KEY, JSON.stringify(seed));
        return seed;
    };

    const saveState = () => {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
    };

    const currentUser = () => state.users.find((u) => u.id === state.currentUserId) || null;

    const setFlash = (type, message) => {
        flashMessage = { type, message };
    };

    const renderFlash = () => {
        const el = document.getElementById('flash-area');
        if (!el) return;
        if (!flashMessage) {
            el.innerHTML = '';
            return;
        }
        const type = ['success', 'danger', 'warning', 'info'].includes(flashMessage.type) ? flashMessage.type : 'info';
        el.innerHTML = `
            <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                ${esc(flashMessage.message)}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;
        flashMessage = null;
    };

    const getEventStats = (eventId) => {
        const confirmed = state.tickets.filter((t) => t.event_id === eventId && t.status === 'confirmed').length;
        const waitlisted = state.tickets.filter((t) => t.event_id === eventId && t.status === 'waitlisted').length;
        const confirmedIds = new Set(state.tickets.filter((t) => t.event_id === eventId && t.status === 'confirmed').map((t) => t.id));
        const checkedIn = state.checkins.filter((c) => confirmedIds.has(c.ticket_id)).length;
        return { confirmed, waitlisted, checkedIn };
    };

    const generateTicketCode = () => {
        const existing = new Set(state.tickets.map((t) => t.ticket_code).filter(Boolean));
        let code = '';
        do {
            code = 'SP-' + Math.random().toString(16).slice(2, 10).toUpperCase().padEnd(8, '0');
        } while (existing.has(code));
        return code;
    };

    const canManageEvent = (ev, user) => {
        if (!user) return false;
        if (user.role === 'admin') return true;
        return user.role === 'organiser' && ev.organiser_id === user.id;
    };

    const isBeforeStart = (ev) => {
        const start = new Date(`${ev.event_date}T${ev.event_time}`);
        return start.getTime() > Date.now();
    };

    const getRoute = () => {
        const hash = window.location.hash || '#/home';
        const cleaned = hash.startsWith('#') ? hash.slice(1) : hash;
        const [pathPart, queryPart] = cleaned.split('?');
        const path = pathPart || '/home';
        const params = new URLSearchParams(queryPart || '');
        return { path, params };
    };

    const navigate = (hashPath) => {
        if (window.location.hash === `#${hashPath}`) {
            render();
        } else {
            window.location.hash = `#${hashPath}`;
        }
    };

    const renderNavAndSwitcher = (activePath) => {
        const user = currentUser();
        const isStaff = user && (user.role === 'organiser' || user.role === 'admin');

        const switcher = document.getElementById('demo-role-switcher');
        if (switcher) {
            switcher.innerHTML = `<option value="0" ${!user ? 'selected' : ''}>Visitor (Logged Out)</option>` +
                state.users.map((u) => `<option value="${u.id}" ${user && user.id === u.id ? 'selected' : ''}>${esc(u.name)} (${esc(u.role)})</option>`).join('');
        }

        const navLeft = document.getElementById('nav-left');
        const navRight = document.getElementById('nav-right');
        if (!navLeft || !navRight) return;

        let leftHtml = `
            <li class="nav-item"><a class="nav-link ${activePath === '/home' ? 'active' : ''}" href="#/home">Home</a></li>
            <li class="nav-item"><a class="nav-link ${activePath === '/events' || activePath === '/event' ? 'active' : ''}" href="#/events">Events</a></li>
        `;
        if (user) {
            leftHtml += `<li class="nav-item"><a class="nav-link ${activePath === '/my-tickets' ? 'active' : ''}" href="#/my-tickets">My Tickets</a></li>`;
        }
        if (isStaff) {
            leftHtml += `
                <li class="nav-item"><a class="nav-link ${activePath === '/manage-events' ? 'active' : ''}" href="#/manage-events">Manage Events</a></li>
                <li class="nav-item"><a class="nav-link ${activePath === '/check-in' ? 'active' : ''}" href="#/check-in">Check-In</a></li>
                <li class="nav-item"><a class="nav-link ${activePath === '/dashboard' ? 'active' : ''}" href="#/dashboard">Dashboard</a></li>
            `;
        }
        navLeft.innerHTML = leftHtml;

        if (user) {
            navRight.innerHTML = `
                <li class="nav-item">
                    <a class="nav-link ${activePath === '/profile' ? 'active' : ''}" href="#/profile">
                        ${esc(user.name)} <span class="badge text-bg-secondary ms-1 text-capitalize">${esc(user.role)}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <button type="button" id="demo-logout-btn" class="btn btn-outline-light btn-sm">Log out</button>
                </li>
            `;
        } else {
            navRight.innerHTML = `
                <li class="nav-item"><a class="nav-link ${activePath === '/login' ? 'active' : ''}" href="#/login">Log in</a></li>
                <li class="nav-item"><a class="btn btn-primary btn-sm" href="#/signup">Sign up</a></li>
            `;
        }
    };

    const renderEventCard = (ev) => {
        const stats = getEventStats(ev.id);
        const remaining = Math.max(0, ev.seat_limit - stats.confirmed);
        const bannerHtml = ev.banner_path
            ? `<img src="${esc(ev.banner_path)}" alt="${esc(ev.title)} banner" class="event-banner-thumb">`
            : `<div class="event-banner-placeholder d-flex align-items-center justify-content-center text-white fw-semibold"><span>${esc(ev.category)}</span></div>`;

        const seatBadge = remaining > 0
            ? `<span class="badge text-bg-success-subtle text-success-emphasis">${remaining} / ${ev.seat_limit} seats left</span>`
            : `<span class="badge text-bg-warning-subtle text-warning-emphasis">Full &bull; Waitlist Open</span>`;

        return `
            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm overflow-hidden">
                    ${bannerHtml}
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge text-bg-primary-subtle text-primary-emphasis">${esc(ev.category)}</span>
                            ${seatBadge}
                        </div>
                        <h3 class="h5 fw-bold mb-2">${esc(ev.title)}</h3>
                        <p class="text-muted small mb-1"><strong>When:</strong> ${esc(formatDateLabel(ev.event_date))} at ${esc(formatTimeLabel(ev.event_time))}</p>
                        <p class="text-muted small mb-3"><strong>Venue:</strong> ${esc(ev.venue)}</p>
                        <div class="mt-auto">
                            <a href="#/event?id=${ev.id}" class="btn btn-outline-primary w-100 btn-sm">View Details</a>
                        </div>
                    </div>
                </div>
            </div>
        `;
    };

    const renderHome = () => {
        const user = currentUser();
        const isStaff = user && (user.role === 'organiser' || user.role === 'admin');
        const upcoming = state.events
            .filter((e) => e.status === 'open' && isBeforeStart(e))
            .sort((a, b) => `${a.event_date} ${a.event_time}`.localeCompare(`${b.event_date} ${b.event_time}`))
            .slice(0, 3);

        let ctaHtml = `<a href="#/events" class="btn btn-light text-primary fw-semibold">Browse Events</a>`;
        if (!user) {
            ctaHtml += ` <a href="#/signup" class="btn btn-outline-light">Create Account</a>`;
        } else if (isStaff) {
            ctaHtml += ` <a href="#/manage-events" class="btn btn-outline-light">Manage Events</a>`;
        } else {
            ctaHtml += ` <a href="#/my-tickets" class="btn btn-outline-light">My Tickets</a>`;
        }

        return `
            <section class="hero-card p-4 p-md-5 mb-4 shadow-sm">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8">
                        <span class="badge text-bg-light text-primary mb-2">Community Event Ticketing</span>
                        <h1 class="display-6 fw-bold mb-3">Free campus &amp; community events, zero door-list chaos.</h1>
                        <p class="lead mb-4 opacity-90">Publish events with fixed seat limits, issue digital QR tickets, automate waitlist promotions, and check guests in live at the door.</p>
                        <div class="d-flex flex-wrap gap-2">${ctaHtml}</div>
                    </div>
                    <div class="col-lg-4">
                        <div class="bg-white text-dark rounded-4 p-4 shadow-sm">
                            <h2 class="h6 text-uppercase text-muted fw-bold mb-3">How SeatPass Works</h2>
                            <div class="d-flex align-items-start gap-3 mb-3">
                                <span class="step-pill">1</span>
                                <div><strong>Publish</strong><br><small class="text-muted">Organisers set venue, schedule, and exact seat limits.</small></div>
                            </div>
                            <div class="d-flex align-items-start gap-3 mb-3">
                                <span class="step-pill">2</span>
                                <div><strong>Claim or Waitlist</strong><br><small class="text-muted">Attendees get a QR ticket or automatic FIFO waitlist spot.</small></div>
                            </div>
                            <div class="d-flex align-items-start gap-3">
                                <span class="step-pill">3</span>
                                <div><strong>Live Check-In</strong><br><small class="text-muted">Door staff verify and check in attendees without page reloads.</small></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            ${upcoming.length ? `
                <section class="mb-5">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h4 fw-bold mb-0">Upcoming Public Events</h2>
                        <a href="#/events" class="btn btn-outline-primary btn-sm">View All Events</a>
                    </div>
                    <div class="row g-4">${upcoming.map(renderEventCard).join('')}</div>
                </section>
            ` : ''}
            <section class="row g-3">
                <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><h3 class="h5 fw-semibold">Visitors</h3><p class="text-muted mb-0">Browse upcoming community events, view remaining seat counts, venue info, and event banners.</p></div></div></div>
                <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><h3 class="h5 fw-semibold">Attendees</h3><p class="text-muted mb-0">Sign up once, manage your profile, view QR tickets or waitlist status, and cancel registrations anytime.</p></div></div></div>
                <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><h3 class="h5 fw-semibold">Organisers &amp; Admins</h3><p class="text-muted mb-0">Create and close events, check guests in live, export CSV rosters, and track platform totals.</p></div></div></div>
            </section>
        `;
    };

    const renderEvents = () => {
        const allCategories = Array.from(new Set([...CATEGORIES, ...state.events.map((e) => e.category)])).sort();
        const filtered = state.events.filter((e) => {
            if (e.status !== 'open' || !isBeforeStart(e)) return false;
            if (eventFilters.q && !e.title.toLowerCase().includes(eventFilters.q.toLowerCase())) return false;
            if (eventFilters.category && e.category !== eventFilters.category) return false;
            const stats = getEventStats(e.id);
            if (eventFilters.availability === 'available' && stats.confirmed >= e.seat_limit) return false;
            if (eventFilters.availability === 'waitlist' && stats.confirmed < e.seat_limit) return false;
            return true;
        }).sort((a, b) => `${a.event_date} ${a.event_time}`.localeCompare(`${b.event_date} ${b.event_time}`));

        const totalPages = Math.max(1, Math.ceil(filtered.length / EVENTS_PER_PAGE));
        eventFilters.page = Math.min(Math.max(1, eventFilters.page), totalPages);
        const start = (eventFilters.page - 1) * EVENTS_PER_PAGE;
        const pageItems = filtered.slice(start, start + EVENTS_PER_PAGE);

        const paginationHtml = totalPages > 1 ? `
            <nav aria-label="Events pagination">
                <ul class="pagination justify-content-center">
                    <li class="page-item ${eventFilters.page <= 1 ? 'disabled' : ''}">
                        <button class="page-link js-events-page" data-page="${Math.max(1, eventFilters.page - 1)}">Previous</button>
                    </li>
                    ${Array.from({ length: totalPages }, (_, i) => i + 1).map((p) => `
                        <li class="page-item ${p === eventFilters.page ? 'active' : ''}">
                            <button class="page-link js-events-page" data-page="${p}">${p}</button>
                        </li>
                    `).join('')}
                    <li class="page-item ${eventFilters.page >= totalPages ? 'disabled' : ''}">
                        <button class="page-link js-events-page" data-page="${Math.min(totalPages, eventFilters.page + 1)}">Next</button>
                    </li>
                </ul>
            </nav>
        ` : '';

        return `
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
                <div>
                    <h1 class="h3 fw-bold mb-1">Upcoming Events</h1>
                    <p class="text-muted mb-0">Find campus and community events, check remaining seats, or join a waitlist.</p>
                </div>
                <span class="text-muted small">${filtered.length} upcoming event(s)</span>
            </div>

            <form id="events-filter-form" class="card border-0 shadow-sm p-3 mb-4">
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label for="filter-q" class="form-label small text-muted mb-1">Search by Title</label>
                        <input type="text" id="filter-q" class="form-control" value="${esc(eventFilters.q)}" placeholder="e.g. Web Workshop, Hackathon...">
                    </div>
                    <div class="col-md-3">
                        <label for="filter-cat" class="form-label small text-muted mb-1">Category</label>
                        <select id="filter-cat" class="form-select">
                            <option value="">All Categories</option>
                            ${allCategories.map((c) => `<option value="${esc(c)}" ${eventFilters.category === c ? 'selected' : ''}>${esc(c)}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="filter-avail" class="form-label small text-muted mb-1">Availability</label>
                        <select id="filter-avail" class="form-select">
                            <option value="">Any</option>
                            <option value="available" ${eventFilters.availability === 'available' ? 'selected' : ''}>Seats Available</option>
                            <option value="waitlist" ${eventFilters.availability === 'waitlist' ? 'selected' : ''}>Waitlist Only</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        ${(eventFilters.q || eventFilters.category || eventFilters.availability) ? `<button type="button" id="events-reset-btn" class="btn btn-outline-secondary">Reset</button>` : ''}
                    </div>
                </div>
            </form>

            ${pageItems.length === 0
                ? `<div class="card border-0 shadow-sm p-5 text-center"><h2 class="h5 fw-semibold mb-2">No matching upcoming events</h2><p class="text-muted mb-0">Try clearing your search or checking back later.</p></div>`
                : `<div class="row g-4 mb-4">${pageItems.map(renderEventCard).join('')}</div>${paginationHtml}`
            }
        `;
    };

    const renderErrorPage = (code, title, message) => `
        <div class="row justify-content-center py-5">
            <div class="col-md-7 col-lg-6 text-center">
                <div class="card shadow-sm border-0 p-4 p-md-5">
                    <p class="display-4 fw-bold text-primary mb-2">${code}</p>
                    <h1 class="h3 fw-semibold mb-3">${esc(title)}</h1>
                    <p class="text-muted mb-4">${esc(message)}</p>
                    <div><a href="#/home" class="btn btn-primary">Back to Home</a></div>
                </div>
            </div>
        </div>
    `;

    const renderEventDetails = (eventId) => {
        const ev = state.events.find((e) => e.id === eventId);
        if (!ev) return renderErrorPage(404, 'Event Not Found', 'The requested event does not exist.');

        const organiser = state.users.find((u) => u.id === ev.organiser_id);
        const stats = getEventStats(ev.id);
        const remaining = Math.max(0, ev.seat_limit - stats.confirmed);
        const user = currentUser();
        const activeTicket = user
            ? state.tickets.find((t) => t.event_id === ev.id && t.user_id === user.id && (t.status === 'confirmed' || t.status === 'waitlisted'))
            : null;

        let actionBox = '';
        if (activeTicket) {
            actionBox = activeTicket.status === 'confirmed'
                ? `<div class="alert alert-success mb-3"><strong>Seat Confirmed!</strong><br>Ticket Code: <code>${esc(activeTicket.ticket_code)}</code></div>
                   <a href="#/my-tickets" class="btn btn-outline-primary w-100">View in My Tickets</a>`
                : `<div class="alert alert-warning mb-3"><strong>On Waitlist</strong><br>You will be promoted automatically if a seat opens up.</div>
                   <a href="#/my-tickets" class="btn btn-outline-primary w-100">View in My Tickets</a>`;
        } else if (ev.status !== 'open') {
            actionBox = `<div class="alert alert-secondary mb-0">Registrations are closed for this event.</div>`;
        } else if (!user) {
            actionBox = `<a href="#/login" class="btn btn-primary w-100 mb-2">Log In to Register</a>
                         <a href="#/signup" class="btn btn-outline-primary w-100 btn-sm">Create Account</a>`;
        } else {
            actionBox = `<button type="button" id="register-seat-btn" data-event-id="${ev.id}" class="btn ${remaining > 0 ? 'btn-primary' : 'btn-warning'} w-100 fw-semibold">
                ${remaining > 0 ? 'Register for Seat' : 'Join Waitlist'}
            </button>`;
        }

        const statusBadge = ev.status !== 'open'
            ? `<span class="badge text-bg-secondary">Closed</span>`
            : remaining > 0
                ? `<span class="badge text-bg-success">${remaining} seats remaining</span>`
                : `<span class="badge text-bg-warning text-dark">Full &bull; Waitlist Open (${stats.waitlisted} waiting)</span>`;

        return `
            <div class="mb-3"><a href="#/events" class="text-decoration-none small">&larr; Back to Events</a></div>
            <div class="card border-0 shadow-sm overflow-hidden">
                ${ev.banner_path ? `<img src="${esc(ev.banner_path)}" alt="${esc(ev.title)} banner" class="event-banner-hero">` : ''}
                <div class="card-body p-4 p-md-5">
                    <div class="row g-4">
                        <div class="col-lg-8">
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="badge text-bg-primary-subtle text-primary-emphasis">${esc(ev.category)}</span>
                                ${statusBadge}
                            </div>
                            <h1 class="h2 fw-bold mb-3">${esc(ev.title)}</h1>
                            <p class="text-muted mb-4">Organised by <strong>${esc(organiser ? organiser.name : 'Organiser')}</strong></p>
                            <h2 class="h6 text-uppercase text-muted fw-bold mb-2">About This Event</h2>
                            <p class="mb-0" style="white-space: pre-line;">${esc(ev.description)}</p>
                        </div>
                        <div class="col-lg-4">
                            <div class="bg-light rounded-4 p-4 border">
                                <h2 class="h6 text-uppercase text-muted fw-bold mb-3">Event Info</h2>
                                <p class="mb-2"><strong>Date:</strong><br>${esc(formatDateLabel(ev.event_date))}</p>
                                <p class="mb-2"><strong>Time:</strong><br>${esc(formatTimeLabel(ev.event_time))}</p>
                                <p class="mb-3"><strong>Venue:</strong><br>${esc(ev.venue)}</p>
                                <p class="mb-4">
                                    <strong>Capacity:</strong><br>${stats.confirmed} / ${ev.seat_limit} confirmed
                                    ${stats.waitlisted > 0 ? `<br><small class="text-muted">${stats.waitlisted} on waitlist</small>` : ''}
                                </p>
                                ${actionBox}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    };

    const getWaitlistPosition = (ticket) => {
        const list = state.tickets
            .filter((t) => t.event_id === ticket.event_id && t.status === 'waitlisted')
            .sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id - b.id);
        return list.findIndex((t) => t.id === ticket.id) + 1;
    };

    const renderMyTickets = () => {
        const user = currentUser();
        if (!user) {
            setFlash('warning', 'Please log in to view your tickets.');
            navigate('/login');
            return '';
        }

        const order = { confirmed: 1, waitlisted: 2, cancelled: 3 };
        const myTickets = state.tickets
            .filter((t) => t.user_id === user.id)
            .sort((a, b) => (order[a.status] - order[b.status]) || b.id - a.id);

        if (myTickets.length === 0) {
            return `
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div><h1 class="h3 fw-bold mb-1">My Tickets</h1><p class="text-muted mb-0">View QR tickets, waitlist positions, or cancel registrations.</p></div>
                    <a href="#/events" class="btn btn-outline-primary btn-sm">Browse Events</a>
                </div>
                <div class="card border-0 shadow-sm p-5 text-center">
                    <h2 class="h5 fw-semibold mb-2">No tickets yet</h2>
                    <p class="text-muted mb-3">Explore upcoming community events and claim your first seat.</p>
                    <div><a href="#/events" class="btn btn-primary">Find an Event</a></div>
                </div>
            `;
        }

        const cardsHtml = myTickets.map((t) => {
            const ev = state.events.find((e) => e.id === t.event_id);
            if (!ev) return '';
            const checkin = state.checkins.find((c) => c.ticket_id === t.id);
            const pos = t.status === 'waitlisted' ? getWaitlistPosition(t) : null;
            const canCancel = (t.status === 'confirmed' || t.status === 'waitlisted') && isBeforeStart(ev) && !checkin;
            const badgeClass = t.status === 'confirmed' ? 'text-bg-success' : t.status === 'waitlisted' ? 'text-bg-warning text-dark' : 'text-bg-secondary';
            const badgeText = t.status === 'waitlisted' ? `Waitlisted (#${pos})` : t.status.charAt(0).toUpperCase() + t.status.slice(1);

            return `
                <div class="col-md-6 col-lg-4" data-ticket-card="${t.id}">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <span class="badge text-bg-light text-dark border">${esc(ev.category)}</span>
                                <span class="badge js-status-badge ${badgeClass}">${esc(badgeText)}</span>
                            </div>
                            <h2 class="h5 fw-bold mb-2"><a href="#/event?id=${ev.id}" class="text-decoration-none text-dark">${esc(ev.title)}</a></h2>
                            <p class="small text-muted mb-1"><strong>When:</strong> ${esc(formatDateLabel(ev.event_date))} at ${esc(formatTimeLabel(ev.event_time))}</p>
                            <p class="small text-muted mb-3"><strong>Venue:</strong> ${esc(ev.venue)}</p>

                            ${t.status === 'confirmed' && t.ticket_code ? `
                                <div class="js-qr-box bg-light rounded-3 p-3 text-center mb-3 border">
                                    <div class="qr-code d-inline-block mb-2" data-ticket-code="${esc(t.ticket_code)}"></div>
                                    <div class="fw-bold font-monospace small">${esc(t.ticket_code)}</div>
                                    ${checkin ? `<span class="badge text-bg-info mt-2">Checked In (${esc(checkin.checked_in_at)})</span>` : ''}
                                </div>
                            ` : ''}

                            ${t.status === 'waitlisted' ? `
                                <div class="js-waitlist-box alert alert-warning py-2 px-3 small mb-3">
                                    Position <strong>#${pos}</strong> in waitlist. You will be promoted automatically if a seat opens.
                                </div>
                            ` : ''}

                            <div class="mt-auto">
                                ${canCancel ? `<button type="button" class="btn btn-outline-danger btn-sm w-100 js-cancel-ticket" data-ticket-id="${t.id}">${t.status === 'confirmed' ? 'Cancel Ticket' : 'Leave Waitlist'}</button>` : ''}
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        return `
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
                <div>
                    <h1 class="h3 fw-bold mb-1">My Tickets</h1>
                    <p class="text-muted mb-0">View confirmed QR tickets, check your waitlist queue position, or cancel registrations.</p>
                </div>
                <a href="#/events" class="btn btn-outline-primary btn-sm">Browse Events</a>
            </div>
            <div id="ticket-feedback" class="d-none alert" role="alert"></div>
            <div class="row g-4" id="tickets-list">${cardsHtml}</div>
        `;
    };

    const renderManageEvents = () => {
        const user = currentUser();
        if (!user) {
            setFlash('warning', 'Please log in to continue.');
            navigate('/login');
            return '';
        }
        if (user.role !== 'organiser' && user.role !== 'admin') {
            return renderErrorPage(403, 'Access Denied', 'You do not have permission to access Manage Events.');
        }

        const editing = editingEventId ? state.events.find((e) => e.id === editingEventId) : null;
        if (editing && !canManageEvent(editing, user)) {
            return renderErrorPage(403, 'Access Denied', 'You can only edit events that you own.');
        }

        const managed = state.events
            .filter((e) => user.role === 'admin' || e.organiser_id === user.id)
            .sort((a, b) => b.id - a.id);

        const defaults = editing || {
            title: '',
            category: 'Workshop',
            venue: '',
            event_date: futureDate(7),
            event_time: '14:00:00',
            seat_limit: 50,
            description: '',
            banner_path: '',
        };

        const rowsHtml = managed.map((item) => {
            const stats = getEventStats(item.id);
            const org = state.users.find((u) => u.id === item.organiser_id);
            return `
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            ${item.banner_path ? `<img src="${esc(item.banner_path)}" alt="Banner" class="rounded border flex-shrink-0" style="width:48px;height:36px;object-fit:cover;">` : ''}
                            <div>
                                <a href="#/event?id=${item.id}" class="fw-semibold text-decoration-none">${esc(item.title)}</a>
                                <div class="small text-muted">${esc(item.category)} &bull; ${esc(item.venue)}${user.role === 'admin' && org ? `<br>By ${esc(org.name)}` : ''}</div>
                            </div>
                        </div>
                    </td>
                    <td class="small">${esc(formatDateLabel(item.event_date))}<br><span class="text-muted">${esc(formatTimeLabel(item.event_time))}</span></td>
                    <td class="small">${stats.confirmed} / ${item.seat_limit}${stats.waitlisted > 0 ? `<div class="text-muted">${stats.waitlisted} waitlisted</div>` : ''}</td>
                    <td><span class="badge ${item.status === 'open' ? 'text-bg-success' : 'text-bg-secondary'}">${item.status === 'open' ? 'Open' : 'Closed'}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="#/check-in?event_id=${item.id}" class="btn btn-outline-secondary btn-sm">Check-In</a>
                        <button type="button" class="btn btn-outline-success btn-sm js-export-csv" data-event-id="${item.id}">CSV</button>
                        <button type="button" class="btn btn-outline-primary btn-sm js-edit-event" data-event-id="${item.id}">Edit</button>
                        <button type="button" class="btn ${item.status === 'open' ? 'btn-outline-warning' : 'btn-outline-success'} btn-sm js-toggle-event-status" data-event-id="${item.id}" data-status="${item.status === 'open' ? 'closed' : 'open'}">
                            ${item.status === 'open' ? 'Close' : 'Reopen'}
                        </button>
                    </td>
                </tr>
            `;
        }).join('');

        return `
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-1">Manage Events</h1>
                    <p class="text-muted mb-0">${user.role === 'admin' ? 'Viewing all platform events (Admin).' : 'Create, edit, and close your events.'}</p>
                </div>
                ${editing ? `<button type="button" id="cancel-edit-event" class="btn btn-outline-secondary btn-sm">+ New Event</button>` : ''}
            </div>

            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm"><div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-3">${editing ? 'Edit Event' : 'Publish New Event'}</h2>
                        <div id="manage-event-error" class="d-none alert alert-danger"></div>
                        <form id="manage-event-form" class="needs-validation" novalidate>
                            <div class="mb-3">
                                <label for="ev-title" class="form-label">Event Title</label>
                                <input type="text" id="ev-title" class="form-control" value="${esc(defaults.title)}" minlength="3" maxlength="150" required>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label for="ev-category" class="form-label">Category</label>
                                    <select id="ev-category" class="form-select" required>
                                        ${CATEGORIES.map((c) => `<option value="${esc(c)}" ${defaults.category === c ? 'selected' : ''}>${esc(c)}</option>`).join('')}
                                    </select>
                                </div>
                                <div class="col-sm-6">
                                    <label for="ev-seat-limit" class="form-label">Seat Limit</label>
                                    <input type="number" id="ev-seat-limit" class="form-control" value="${defaults.seat_limit}" min="1" max="100000" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="ev-venue" class="form-label">Venue</label>
                                <input type="text" id="ev-venue" class="form-control" value="${esc(defaults.venue)}" minlength="2" maxlength="150" required>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label for="ev-date" class="form-label">Date</label>
                                    <input type="date" id="ev-date" class="form-control" value="${esc(defaults.event_date)}" required>
                                </div>
                                <div class="col-sm-6">
                                    <label for="ev-time" class="form-label">Start Time</label>
                                    <input type="time" id="ev-time" class="form-control" value="${esc(String(defaults.event_time).slice(0, 5))}" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="ev-description" class="form-label">Short Description</label>
                                <textarea id="ev-description" rows="3" class="form-control" minlength="10" required>${esc(defaults.description)}</textarea>
                            </div>
                            <div class="mb-4">
                                <label for="ev-banner" class="form-label">Event Banner (Optional)</label>
                                <input type="file" id="ev-banner" accept="image/jpeg,image/png" class="form-control">
                                <div class="form-text">JPG or PNG only, max 2 MB.</div>
                                ${editing && editing.banner_path ? `
                                    <div class="mt-2 d-flex align-items-center gap-3">
                                        <img src="${esc(editing.banner_path)}" alt="Current banner" class="rounded border" style="width:72px;height:48px;object-fit:cover;">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="ev-remove-banner">
                                            <label class="form-check-label small" for="ev-remove-banner">Remove current banner</label>
                                        </div>
                                    </div>
                                ` : ''}
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary flex-grow-1">${editing ? 'Save Changes' : 'Publish Event'}</button>
                                ${editing ? `<button type="button" id="cancel-edit-btn-2" class="btn btn-outline-secondary">Cancel</button>` : ''}
                            </div>
                        </form>
                    </div></div>
                </div>
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm"><div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-3">Your Events (${managed.length})</h2>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light"><tr><th>Event</th><th>Schedule</th><th>Seats</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                                <tbody>${rowsHtml || '<tr><td colspan="5" class="text-muted">No events found.</td></tr>'}</tbody>
                            </table>
                        </div>
                    </div></div>
                </div>
            </div>
        `;
    };

    const renderCheckIn = (paramEventId) => {
        const user = currentUser();
        if (!user) {
            setFlash('warning', 'Please log in to continue.');
            navigate('/login');
            return '';
        }
        if (user.role !== 'organiser' && user.role !== 'admin') {
            return renderErrorPage(403, 'Access Denied', 'You do not have permission to access Check-In.');
        }

        const managed = state.events.filter((e) => user.role === 'admin' || e.organiser_id === user.id);
        if (managed.length === 0) {
            return `<div class="card border-0 shadow-sm p-5 text-center"><h2 class="h5 fw-semibold mb-2">No events available</h2><a href="#/manage-events" class="btn btn-primary">Go to Manage Events</a></div>`;
        }

        const chosenId = paramEventId || checkinEventId || managed[0].id;
        const selected = state.events.find((e) => e.id === chosenId);
        if (!selected) return renderErrorPage(404, 'Event Not Found', 'The selected event does not exist.');
        if (!canManageEvent(selected, user)) return renderErrorPage(403, 'Access Denied', 'You can only check in attendees for your own events.');

        checkinEventId = selected.id;
        const stats = getEventStats(selected.id);

        const confirmedRoster = state.tickets
            .filter((t) => t.event_id === selected.id && t.status === 'confirmed')
            .map((t) => {
                const u = state.users.find((x) => x.id === t.user_id);
                const ci = state.checkins.find((c) => c.ticket_id === t.id);
                return { ticket: t, user: u, checkin: ci };
            })
            .filter(({ ticket, user: u }) => {
                if (!checkinSearch) return true;
                const q = checkinSearch.toLowerCase();
                return (u && u.name.toLowerCase().includes(q)) || (ticket.ticket_code && ticket.ticket_code.toLowerCase().includes(q));
            });

        const waitlistRoster = state.tickets
            .filter((t) => t.event_id === selected.id && t.status === 'waitlisted')
            .sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id - b.id)
            .map((t) => ({ ticket: t, user: state.users.find((x) => x.id === t.user_id) }));

        return `
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
                <div>
                    <h1 class="h3 fw-bold mb-1">Door Check-In &amp; Rosters</h1>
                    <p class="text-muted mb-0">Search attendees or enter a ticket code to check guests in live without reloading.</p>
                </div>
                <button type="button" class="btn btn-outline-success btn-sm js-export-csv" data-event-id="${selected.id}">Export Confirmed CSV</button>
            </div>

            <div class="card border-0 shadow-sm p-3 mb-4">
                <form id="checkin-filter-form" class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label for="checkin-event-select" class="form-label small text-muted mb-1">Select Event</label>
                        <select id="checkin-event-select" class="form-select">
                            ${managed.map((ev) => `<option value="${ev.id}" ${ev.id === selected.id ? 'selected' : ''}>${esc(ev.title)} (${esc(formatDateLabel(ev.event_date))})</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="checkin-search-input" class="form-label small text-muted mb-1">Search Attendee Name or Ticket Code</label>
                        <input type="text" id="checkin-search-input" class="form-control" value="${esc(checkinSearch)}" placeholder="e.g. Alex or SP-SEC1001">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Search</button>
                        ${checkinSearch ? `<button type="button" id="checkin-clear-search" class="btn btn-outline-secondary">Clear</button>` : ''}
                    </div>
                </form>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-7">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body">
                        <h2 class="h6 text-uppercase text-muted fw-bold mb-2">Quick Check-In by Ticket Code</h2>
                        <form id="code-checkin-form" class="d-flex gap-2">
                            <input type="text" id="ticket_code_input" class="form-control font-monospace text-uppercase" placeholder="Enter ticket code (e.g. SP-HACK201)" required>
                            <button type="submit" id="code-checkin-btn" class="btn btn-success text-nowrap">Check In</button>
                        </form>
                    </div></div>
                </div>
                <div class="col-md-5">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body d-flex justify-content-around align-items-center text-center">
                        <div><div class="h3 fw-bold text-success mb-0" id="checked-in-count">${stats.checkedIn}</div><div class="small text-muted">Checked In</div></div>
                        <div class="vr"></div>
                        <div><div class="h3 fw-bold text-primary mb-0">${stats.confirmed} / ${selected.seat_limit}</div><div class="small text-muted">Confirmed</div></div>
                        <div class="vr"></div>
                        <div><div class="h3 fw-bold text-warning mb-0">${waitlistRoster.length}</div><div class="small text-muted">Waitlisted</div></div>
                    </div></div>
                </div>
            </div>

            <div id="checkin-feedback" class="d-none alert" role="alert"></div>

            <div class="card border-0 shadow-sm mb-4"><div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3">Confirmed Attendee Roster (${confirmedRoster.length})</h2>
                ${confirmedRoster.length === 0 ? `<p class="text-muted mb-0">No matching confirmed attendees.</p>` : `
                    <div class="table-responsive"><table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Attendee</th><th>Ticket Code</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                        <tbody>
                            ${confirmedRoster.map(({ ticket, user: u, checkin }) => `
                                <tr data-ticket-row="${ticket.id}">
                                    <td><div class="fw-semibold">${esc(u ? u.name : 'Unknown')}</div><div class="small text-muted">${esc(u ? u.email : '')}</div></td>
                                    <td><code>${esc(ticket.ticket_code)}</code></td>
                                    <td class="js-checkin-status">
                                        ${checkin ? `<span class="badge text-bg-success">Checked In</span><div class="small text-muted">${esc(checkin.checked_in_at)}</div>` : `<span class="badge text-bg-secondary">Not Checked In</span>`}
                                    </td>
                                    <td class="text-end js-checkin-action">
                                        ${checkin ? `<span class="text-success small fw-semibold">Done</span>` : `<button type="button" class="btn btn-sm btn-success js-checkin-btn" data-ticket-id="${ticket.id}">Mark Checked In</button>`}
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table></div>
                `}
            </div></div>

            <div class="card border-0 shadow-sm"><div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3">Waitlist Roster (${waitlistRoster.length})</h2>
                ${waitlistRoster.length === 0 ? `<p class="text-muted mb-0">No attendees currently on the waitlist.</p>` : `
                    <div class="table-responsive"><table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Queue #</th><th>Attendee</th><th>Waitlisted At</th></tr></thead>
                        <tbody>
                            ${waitlistRoster.map(({ ticket, user: u }, idx) => `
                                <tr>
                                    <td><span class="badge text-bg-warning text-dark">#${idx + 1}</span></td>
                                    <td><div class="fw-semibold">${esc(u ? u.name : '')}</div><div class="small text-muted">${esc(u ? u.email : '')}</div></td>
                                    <td class="small text-muted">${esc(ticket.created_at)}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table></div>
                `}
            </div></div>
        `;
    };

    const renderDashboard = () => {
        const user = currentUser();
        if (!user) {
            setFlash('warning', 'Please log in to continue.');
            navigate('/login');
            return '';
        }
        if (user.role !== 'organiser' && user.role !== 'admin') {
            return renderErrorPage(403, 'Access Denied', 'You do not have permission to access Dashboard.');
        }

        const scopedEvents = state.events.filter((e) => user.role === 'admin' || e.organiser_id === user.id);
        let openCount = 0;
        let confirmedTotal = 0;
        let waitlistedTotal = 0;
        let checkinsTotal = 0;

        const rows = scopedEvents.map((ev) => {
            const stats = getEventStats(ev.id);
            const org = state.users.find((u) => u.id === ev.organiser_id);
            if (ev.status === 'open') openCount++;
            confirmedTotal += stats.confirmed;
            waitlistedTotal += stats.waitlisted;
            checkinsTotal += stats.checkedIn;
            return `
                <tr>
                    <td>
                        <a href="#/event?id=${ev.id}" class="fw-semibold text-decoration-none">${esc(ev.title)}</a>
                        ${user.role === 'admin' && org ? `<div class="small text-muted">By ${esc(org.name)}</div>` : ''}
                    </td>
                    <td class="small text-muted">${esc(formatDateLabel(ev.event_date))}</td>
                    <td>${stats.confirmed} / ${ev.seat_limit}</td>
                    <td>${stats.waitlisted}</td>
                    <td class="fw-semibold text-success">${stats.checkedIn}</td>
                    <td><span class="badge ${ev.status === 'open' ? 'text-bg-success' : 'text-bg-secondary'}">${ev.status === 'open' ? 'Open' : 'Closed'}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="#/check-in?event_id=${ev.id}" class="btn btn-outline-primary btn-sm">Check-In</a>
                        <button type="button" class="btn btn-outline-success btn-sm js-export-csv" data-event-id="${ev.id}">CSV</button>
                    </td>
                </tr>
            `;
        }).join('');

        return `
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
                <div>
                    <h1 class="h3 fw-bold mb-1">${user.role === 'admin' ? 'Admin Dashboard' : 'Organiser Dashboard'}</h1>
                    <p class="text-muted mb-0">${user.role === 'admin' ? 'Platform-wide totals across all events and attendees.' : 'Live totals across your published events.'}</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="#/manage-events" class="btn btn-primary btn-sm">Manage Events</a>
                    <a href="#/check-in" class="btn btn-outline-success btn-sm">Open Check-In</a>
                </div>
            </div>
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small text-uppercase fw-semibold mb-1">Total Events</div><div class="display-6 fw-bold text-dark">${scopedEvents.length}</div><div class="small text-muted">${openCount} open</div></div></div></div>
                <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small text-uppercase fw-semibold mb-1">Confirmed Tickets</div><div class="display-6 fw-bold text-primary">${confirmedTotal}</div><div class="small text-muted">Active seats claimed</div></div></div></div>
                <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small text-uppercase fw-semibold mb-1">Waitlisted Attendees</div><div class="display-6 fw-bold text-warning">${waitlistedTotal}</div><div class="small text-muted">Waiting in queue</div></div></div></div>
                <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small text-uppercase fw-semibold mb-1">Live Check-Ins</div><div class="display-6 fw-bold text-success">${checkinsTotal}</div><div class="small text-muted">Checked in at door</div></div></div></div>
            </div>
            <div class="card border-0 shadow-sm"><div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3">Event Attendance Breakdown</h2>
                <div class="table-responsive"><table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>Event</th><th>Date</th><th>Confirmed</th><th>Waitlisted</th><th>Checked In</th><th>Status</th><th class="text-end">Tools</th></tr></thead>
                    <tbody>${rows || '<tr><td colspan="7" class="text-muted">No events found.</td></tr>'}</tbody>
                </table></div>
            </div></div>
        `;
    };

    const renderLogin = () => {
        if (currentUser()) {
            navigate('/home');
            return '';
        }
        return `
            <div class="row justify-content-center"><div class="col-md-6 col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body p-4">
                <h1 class="h4 fw-bold mb-1">Log In</h1>
                <p class="text-muted small mb-3">Demo password for all seed accounts: <code>Password123!</code></p>
                <div id="login-error" class="d-none alert alert-danger"></div>
                <form id="login-form">
                    <div class="mb-3"><label for="login-email" class="form-label">Email Address</label><input type="email" id="login-email" class="form-control" value="attendee@seatpass.local" required></div>
                    <div class="mb-4"><label for="login-password" class="form-label">Password</label><input type="password" id="login-password" class="form-control" value="Password123!" required></div>
                    <button type="submit" class="btn btn-primary w-100">Log In</button>
                </form>
                <hr class="my-4"><p class="text-center text-muted small mb-0">Need an account? <a href="#/signup">Sign up</a>.</p>
            </div></div></div></div>
        `;
    };

    const renderSignup = () => {
        if (currentUser()) {
            navigate('/home');
            return '';
        }
        return `
            <div class="row justify-content-center"><div class="col-md-7 col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body p-4">
                <h1 class="h4 fw-bold mb-1">Create an Account</h1>
                <p class="text-muted small mb-3">Sign up as an attendee to claim tickets and track waitlists.</p>
                <div id="signup-error" class="d-none alert alert-danger"></div>
                <form id="signup-form">
                    <div class="mb-3"><label for="su-name" class="form-label">Full Name</label><input type="text" id="su-name" class="form-control" minlength="2" required></div>
                    <div class="mb-3"><label for="su-email" class="form-label">Email Address</label><input type="email" id="su-email" class="form-control" required></div>
                    <div class="mb-3"><label for="su-pw" class="form-label">Password</label><input type="password" id="su-pw" class="form-control" minlength="8" required><div class="form-text">Min 8 characters, with at least 1 letter and 1 number.</div></div>
                    <div class="mb-4"><label for="su-pw2" class="form-label">Confirm Password</label><input type="password" id="su-pw2" class="form-control" required></div>
                    <button type="submit" class="btn btn-primary w-100">Create Account</button>
                </form>
            </div></div></div></div>
        `;
    };

    const renderProfile = () => {
        const user = currentUser();
        if (!user) {
            setFlash('warning', 'Please log in to view your profile.');
            navigate('/login');
            return '';
        }
        return `
            <div class="mb-4">
                <h1 class="h3 fw-bold mb-1">Account Profile</h1>
                <p class="text-muted mb-0">Role: <span class="badge text-bg-primary text-capitalize">${esc(user.role)}</span></p>
            </div>
            <div class="row g-4">
                <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body p-4">
                    <h2 class="h5 fw-semibold mb-3">Profile Details</h2>
                    <form id="profile-form">
                        <div class="mb-3"><label for="prof-name" class="form-label">Full Name</label><input type="text" id="prof-name" class="form-control" value="${esc(user.name)}" minlength="2" required></div>
                        <div class="mb-4"><label for="prof-email" class="form-label">Email Address</label><input type="email" id="prof-email" class="form-control" value="${esc(user.email)}" required></div>
                        <button type="submit" class="btn btn-primary">Save Profile</button>
                    </form>
                </div></div></div>
                <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body p-4">
                    <h2 class="h5 fw-semibold mb-3">Change Password</h2>
                    <div id="pw-error" class="d-none alert alert-danger"></div>
                    <form id="password-form">
                        <div class="mb-3"><label for="pw-cur" class="form-label">Current Password</label><input type="password" id="pw-cur" class="form-control" required></div>
                        <div class="mb-3"><label for="pw-new" class="form-label">New Password</label><input type="password" id="pw-new" class="form-control" minlength="8" required></div>
                        <div class="mb-4"><label for="pw-conf" class="form-label">Confirm New Password</label><input type="password" id="pw-conf" class="form-control" required></div>
                        <button type="submit" class="btn btn-outline-primary">Update Password</button>
                    </form>
                </div></div></div>
            </div>
        `;
    };

    const csvSafeCell = (val) => {
        const s = String(val ?? '');
        return /^[=+\-@\t\r]/.test(s) ? `'${s}` : s;
    };

    const exportCsv = (eventId) => {
        const user = currentUser();
        const ev = state.events.find((e) => e.id === eventId);
        if (!ev || !canManageEvent(ev, user)) {
            setFlash('danger', 'You do not have permission to export this roster.');
            render();
            return;
        }
        const rows = [['Ticket Code', 'Attendee Name', 'Email', 'Ticket Status', 'Confirmed At', 'Check-In Status', 'Checked In At']];
        state.tickets
            .filter((t) => t.event_id === eventId && t.status === 'confirmed')
            .forEach((t) => {
                const u = state.users.find((x) => x.id === t.user_id);
                const ci = state.checkins.find((c) => c.ticket_id === t.id);
                rows.push([
                    csvSafeCell(t.ticket_code),
                    csvSafeCell(u ? u.name : ''),
                    csvSafeCell(u ? u.email : ''),
                    'Confirmed',
                    csvSafeCell(t.confirmed_at || ''),
                    ci ? 'Checked In' : 'Not Checked In',
                    csvSafeCell(ci ? ci.checked_in_at : ''),
                ]);
            });
        const csv = rows.map((r) => r.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `seatpass-event-${eventId}-roster.csv`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    };

    const bindQrCodes = () => {
        if (typeof QRCode === 'undefined') return;
        document.querySelectorAll('.qr-code[data-ticket-code]').forEach((el) => {
            const code = el.getAttribute('data-ticket-code');
            if (!code || el.hasChildNodes()) return;
            new QRCode(el, { text: code, width: 128, height: 128, correctLevel: QRCode.CorrectLevel.M });
        });
    };

    const handleCheckin = (ticketId, ticketCode, button) => {
        const user = currentUser();
        const feedback = document.getElementById('checkin-feedback');
        const showCiFeedback = (type, msg) => {
            if (!feedback) return;
            feedback.className = `alert alert-${type}`;
            feedback.textContent = msg;
            feedback.classList.remove('d-none');
        };

        const original = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Checking in...';
        }

        setTimeout(() => {
            let ticket = null;
            if (ticketId) {
                ticket = state.tickets.find((t) => t.id === ticketId && t.event_id === checkinEventId);
            } else if (ticketCode) {
                const norm = ticketCode.trim().toUpperCase();
                ticket = state.tickets.find((t) => t.event_id === checkinEventId && t.ticket_code && t.ticket_code.toUpperCase() === norm);
            }

            if (!ticket) {
                showCiFeedback('danger', 'No matching ticket found for the selected event.');
                if (button) { button.disabled = false; button.innerHTML = original; }
                return;
            }
            if (ticket.status !== 'confirmed') {
                showCiFeedback('danger', 'Only confirmed tickets can be checked in.');
                if (button) { button.disabled = false; button.innerHTML = original; }
                return;
            }

            const existing = state.checkins.find((c) => c.ticket_id === ticket.id);
            const guest = state.users.find((u) => u.id === ticket.user_id);
            if (existing) {
                showCiFeedback('warning', `${guest ? guest.name : 'Attendee'} (${ticket.ticket_code}) was already checked in at ${existing.checked_in_at}.`);
                if (button) { button.disabled = false; button.innerHTML = original; }
                return;
            }

            const ts = nowTimestamp();
            state.checkins.push({ id: state.nextIds.checkin++, ticket_id: ticket.id, checked_in_by: user.id, checked_in_at: ts });
            saveState();

            const countEl = document.getElementById('checked-in-count');
            if (countEl) countEl.textContent = String(getEventStats(checkinEventId).checkedIn);

            const row = document.querySelector(`[data-ticket-row="${ticket.id}"]`);
            if (row) {
                const statusCell = row.querySelector('.js-checkin-status');
                const actionCell = row.querySelector('.js-checkin-action');
                if (statusCell) statusCell.innerHTML = `<span class="badge text-bg-success">Checked In</span><div class="small text-muted">${esc(ts)}</div>`;
                if (actionCell) actionCell.innerHTML = `<span class="text-success small fw-semibold">Done</span>`;
            }

            if (button && button.id === 'code-checkin-btn') {
                button.disabled = false;
                button.innerHTML = original;
                const inp = document.getElementById('ticket_code_input');
                if (inp) inp.value = '';
            }
            showCiFeedback('success', `${guest ? guest.name : 'Attendee'} checked in successfully.`);
        }, 250);
    };

    const readBannerFile = (file) => new Promise((resolve) => {
        if (!file) {
            resolve({ ok: true, dataUrl: null });
            return;
        }
        if (file.size <= 0 || file.size > MAX_BANNER_BYTES) {
            resolve({ ok: false, error: 'Banner image must not exceed 2 MB.' });
            return;
        }
        if (!['image/jpeg', 'image/png'].includes(file.type)) {
            resolve({ ok: false, error: 'Only JPG and PNG images are allowed.' });
            return;
        }
        const reader = new FileReader();
        reader.onload = () => resolve({ ok: true, dataUrl: String(reader.result) });
        reader.onerror = () => resolve({ ok: false, error: 'Failed to read image file.' });
        reader.readAsDataURL(file);
    });

    const bindEvents = () => {
        const app = document.getElementById('app');
        if (!app) return;

        bindQrCodes();

        const filterForm = document.getElementById('events-filter-form');
        if (filterForm) {
            filterForm.addEventListener('submit', (e) => {
                e.preventDefault();
                eventFilters.q = document.getElementById('filter-q').value.trim();
                eventFilters.category = document.getElementById('filter-cat').value;
                eventFilters.availability = document.getElementById('filter-avail').value;
                eventFilters.page = 1;
                render();
            });
        }

        const resetFilters = document.getElementById('events-reset-btn');
        if (resetFilters) {
            resetFilters.addEventListener('click', () => {
                eventFilters.q = '';
                eventFilters.category = '';
                eventFilters.availability = '';
                eventFilters.page = 1;
                render();
            });
        }

        app.querySelectorAll('.js-events-page').forEach((btn) => {
            btn.addEventListener('click', () => {
                eventFilters.page = Number(btn.getAttribute('data-page')) || 1;
                render();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        const regBtn = document.getElementById('register-seat-btn');
        if (regBtn) {
            regBtn.addEventListener('click', () => {
                const user = currentUser();
                const eventId = Number(regBtn.getAttribute('data-event-id'));
                const ev = state.events.find((e) => e.id === eventId);
                if (!user || !ev || ev.status !== 'open' || !isBeforeStart(ev)) return;

                const exists = state.tickets.find((t) => t.event_id === eventId && t.user_id === user.id && (t.status === 'confirmed' || t.status === 'waitlisted'));
                if (exists) {
                    setFlash('danger', 'You already hold an active ticket or waitlist spot for this event.');
                    render();
                    return;
                }

                const stats = getEventStats(eventId);
                const ts = nowTimestamp();
                if (stats.confirmed < ev.seat_limit) {
                    const code = generateTicketCode();
                    state.tickets.push({ id: state.nextIds.ticket++, event_id: eventId, user_id: user.id, ticket_code: code, status: 'confirmed', created_at: ts, confirmed_at: ts, cancelled_at: null });
                    saveState();
                    setFlash('success', 'Seat confirmed! Your QR ticket has been added to My Tickets.');
                } else {
                    state.tickets.push({ id: state.nextIds.ticket++, event_id: eventId, user_id: user.id, ticket_code: null, status: 'waitlisted', created_at: ts, confirmed_at: null, cancelled_at: null });
                    saveState();
                    setFlash('info', 'This event is currently full. You have been added to the waitlist in order.');
                }
                render();
            });
        }

        const ticketsList = document.getElementById('tickets-list');
        if (ticketsList) {
            ticketsList.addEventListener('click', (e) => {
                const btn = e.target.closest('.js-cancel-ticket');
                if (!btn) return;
                const ticketId = Number(btn.getAttribute('data-ticket-id'));
                if (!ticketId || !window.confirm('Are you sure you want to cancel this registration?')) return;

                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Cancelling...';

                setTimeout(() => {
                    const ticket = state.tickets.find((t) => t.id === ticketId);
                    if (!ticket) return;
                    const wasConfirmed = ticket.status === 'confirmed';
                    const ts = nowTimestamp();
                    ticket.status = 'cancelled';
                    ticket.cancelled_at = ts;

                    let promoted = false;
                    if (wasConfirmed) {
                        const nextWait = state.tickets
                            .filter((t) => t.event_id === ticket.event_id && t.status === 'waitlisted')
                            .sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id - b.id)[0];
                        if (nextWait) {
                            nextWait.status = 'confirmed';
                            nextWait.ticket_code = generateTicketCode();
                            nextWait.confirmed_at = ts;
                            promoted = true;
                        }
                    }
                    saveState();

                    const card = ticketsList.querySelector(`[data-ticket-card="${ticketId}"]`);
                    if (card) {
                        const badge = card.querySelector('.js-status-badge');
                        if (badge) { badge.className = 'badge js-status-badge text-bg-secondary'; badge.textContent = 'Cancelled'; }
                        card.querySelector('.js-qr-box')?.remove();
                        card.querySelector('.js-waitlist-box')?.remove();
                        btn.remove();
                    }
                    const fb = document.getElementById('ticket-feedback');
                    if (fb) {
                        fb.className = 'alert alert-success';
                        fb.textContent = wasConfirmed
                            ? (promoted ? 'Ticket cancelled and the next waitlisted attendee was automatically promoted!' : 'Your ticket has been cancelled.')
                            : 'You have been removed from the waitlist.';
                        fb.classList.remove('d-none');
                    }
                }, 300);
            });
        }

        const manageForm = document.getElementById('manage-event-form');
        if (manageForm) {
            manageForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const errBox = document.getElementById('manage-event-error');
                const showErr = (msg) => { errBox.textContent = msg; errBox.classList.remove('d-none'); };

                const title = document.getElementById('ev-title').value.trim();
                const category = document.getElementById('ev-category').value;
                const seatLimit = Number(document.getElementById('ev-seat-limit').value);
                const venue = document.getElementById('ev-venue').value.trim();
                const eventDate = document.getElementById('ev-date').value;
                const eventTime = document.getElementById('ev-time').value;
                const description = document.getElementById('ev-description').value.trim();
                const fileInput = document.getElementById('ev-banner');
                const file = fileInput && fileInput.files ? fileInput.files[0] : null;
                const removeBanner = document.getElementById('ev-remove-banner')?.checked || false;

                if (title.length < 3 || venue.length < 2 || !eventDate || !eventTime || !Number.isInteger(seatLimit) || seatLimit < 1 || description.length < 10) {
                    showErr('Please fill all required fields (title min 3 chars, description min 10 chars, seat limit >= 1).');
                    return;
                }

                const bannerRes = await readBannerFile(file);
                if (!bannerRes.ok) {
                    showErr(bannerRes.error);
                    return;
                }

                const user = currentUser();
                const normalizedTime = eventTime.length === 5 ? `${eventTime}:00` : eventTime;

                if (editingEventId) {
                    const ev = state.events.find((x) => x.id === editingEventId);
                    if (!ev || !canManageEvent(ev, user)) return;
                    const confirmed = getEventStats(ev.id).confirmed;
                    if (seatLimit < confirmed) {
                        showErr(`Seat limit cannot be less than currently confirmed tickets (${confirmed}).`);
                        return;
                    }
                    ev.title = title;
                    ev.category = category;
                    ev.seat_limit = seatLimit;
                    ev.venue = venue;
                    ev.event_date = eventDate;
                    ev.event_time = normalizedTime;
                    ev.description = description;
                    if (bannerRes.dataUrl) ev.banner_path = bannerRes.dataUrl;
                    else if (removeBanner) ev.banner_path = '';
                    editingEventId = null;
                    saveState();
                    setFlash('success', 'Event updated successfully!');
                } else {
                    state.events.push({
                        id: state.nextIds.event++,
                        organiser_id: user.id,
                        title,
                        category,
                        venue,
                        event_date: eventDate,
                        event_time: normalizedTime,
                        seat_limit: seatLimit,
                        description,
                        banner_path: bannerRes.dataUrl || '',
                        status: 'open',
                    });
                    saveState();
                    setFlash('success', 'Event published successfully!');
                }
                render();
            });
        }

        document.getElementById('cancel-edit-event')?.addEventListener('click', () => { editingEventId = null; render(); });
        document.getElementById('cancel-edit-btn-2')?.addEventListener('click', () => { editingEventId = null; render(); });

        app.querySelectorAll('.js-edit-event').forEach((btn) => {
            btn.addEventListener('click', () => {
                editingEventId = Number(btn.getAttribute('data-event-id'));
                render();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        app.querySelectorAll('.js-toggle-event-status').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-event-id'));
                const status = btn.getAttribute('data-status');
                const ev = state.events.find((x) => x.id === id);
                if (!ev || !canManageEvent(ev, currentUser())) return;
                ev.status = status;
                saveState();
                setFlash('success', status === 'closed' ? 'Event closed.' : 'Event reopened.');
                render();
            });
        });

        app.querySelectorAll('.js-export-csv').forEach((btn) => {
            btn.addEventListener('click', () => exportCsv(Number(btn.getAttribute('data-event-id'))));
        });

        const checkinSelect = document.getElementById('checkin-event-select');
        if (checkinSelect) {
            checkinSelect.addEventListener('change', () => {
                checkinEventId = Number(checkinSelect.value);
                navigate(`/check-in?event_id=${checkinEventId}`);
            });
        }

        const checkinFilterForm = document.getElementById('checkin-filter-form');
        if (checkinFilterForm) {
            checkinFilterForm.addEventListener('submit', (e) => {
                e.preventDefault();
                checkinSearch = document.getElementById('checkin-search-input').value.trim();
                render();
            });
        }

        document.getElementById('checkin-clear-search')?.addEventListener('click', () => {
            checkinSearch = '';
            render();
        });

        app.querySelectorAll('.js-checkin-btn').forEach((btn) => {
            btn.addEventListener('click', () => handleCheckin(Number(btn.getAttribute('data-ticket-id')), null, btn));
        });

        const codeCheckinForm = document.getElementById('code-checkin-form');
        if (codeCheckinForm) {
            codeCheckinForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const code = document.getElementById('ticket_code_input').value.trim();
                if (!code) return;
                handleCheckin(null, code, document.getElementById('code-checkin-btn'));
            });
        }

        const loginForm = document.getElementById('login-form');
        if (loginForm) {
            loginForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const email = document.getElementById('login-email').value.trim().toLowerCase();
                const pw = document.getElementById('login-password').value;
                const found = state.users.find((u) => u.email.toLowerCase() === email && u.password === pw);
                if (!found) {
                    const err = document.getElementById('login-error');
                    err.textContent = 'Invalid email or password.';
                    err.classList.remove('d-none');
                    return;
                }
                state.currentUserId = found.id;
                saveState();
                setFlash('success', `Welcome back, ${found.name}!`);
                navigate('/home');
            });
        }

        const signupForm = document.getElementById('signup-form');
        if (signupForm) {
            signupForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const err = document.getElementById('signup-error');
                const showErr = (m) => { err.textContent = m; err.classList.remove('d-none'); };
                const name = document.getElementById('su-name').value.trim();
                const email = document.getElementById('su-email').value.trim().toLowerCase();
                const pw = document.getElementById('su-pw').value;
                const pw2 = document.getElementById('su-pw2').value;
                if (name.length < 2) return showErr('Name must be at least 2 characters.');
                if (!email.includes('@')) return showErr('Please enter a valid email.');
                if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw)) return showErr('Password must be 8+ chars with a letter and number.');
                if (pw !== pw2) return showErr('Passwords do not match.');
                if (state.users.some((u) => u.email.toLowerCase() === email)) return showErr('An account with this email already exists.');

                const newUser = { id: state.nextIds.user++, name, email, password: pw, role: 'attendee' };
                state.users.push(newUser);
                state.currentUserId = newUser.id;
                saveState();
                setFlash('success', 'Welcome to SeatPass! Your attendee account is ready.');
                navigate('/home');
            });
        }

        const profileForm = document.getElementById('profile-form');
        if (profileForm) {
            profileForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const user = currentUser();
                const name = document.getElementById('prof-name').value.trim();
                const email = document.getElementById('prof-email').value.trim().toLowerCase();
                if (name.length < 2 || !email.includes('@')) {
                    setFlash('danger', 'Please enter a valid name and email.');
                    render();
                    return;
                }
                if (state.users.some((u) => u.id !== user.id && u.email.toLowerCase() === email)) {
                    setFlash('danger', 'That email is already used by another account.');
                    render();
                    return;
                }
                user.name = name;
                user.email = email;
                saveState();
                setFlash('success', 'Your profile has been updated.');
                render();
            });
        }

        const passwordForm = document.getElementById('password-form');
        if (passwordForm) {
            passwordForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const user = currentUser();
                const err = document.getElementById('pw-error');
                const showErr = (m) => { err.textContent = m; err.classList.remove('d-none'); };
                const cur = document.getElementById('pw-cur').value;
                const npw = document.getElementById('pw-new').value;
                const conf = document.getElementById('pw-conf').value;
                if (cur !== user.password) return showErr('Current password is incorrect.');
                if (npw.length < 8 || !/[A-Za-z]/.test(npw) || !/\d/.test(npw)) return showErr('New password must be 8+ chars with a letter and number.');
                if (npw !== conf) return showErr('Password confirmation does not match.');
                user.password = npw;
                saveState();
                setFlash('success', 'Your password has been changed.');
                render();
            });
        }

        document.getElementById('demo-logout-btn')?.addEventListener('click', () => {
            state.currentUserId = 0;
            saveState();
            setFlash('info', 'You have been logged out.');
            navigate('/login');
        });
    };

    const render = () => {
        const { path, params } = getRoute();
        renderNavAndSwitcher(path);
        renderFlash();

        const app = document.getElementById('app');
        if (!app) return;

        let html = '';
        switch (path) {
            case '/':
            case '/home':
                html = renderHome();
                break;
            case '/events':
                html = renderEvents();
                break;
            case '/event':
                html = renderEventDetails(Number(params.get('id')));
                break;
            case '/my-tickets':
                html = renderMyTickets();
                break;
            case '/manage-events':
                html = renderManageEvents();
                break;
            case '/check-in':
                html = renderCheckIn(params.get('event_id') ? Number(params.get('event_id')) : null);
                break;
            case '/dashboard':
                html = renderDashboard();
                break;
            case '/login':
                html = renderLogin();
                break;
            case '/signup':
                html = renderSignup();
                break;
            case '/profile':
                html = renderProfile();
                break;
            default:
                html = renderErrorPage(404, 'Page Not Found', 'Sorry, the page you requested does not exist or has been moved.');
        }

        if (html !== '') {
            app.innerHTML = html;
            bindEvents();
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        state = loadState();

        document.getElementById('demo-role-switcher')?.addEventListener('change', (e) => {
            state.currentUserId = Number(e.target.value) || 0;
            editingEventId = null;
            saveState();
            const user = currentUser();
            setFlash('info', user ? `Switched demo account to ${user.name} (${user.role}).` : 'Switched to Visitor (logged out).');
            render();
        });

        document.getElementById('demo-reset-btn')?.addEventListener('click', () => {
            state = createSeedState();
            editingEventId = null;
            checkinEventId = null;
            checkinSearch = '';
            eventFilters.q = '';
            eventFilters.category = '';
            eventFilters.availability = '';
            eventFilters.page = 1;
            saveState();
            setFlash('success', 'Demo data reset to initial state.');
            navigate('/home');
        });

        window.addEventListener('hashchange', render);
        render();
    });
})();

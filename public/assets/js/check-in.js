document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('checkin-app');
    if (!app) {
        return;
    }

    const checkinUrl = app.getAttribute('data-checkin-url');
    const eventId = Number(app.getAttribute('data-event-id'));
    const feedback = document.getElementById('checkin-feedback');
    const countEl = document.getElementById('checked-in-count');
    const codeForm = document.getElementById('code-checkin-form');
    const codeInput = document.getElementById('ticket_code_input');
    const codeBtn = document.getElementById('code-checkin-btn');

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    const showFeedback = (type, message) => {
        if (!feedback) {
            return;
        }
        feedback.className = `alert alert-${type}`;
        feedback.textContent = message;
        feedback.classList.remove('d-none');
    };

    const markRowCheckedIn = (ticketId, checkedInAt) => {
        if (!ticketId) {
            return;
        }
        const row = app.querySelector(`[data-ticket-row="${ticketId}"]`);
        if (!row) {
            return;
        }
        const statusCell = row.querySelector('.js-checkin-status');
        if (statusCell) {
            statusCell.innerHTML = '';
            const badge = document.createElement('span');
            badge.className = 'badge text-bg-success';
            badge.textContent = 'Checked In';
            const timeDiv = document.createElement('div');
            timeDiv.className = 'small text-muted';
            timeDiv.textContent = checkedInAt || '';
            statusCell.appendChild(badge);
            statusCell.appendChild(timeDiv);
        }
        const actionCell = row.querySelector('.js-checkin-action');
        if (actionCell) {
            actionCell.innerHTML = '<span class="text-success small fw-semibold">Done</span>';
        }
    };

    const submitCheckin = async (payload, button) => {
        const originalHtml = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Checking in...';
        }

        try {
            const response = await fetch(checkinUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken || '',
                },
                body: JSON.stringify(payload),
            });
            const data = await response.json();

            if (typeof data.checked_in_count === 'number' && countEl) {
                countEl.textContent = String(data.checked_in_count);
            }

            if (data.ok) {
                markRowCheckedIn(data.ticket_id, data.checked_in_at);
                showFeedback('success', data.message || 'Checked in successfully.');
                return true;
            }

            if (data.already_checked_in) {
                markRowCheckedIn(data.ticket_id, data.checked_in_at);
                showFeedback(
                    'warning',
                    `${data.attendee_name || 'Attendee'} (${data.ticket_code || ''}) was already checked in at ${data.checked_in_at}.`
                );
            } else {
                showFeedback('danger', data.message || 'Unable to check in attendee.');
            }
        } catch (err) {
            showFeedback('danger', 'Network error during check-in. Please try again.');
        }

        if (button) {
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
        return false;
    };

    app.addEventListener('click', (event) => {
        const btn = event.target.closest('.js-checkin-btn');
        if (!btn) {
            return;
        }
        const ticketId = Number(btn.getAttribute('data-ticket-id'));
        if (!ticketId) {
            return;
        }
        submitCheckin({ ticket_id: ticketId, event_id: eventId }, btn);
    });

    if (codeForm && codeInput && codeBtn) {
        codeForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const code = codeInput.value.trim();
            if (!code) {
                codeForm.classList.add('was-validated');
                return;
            }
            const ok = await submitCheckin({ ticket_code: code, event_id: eventId }, codeBtn);
            if (ok) {
                codeInput.value = '';
                codeForm.classList.remove('was-validated');
            }
        });
    }
});

document.addEventListener('DOMContentLoaded', () => {
    // Render QR codes for all confirmed tickets
    if (typeof QRCode !== 'undefined') {
        document.querySelectorAll('.qr-code[data-ticket-code]').forEach((el) => {
            const code = el.getAttribute('data-ticket-code');
            if (!code) {
                return;
            }
            new QRCode(el, {
                text: code,
                width: 128,
                height: 128,
                correctLevel: QRCode.CorrectLevel.M,
            });
        });
    }

    const ticketsList = document.getElementById('tickets-list');
    const feedback = document.getElementById('ticket-feedback');
    if (!ticketsList) {
        return;
    }

    const cancelUrl = ticketsList.getAttribute('data-cancel-url');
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

    ticketsList.addEventListener('click', async (event) => {
        const button = event.target.closest('.js-cancel-ticket');
        if (!button) {
            return;
        }

        const ticketId = Number(button.getAttribute('data-ticket-id'));
        if (!ticketId || !window.confirm('Are you sure you want to cancel this registration?')) {
            return;
        }

        const originalText = button.textContent.trim();
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Cancelling...';

        try {
            const response = await fetch(cancelUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken || '',
                },
                body: JSON.stringify({ ticket_id: ticketId }),
            });

            const data = await response.json();
            if (!response.ok || !data.ok) {
                showFeedback('danger', data.message || 'Unable to cancel registration.');
                button.disabled = false;
                button.textContent = originalText;
                return;
            }

            const card = ticketsList.querySelector(`[data-ticket-card="${ticketId}"]`);
            if (card) {
                const badge = card.querySelector('.js-status-badge');
                if (badge) {
                    badge.className = 'badge js-status-badge text-bg-secondary';
                    badge.textContent = 'Cancelled';
                }
                const qrBox = card.querySelector('.js-qr-box');
                if (qrBox) {
                    qrBox.remove();
                }
                const waitlistBox = card.querySelector('.js-waitlist-box');
                if (waitlistBox) {
                    waitlistBox.remove();
                }
                button.remove();
            }

            showFeedback('success', data.message || 'Registration cancelled.');
        } catch (err) {
            showFeedback('danger', 'Network error while cancelling. Please try again.');
            button.disabled = false;
            button.textContent = originalText;
        }
    });
});

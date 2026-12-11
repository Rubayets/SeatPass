-- SeatPass Seed Data
-- All demo users share password: Password123!

USE seatpass;

INSERT INTO users (name, email, password_hash, role) VALUES
('SeatPass Admin', 'admin@seatpass.local', '$2y$10$ZIwn1BXxqI4VZZx/xpkVMusMf3ZVV7PoKGj3x.hZgg5QPt32176Zy', 'admin'),
('Campus Club Organiser', 'organiser@seatpass.local', '$2y$10$ZIwn1BXxqI4VZZx/xpkVMusMf3ZVV7PoKGj3x.hZgg5QPt32176Zy', 'organiser'),
('Alex Attendee', 'attendee@seatpass.local', '$2y$10$ZIwn1BXxqI4VZZx/xpkVMusMf3ZVV7PoKGj3x.hZgg5QPt32176Zy', 'attendee')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO events (organiser_id, title, category, venue, event_date, event_time, seat_limit, description, status)
SELECT u.id, 'Intro to Web Security Workshop', 'Workshop', 'Engineering Hall 204', DATE_ADD(CURDATE(), INTERVAL 7 DAY), '15:00:00', 40,
       'Hands-on session covering SQL injection defense, CSRF tokens, and secure password hashing in PHP.', 'open'
FROM users u WHERE u.email = 'organiser@seatpass.local'
  AND NOT EXISTS (SELECT 1 FROM events WHERE title = 'Intro to Web Security Workshop');

INSERT INTO events (organiser_id, title, category, venue, event_date, event_time, seat_limit, description, status)
SELECT u.id, 'Campus Winter Hackathon Kickoff', 'Hackathon', 'Main Innovation Hub', DATE_ADD(CURDATE(), INTERVAL 14 DAY), '10:00:00', 120,
       'Team formation, challenge briefing, and lightning talks for this semester''s community hackathon.', 'open'
FROM users u WHERE u.email = 'organiser@seatpass.local'
  AND NOT EXISTS (SELECT 1 FROM events WHERE title = 'Campus Winter Hackathon Kickoff');

INSERT INTO events (organiser_id, title, category, venue, event_date, event_time, seat_limit, description, status)
SELECT u.id, 'Open Source Coffee Meetup', 'Club Meetup', 'Student Union Lounge', DATE_ADD(CURDATE(), INTERVAL 21 DAY), '17:30:00', 25,
       'Casual evening meetup for students and local developers to demo side projects and share ideas.', 'open'
FROM users u WHERE u.email = 'organiser@seatpass.local'
  AND NOT EXISTS (SELECT 1 FROM events WHERE title = 'Open Source Coffee Meetup');

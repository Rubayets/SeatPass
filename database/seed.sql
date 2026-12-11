-- SeatPass Seed Data
-- All demo users share password: Password123!

USE seatpass;

INSERT INTO users (name, email, password_hash, role) VALUES
('SeatPass Admin', 'admin@seatpass.local', '$2y$10$ZIwn1BXxqI4VZZx/xpkVMusMf3ZVV7PoKGj3x.hZgg5QPt32176Zy', 'admin'),
('Campus Club Organiser', 'organiser@seatpass.local', '$2y$10$ZIwn1BXxqI4VZZx/xpkVMusMf3ZVV7PoKGj3x.hZgg5QPt32176Zy', 'organiser'),
('Alex Attendee', 'attendee@seatpass.local', '$2y$10$ZIwn1BXxqI4VZZx/xpkVMusMf3ZVV7PoKGj3x.hZgg5QPt32176Zy', 'attendee')
ON DUPLICATE KEY UPDATE name = VALUES(name);

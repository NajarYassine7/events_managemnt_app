-- Event management app: test data
-- Run AFTER schema.sql. Re-runnable: it empties the tables first.
-- Every account has the same password: Test1234!

USE events_db;

-- Empty the tables, children first (TRUNCATE fails on tables referenced by foreign keys)
DELETE FROM attendance;
DELETE FROM registrations;
DELETE FROM events;
DELETE FROM venues;
DELETE FROM users;
DELETE FROM login_attempts;

-- Restart the id counters so a reset always gives the same ids
ALTER TABLE attendance    AUTO_INCREMENT = 1;
ALTER TABLE registrations AUTO_INCREMENT = 1;
ALTER TABLE events        AUTO_INCREMENT = 1;
ALTER TABLE venues        AUTO_INCREMENT = 1;
ALTER TABLE users         AUTO_INCREMENT = 1;

-- ---------------------------------------------------------------
-- users (password for all: Test1234!)
-- ---------------------------------------------------------------
INSERT INTO users (id, name, email, password_hash, phone, role) VALUES
(1, 'Admin Demo',        'admin@ensa.test', '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', NULL,           'admin'),
(2, 'Organisateur Un',   'org1@ensa.test',  '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', '0600000001',   'organizer'),
(3, 'Organisateur Deux', 'org2@ensa.test',  '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', NULL,           'organizer'),
(4, 'Participant Un',    'p1@ensa.test',    '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', '0600000004',   'participant'),
(5, 'Participant Deux',  'p2@ensa.test',    '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', NULL,           'participant'),
(6, 'Participant Trois', 'p3@ensa.test',    '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', NULL,           'participant'),
(7, 'Participant Quatre','p4@ensa.test',    '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', NULL,           'participant'),
(8, 'Participant Cinq',  'p5@ensa.test',    '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', NULL,           'participant'),
(9, 'Participant Six',   'p6@ensa.test',    '$2y$10$ZggdQHhvPR0Y/VD4/jpOSuVc9GvHIBaJL4.31gWiS9h1rxEI9K8.6', NULL,           'participant');

-- ---------------------------------------------------------------
-- venues (different capacities)
-- ---------------------------------------------------------------
INSERT INTO venues (id, name, address, capacity, description) VALUES
(1, 'Amphithéâtre A',        'Bâtiment principal, rez-de-chaussée', 200, 'Grand amphithéâtre avec vidéoprojecteur'),
(2, 'Salle de séminaire',    'Bâtiment B, 1er étage',                20, 'Salle de réunion, tables en U'),
(3, 'Salle informatique 2',  'Bâtiment C, 2e étage',                 25, 'Postes de travail pour ateliers pratiques');

-- ---------------------------------------------------------------
-- events (max_capacity <= venue capacity)
-- Dates are RELATIVE to the import day so the seed never expires:
-- 1: upcoming (+10 days) | 2: FULL with a waiting list (+5 days)
-- 3: upcoming, mixed statuses (+15 days) | 4: PAST event, attendance and statistics (-10 days)
-- ---------------------------------------------------------------
INSERT INTO events (id, title, description, event_date, event_time, venue_id, max_capacity, organizer_id) VALUES
(1, 'Conférence sur la cybersécurité', 'Introduction aux menaces actuelles et aux bonnes pratiques.',    DATE_ADD(CURDATE(), INTERVAL 10 DAY), '10:00:00', 1, 150, 2),
(2, 'Atelier PHP et MySQL',            'Atelier pratique, places limitées.',                             DATE_ADD(CURDATE(), INTERVAL 5 DAY),  '14:00:00', 3,   3, 2),
(3, 'Séminaire Erasmus',               'Présentation des bourses et du processus de candidature.',       DATE_ADD(CURDATE(), INTERVAL 15 DAY), '09:30:00', 2,  20, 3),
(4, 'Journée portes ouvertes',         'Événement passé, utilisé pour les présences et les statistiques.', DATE_SUB(CURDATE(), INTERVAL 10 DAY), '09:00:00', 1, 100, 2);

-- ---------------------------------------------------------------
-- registrations (registered_at is explicit and RELATIVE to NOW(),
-- so the waiting-list order is stable whatever the import date)
-- Event 2: max 3 -> seats taken = 3 (2 confirmed + 1 pending), 2 waitlisted (rows 7 then 8)
-- ---------------------------------------------------------------
INSERT INTO registrations (id, user_id, event_id, status, registered_at) VALUES
-- event 1: conference (rows 1, 2, 3 in this order)
(1,  4, 1, 'confirmed',  DATE_SUB(NOW(), INTERVAL 20 DAY)),
(2,  5, 1, 'confirmed',  DATE_ADD(DATE_SUB(NOW(), INTERVAL 20 DAY), INTERVAL 5 MINUTE)),
(3,  9, 1, 'pending',    DATE_ADD(DATE_SUB(NOW(), INTERVAL 19 DAY), INTERVAL 8 HOUR)),
-- event 2: FULL + waiting list (rows 4 to 8 in this order, a few minutes apart)
(4,  4, 2, 'confirmed',  DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5,  5, 2, 'confirmed',  DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 5 MINUTE)),
(6,  6, 2, 'pending',    DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 10 MINUTE)),
(7,  7, 2, 'waitlisted', DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 20 MINUTE)),
(8,  8, 2, 'waitlisted', DATE_ADD(DATE_SUB(NOW(), INTERVAL 3 DAY), INTERVAL 30 MINUTE)),
-- event 3: all the other statuses
(9,  4, 3, 'pending',    DATE_SUB(NOW(), INTERVAL 2 DAY)),
(10, 5, 3, 'rejected',   DATE_ADD(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 10 MINUTE)),
(11, 9, 3, 'cancelled',  DATE_ADD(DATE_SUB(NOW(), INTERVAL 2 DAY), INTERVAL 20 MINUTE)),
-- event 4: past event
(12, 4, 4, 'confirmed',  DATE_SUB(NOW(), INTERVAL 12 DAY)),
(13, 5, 4, 'confirmed',  DATE_ADD(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 10 MINUTE)),
(14, 6, 4, 'confirmed',  DATE_ADD(DATE_SUB(NOW(), INTERVAL 12 DAY), INTERVAL 20 MINUTE));

-- ---------------------------------------------------------------
-- attendance (only for the past event, marked by its organizer, user 2)
-- marked_at is relative to event 4's date (CURDATE() - 10 days)
-- ---------------------------------------------------------------
INSERT INTO attendance (registration_id, present, marked_at, marked_by) VALUES
(12, 1, DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 10 DAY), INTERVAL 555 MINUTE), 2),
(13, 1, DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 10 DAY), INTERVAL 556 MINUTE), 2),
(14, 0, DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 10 DAY), INTERVAL 557 MINUTE), 2);
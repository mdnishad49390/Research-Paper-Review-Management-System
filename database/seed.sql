-- ============================================================
-- RPRMS - demo seed data
-- Run after database/schema.sql.
--
-- All seeded accounts share the password: password123
--
--   editor  / password123  -> Prof. Junaed Ahmed (EDITOR)
--   rahim   / password123  -> Rahim Ahmed (AUTHOR)
--   ayesha  / password123  -> Ayesha Karim (AUTHOR)
--   imran   / password123  -> Imran Hossain (AUTHOR)
--   farhana / password123  -> Dr. Farhana Islam (REVIEWER)
--   rezwan  / password123  -> Dr. Rezwan Ahmed (REVIEWER)
--   samiul  / password123  -> Dr. Samiul Haque (REVIEWER)
--   tanvir  / password123  -> Dr. Tanvir Malik (REVIEWER)
--
-- The password hash below is a bcrypt hash of password123.
-- ============================================================

SET DEFINE OFF;

-- ------------------------------------------------------------
-- Tracks
-- ------------------------------------------------------------

INSERT INTO TRACK (TRACK_ID, TRACK_NAME, DESCRIPTION)
VALUES (1, 'Artificial Intelligence', 'Knowledge representation, reasoning, and intelligent systems');

INSERT INTO TRACK (TRACK_ID, TRACK_NAME, DESCRIPTION)
VALUES (2, 'Machine Learning', 'Supervised, unsupervised, and reinforcement learning');

INSERT INTO TRACK (TRACK_ID, TRACK_NAME, DESCRIPTION)
VALUES (3, 'Data Science', 'Data mining, analytics, and database systems');

INSERT INTO TRACK (TRACK_ID, TRACK_NAME, DESCRIPTION)
VALUES (4, 'Cyber Security', 'Security architectures, privacy, and applied cryptography');

INSERT INTO TRACK (TRACK_ID, TRACK_NAME, DESCRIPTION)
VALUES (5, 'Cloud Computing', 'Cloud platforms, serverless systems, and distributed infrastructure');

-- ------------------------------------------------------------
-- Authors
-- ------------------------------------------------------------

INSERT INTO AUTHOR (AUTHOR_ID, AUTHOR_NAME, EMAIL, AFFILIATION, CREATED_AT)
VALUES (1, 'Rahim Ahmed', 'rahim@univ.edu', 'Dhaka University', DATE '2025-12-01');

INSERT INTO AUTHOR (AUTHOR_ID, AUTHOR_NAME, EMAIL, AFFILIATION, CREATED_AT)
VALUES (2, 'Ayesha Karim', 'ayesha@univ.edu', 'BUET', DATE '2025-12-01');

INSERT INTO AUTHOR (AUTHOR_ID, AUTHOR_NAME, EMAIL, AFFILIATION, CREATED_AT)
VALUES (3, 'Imran Hossain', 'imran@univ.edu', 'North South University', DATE '2025-12-01');

INSERT INTO AUTHOR (AUTHOR_ID, AUTHOR_NAME, EMAIL, AFFILIATION, CREATED_AT)
VALUES (4, 'Nusrat Jahan', 'nusrat@univ.edu', 'BRAC University', DATE '2025-12-01');

-- ------------------------------------------------------------
-- Reviewers
-- ------------------------------------------------------------

INSERT INTO REVIEWER (REVIEWER_ID, REVIEWER_NAME, REVIEWER_EMAIL, EXPERTISE, CREATED_AT)
VALUES (1, 'Dr. Farhana Islam', 'farhana@univ.edu', 'Databases', DATE '2025-12-01');

INSERT INTO REVIEWER (REVIEWER_ID, REVIEWER_NAME, REVIEWER_EMAIL, EXPERTISE, CREATED_AT)
VALUES (2, 'Dr. Rezwan Ahmed', 'rezwan@univ.edu', 'Machine Learning', DATE '2025-12-01');

INSERT INTO REVIEWER (REVIEWER_ID, REVIEWER_NAME, REVIEWER_EMAIL, EXPERTISE, CREATED_AT)
VALUES (3, 'Dr. Samiul Haque', 'samiul@univ.edu', 'Cyber Security', DATE '2025-12-01');

INSERT INTO REVIEWER (REVIEWER_ID, REVIEWER_NAME, REVIEWER_EMAIL, EXPERTISE, CREATED_AT)
VALUES (4, 'Dr. Tanvir Malik', 'tanvir@univ.edu', 'Human-Computer Interaction', DATE '2025-12-01');

-- ------------------------------------------------------------
-- Papers
-- ------------------------------------------------------------

INSERT INTO PAPER
  (PAPER_ID, TITLE, ABSTRACT, SUBMISSION_DATE, PAGE_COUNT, PAPER_STATUS, TRACK_ID, DOCUMENT_PATH, DOCUMENT_NAME)
VALUES
  (1,
   'Efficient Query Optimization in Distributed Databases',
   'We study adaptive query planning across distributed database nodes and propose a cost model that reduces cross-node traffic.',
   DATE '2026-01-05', 14, 'Under Review', 3, NULL, NULL);

INSERT INTO PAPER
  (PAPER_ID, TITLE, ABSTRACT, SUBMISSION_DATE, PAGE_COUNT, PAPER_STATUS, TRACK_ID, DOCUMENT_PATH, DOCUMENT_NAME)
VALUES
  (2,
   'A Survey of Federated Learning Privacy Techniques',
   'This survey compares privacy-preserving mechanisms for federated learning and discusses open research challenges.',
   DATE '2026-01-08', 22, 'Under Review', 2, NULL, NULL);

INSERT INTO PAPER
  (PAPER_ID, TITLE, ABSTRACT, SUBMISSION_DATE, PAGE_COUNT, PAPER_STATUS, TRACK_ID, DOCUMENT_PATH, DOCUMENT_NAME)
VALUES
  (3,
   'Deep Learning for Medical Image Segmentation',
   'We evaluate encoder-decoder architectures for small medical imaging datasets with limited annotation budgets.',
   DATE '2026-01-20', 12, 'Submitted', 1, NULL, NULL);

INSERT INTO PAPER
  (PAPER_ID, TITLE, ABSTRACT, SUBMISSION_DATE, PAGE_COUNT, PAPER_STATUS, TRACK_ID, DOCUMENT_PATH, DOCUMENT_NAME)
VALUES
  (4,
   'Zero-Trust Architectures for Cloud Workloads',
   'A reference architecture for zero-trust identity, network segmentation, and continuous verification in public clouds.',
   DATE '2026-01-03', 18, 'Accepted', 4, NULL, NULL);

INSERT INTO PAPER
  (PAPER_ID, TITLE, ABSTRACT, SUBMISSION_DATE, PAGE_COUNT, PAPER_STATUS, TRACK_ID, DOCUMENT_PATH, DOCUMENT_NAME)
VALUES
  (5,
   'Serverless Cost Optimization Patterns',
   'An empirical comparison of cold-start mitigation and cost control patterns for serverless workloads.',
   DATE '2026-01-02', 10, 'Rejected', 5, NULL, NULL);

-- ------------------------------------------------------------
-- Author / paper links (primary authors and one co-author)
-- ------------------------------------------------------------

INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY) VALUES (1, 1, 'Y');
INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY) VALUES (2, 1, 'N');
INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY) VALUES (1, 2, 'Y');
INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY) VALUES (2, 3, 'Y');
INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY) VALUES (3, 4, 'Y');
INSERT INTO AUTHOR_PAPER (AUTHOR_ID, PAPER_ID, IS_PRIMARY) VALUES (4, 5, 'Y');

-- ------------------------------------------------------------
-- Review assignments
-- ------------------------------------------------------------

INSERT INTO REVIEW_ASSIGNMENT (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
VALUES (1, 1, 1, DATE '2026-01-10', 'Pending');

INSERT INTO REVIEW_ASSIGNMENT (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
VALUES (2, 2, 1, DATE '2026-01-10', 'Completed');

INSERT INTO REVIEW_ASSIGNMENT (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
VALUES (3, 2, 2, DATE '2026-01-12', 'Pending');

INSERT INTO REVIEW_ASSIGNMENT (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
VALUES (4, 3, 2, DATE '2026-01-12', 'Completed');

INSERT INTO REVIEW_ASSIGNMENT (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
VALUES (5, 3, 4, DATE '2026-01-15', 'Completed');

INSERT INTO REVIEW_ASSIGNMENT (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
VALUES (6, 1, 4, DATE '2026-01-15', 'Completed');

INSERT INTO REVIEW_ASSIGNMENT (ASSIGNMENT_ID, REVIEWER_ID, PAPER_ID, ASSIGNMENT_DATE, ASSIGNMENT_STATUS)
VALUES (7, 4, 5, DATE '2026-01-18', 'Completed');

-- ------------------------------------------------------------
-- Reviews
-- ------------------------------------------------------------

INSERT INTO REVIEW (REVIEW_ID, REVIEW_DATE, SCORE, COMMENTS, RECOMMENDATION, ASSIGNMENT_ID)
VALUES (1, DATE '2026-01-25', 8,
        'Well structured and technically sound. The evaluation could include more baselines.',
        'Accept', 2);

INSERT INTO REVIEW (REVIEW_ID, REVIEW_DATE, SCORE, COMMENTS, RECOMMENDATION, ASSIGNMENT_ID)
VALUES (2, DATE '2026-01-26', 5,
        'The privacy analysis needs more depth and the survey should cover recent work.',
        'Major Revision', 4);

INSERT INTO REVIEW (REVIEW_ID, REVIEW_DATE, SCORE, COMMENTS, RECOMMENDATION, ASSIGNMENT_ID)
VALUES (3, DATE '2026-01-28', 9,
        'Strong contribution and a clear evaluation of the reference architecture.',
        'Accept', 5);

INSERT INTO REVIEW (REVIEW_ID, REVIEW_DATE, SCORE, COMMENTS, RECOMMENDATION, ASSIGNMENT_ID)
VALUES (4, DATE '2026-01-29', 8,
        'Solid work with minor clarifications needed in the threat model.',
        'Accept', 6);

INSERT INTO REVIEW (REVIEW_ID, REVIEW_DATE, SCORE, COMMENTS, RECOMMENDATION, ASSIGNMENT_ID)
VALUES (5, DATE '2026-01-30', 3,
        'Limited novelty and weak empirical evaluation.',
        'Reject', 7);

-- ------------------------------------------------------------
-- Application users (login accounts)
-- ------------------------------------------------------------

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (1, 'editor', 'editor@rprms.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'EDITOR', 'Prof. Junaed Ahmed', NULL, NULL, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (2, 'rahim', 'rahim@univ.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'AUTHOR', 'Rahim Ahmed', 1, NULL, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (3, 'ayesha', 'ayesha@univ.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'AUTHOR', 'Ayesha Karim', 2, NULL, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (4, 'imran', 'imran@univ.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'AUTHOR', 'Imran Hossain', 3, NULL, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (5, 'farhana', 'farhana@univ.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'REVIEWER', 'Dr. Farhana Islam', NULL, 1, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (6, 'rezwan', 'rezwan@univ.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'REVIEWER', 'Dr. Rezwan Ahmed', NULL, 2, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (7, 'samiul', 'samiul@univ.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'REVIEWER', 'Dr. Samiul Haque', NULL, 3, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (8, 'tanvir', 'tanvir@univ.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'REVIEWER', 'Dr. Tanvir Malik', NULL, 4, DATE '2025-12-01');

INSERT INTO APP_USER
  (USER_ID, USERNAME, EMAIL, PASSWORD_HASH, ROLE, DISPLAY_NAME, AUTHOR_ID, REVIEWER_ID, CREATED_AT)
VALUES
  (9, 'admin', 'admin@rprms.edu',
   '$2y$10$TxrHHsRkQXloW009nZszhuvV476lVtWcO/yVzXuA6p.utEVHYBhjS',
   'ADMIN', 'System Administrator', NULL, NULL, DATE '2025-12-01');

-- ------------------------------------------------------------
-- Final decisions
-- ------------------------------------------------------------

INSERT INTO DECISION (DECISION_ID, PAPER_ID, FINAL_STATUS, DECISION_DATE, REMARKS, DECIDED_BY)
VALUES (1, 4, 'Accepted', DATE '2026-02-01',
        'Two positive reviews; accepted for publication.', 1);

INSERT INTO DECISION (DECISION_ID, PAPER_ID, FINAL_STATUS, DECISION_DATE, REMARKS, DECIDED_BY)
VALUES (2, 5, 'Rejected', DATE '2026-02-02',
        'Insufficient novelty for the venue.', 1);

COMMIT;

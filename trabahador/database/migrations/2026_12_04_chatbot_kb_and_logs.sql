-- TrabaHanap Assistant: admin-managed knowledge base + performance log (Objectives 6b and 7).

-- Questions and answers the chatbot uses for "platform help". Admins manage them in
-- modules/admin/knowledge_base.php. Keywords are comma-separated; a phrase matches when
-- all of its words appear in the user's message.
CREATE TABLE IF NOT EXISTS chatbot_kb (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    question    VARCHAR(255) NOT NULL,
    keywords    VARCHAR(500) NOT NULL,
    answer      TEXT NOT NULL,
    audience    ENUM('all','client','worker','admin') NOT NULL DEFAULT 'all',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    times_used  INT NOT NULL DEFAULT 0,
    created_by  INT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- One row per chatbot message, for the evaluation (response time, intent, extracted fields).
CREATE TABLE IF NOT EXISTS chatbot_logs (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NULL,
    role         VARCHAR(10) NOT NULL,
    message      VARCHAR(500) NOT NULL,
    reply        TEXT NULL,
    intent       VARCHAR(30) NOT NULL,          -- kb, draft, draft_ready, data, fallback, smalltalk
    kb_id        INT NULL,
    response_ms  INT NOT NULL,
    meta         TEXT NULL,                     -- JSON: draft fields extracted, missing fields
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_created (created_at),
    KEY idx_intent (intent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Starter knowledge base (only inserted when the table is empty).
INSERT INTO chatbot_kb (question, keywords, answer, audience)
SELECT * FROM (
    SELECT 'What is TrabaHanap?' AS q, 'what is trabahanap, about trabahanap, what is this site, what is this app' AS k,
           'TrabaHanap connects clients with verified local workers for home services like plumbing, electrical, carpentry, painting, cleaning and construction. Clients post jobs, matching workers get notified by SMS and in-app alerts, and both sides rate each other after the job.' AS a, 'all' AS au
    UNION ALL SELECT 'Is TrabaHanap free?', 'free, cost, fee, bayad, charge, subscription',
           'Yes. Creating an account, posting jobs and applying to jobs on TrabaHanap is free. The client and worker agree on the pay in the job request.', 'all'
    UNION ALL SELECT 'How do I get verified?', 'get verified, verification process, verified badge, how verify, upload id',
           'Upload a clear photo of a valid government ID on your Profile. An admin reviews it, usually within a day. Once approved you get the green **Verified** badge.', 'all'
    UNION ALL SELECT 'Why must workers be verified?', 'why verified, why verify, safety, safe, trust',
           'Only verified workers receive job matches. This protects clients who invite workers into their homes and keeps fake accounts out.', 'all'
    UNION ALL SELECT 'How does job matching work?', 'matching, how match, who gets notified, matched',
           'When a client posts a job, TrabaHanap finds workers who are **verified** and registered under the **same service category**, then notifies them by in-app alert and SMS.', 'all'
    UNION ALL SELECT 'How is the trust score computed?', 'trust score computed, how trust score, trust score work, how rating work',
           'Your trust score is the average of the star ratings (1 to 5) you received from completed jobs. Higher scores help you stand out.', 'all'
    UNION ALL SELECT 'How do I get paid?', 'paid, payment, sweldo, salary, how pay',
           'Payment is arranged directly between the client and the worker, based on the budget in the job request. TrabaHanap does not hold money.', 'all'
    UNION ALL SELECT 'What services are offered?', 'services offered, what services, categories, kind of work, type of work',
           'TrabaHanap covers Plumbing, Electrical, Carpentry, Painting, Cleaning and Construction. Admins can add more categories.', 'all'
    UNION ALL SELECT 'How do I contact support?', 'contact support, contact admin, customer service, support',
           'Use the [Report page](modules/shared/report.php) to send a message to the admin team. They will review it and get back to you.', 'all'
) seed
WHERE NOT EXISTS (SELECT 1 FROM chatbot_kb);

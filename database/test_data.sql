-- ============================================================================
-- TEST / SAMPLE REFERENCE DATA (Optional - Clearly Separated from Schema)
-- Based on University of Guelma - Department of Computer Science (3rd Year ISIL)
-- NOTE: Does NOT create any user accounts or hardcoded passwords.
--       Initialize Admin via frontend/setup.html, and create Student accounts
--       securely from the Admin Dashboard.
-- ============================================================================

USE `dss_specialization`;

-- ----------------------------------------------------------------------------
-- Sample University Specializations (P1 - P4 from Project Specification)
-- ----------------------------------------------------------------------------
INSERT INTO `specializations` (`code`, `name`, `description`, `department`, `min_gpa`, `required_background`, `career_prospects`, `is_available`) VALUES
('P1', 'Artificial Intelligence', 'Focuses on machine learning, deep learning, knowledge representation, natural language processing, and intelligent decision-making systems.', 'Computer Science', 12.00, 'Strong foundation in algorithms, linear algebra, probability, and Python/C++ programming.', 'AI Engineer, Machine Learning Researcher, NLP Specialist, Robotics Developer', 1),
('P2', 'Cybersecurity', 'Covers network security, cryptography, ethical hacking, secure software architecture, digital forensics, and risk governance.', 'Computer Science', 11.50, 'Solid understanding of operating systems, computer networks, and systems programming.', 'Security Analyst, Penetration Tester, SOC Engineer, Security Architect', 1),
('P3', 'Data Science', 'Emphasizes statistical modeling, big data engineering, data mining, predictive analytics, and large-scale visualization.', 'Computer Science', 11.50, 'Proficiency in databases, statistics, probability, and analytical programming.', 'Data Scientist, Data Engineer, Business Intelligence Analyst, Analytics Lead', 1),
('P4', 'Information Systems and Software Engineering', 'Concentrates on enterprise architecture, software design patterns, web/mobile engineering, databases, and IT project management.', 'Computer Science', 10.00, 'Competence in software modeling (UML), relational databases, and object-oriented programming.', 'Full-Stack Software Engineer, Systems Architect, Product Engineer, ERP Consultant', 1)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`),
  `department` = VALUES(`department`),
  `min_gpa` = VALUES(`min_gpa`),
  `required_background` = VALUES(`required_background`),
  `career_prospects` = VALUES(`career_prospects`),
  `is_available` = VALUES(`is_available`);

-- ----------------------------------------------------------------------------
-- Sample Academic Subjects (3rd Year Computer Science / ISIL)
-- Categories link relevant subjects to WSM criteria when configured.
-- ----------------------------------------------------------------------------
INSERT INTO `subjects` (`code`, `name`, `coefficient`, `category`, `description`) VALUES
('CS301', 'Algorithms and Data Structures II', 3.00, 'Programming', 'Advanced algorithmic problem solving, graph algorithms, and complexity analysis.'),
('CS302', 'Object-Oriented & Web Programming', 3.00, 'Programming', 'Software design principles, OOP, and full-stack web engineering.'),
('CS303', 'Probability and Statistics', 2.00, 'Mathematics', 'Statistical inference, distributions, hypothesis testing, and stochastic models.'),
('CS304', 'Linear Algebra and Optimization', 2.00, 'Mathematics', 'Vector spaces, eigenvalues, matrix decomposition, and numerical optimization.'),
('CS305', 'Database Management Systems', 3.00, 'Systems', 'Relational modeling, SQL optimization, transactions, and distributed databases.'),
('CS306', 'Computer Networks & Operating Systems', 2.00, 'Systems', 'Network protocols, OS concurrency, memory management, and system security basics.')
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `coefficient` = VALUES(`coefficient`),
  `category` = VALUES(`category`),
  `description` = VALUES(`description`);

-- ----------------------------------------------------------------------------
-- Sample Evaluation Criteria (From Project Specification Table)
-- Total weight = 0.20 + 0.15 + 0.20 + 0.20 + 0.10 + 0.15 = 1.00
-- ----------------------------------------------------------------------------
INSERT INTO `criteria` (`name`, `description`, `type`, `weight`, `linked_category`) VALUES
('Programming', 'Programming rigor and software implementation demand/fit.', 'benefit', 0.2000, 'Programming'),
('Mathematics', 'Mathematical, statistical, and analytical depth required/fit.', 'benefit', 0.1500, 'Mathematics'),
('Alignment with Student Competencies', 'How well the specialization aligns with core Computer Science competencies.', 'benefit', 0.2000, NULL),
('Career Opportunities', 'Job market demand, industry growth, and career versatility.', 'benefit', 0.2000, NULL),
('Difficulty', 'Overall workload and technical difficulty (1 = low, 10 = very high).', 'cost', 0.1000, NULL),
('Personal Interest', 'Student motivation and interest alignment with the specialization.', 'benefit', 0.1500, NULL)
ON DUPLICATE KEY UPDATE
  `description` = VALUES(`description`),
  `type` = VALUES(`type`),
  `weight` = VALUES(`weight`),
  `linked_category` = VALUES(`linked_category`);

-- ----------------------------------------------------------------------------
-- Sample Baseline Specialization Evaluations (Scale: 1 to 10)
-- ----------------------------------------------------------------------------
INSERT INTO `specialization_evaluations` (`specialization_id`, `criterion_id`, `score`, `notes`)
SELECT s.id, c.id, v.score, v.notes
FROM (
  SELECT 'P1' AS spec_code, 'Programming' AS crit_name, 9.00 AS score, 'Heavy Python/C++ algorithmic implementation' AS notes
  UNION ALL SELECT 'P1', 'Mathematics', 9.00, 'High linear algebra, calculus, and probability demand'
  UNION ALL SELECT 'P1', 'Alignment with Student Competencies', 8.00, 'Strong fit for analytical CS students'
  UNION ALL SELECT 'P1', 'Career Opportunities', 9.00, 'Rapidly growing AI/ML job market'
  UNION ALL SELECT 'P1', 'Difficulty', 9.00, 'High conceptual and mathematical rigor'
  UNION ALL SELECT 'P1', 'Personal Interest', 8.00, 'Baseline interest benchmark'

  UNION ALL SELECT 'P2', 'Programming', 7.50, 'Scripting, systems security, and secure coding'
  UNION ALL SELECT 'P2', 'Mathematics', 6.50, 'Applied cryptography and discrete math'
  UNION ALL SELECT 'P2', 'Alignment with Student Competencies', 7.50, 'Strong fit for networks/OS-oriented students'
  UNION ALL SELECT 'P2', 'Career Opportunities', 9.00, 'High industry demand for security engineers'
  UNION ALL SELECT 'P2', 'Difficulty', 8.00, 'Demanding breadth across systems and networks'
  UNION ALL SELECT 'P2', 'Personal Interest', 7.50, 'Baseline interest benchmark'

  UNION ALL SELECT 'P3', 'Programming', 8.00, 'Data pipelines, Python/R, and SQL workflows'
  UNION ALL SELECT 'P3', 'Mathematics', 8.50, 'Strong statistics and probabilistic modeling'
  UNION ALL SELECT 'P3', 'Alignment with Student Competencies', 8.00, 'Great fit for DB + math strengths'
  UNION ALL SELECT 'P3', 'Career Opportunities', 8.50, 'High demand across tech and enterprise analytics'
  UNION ALL SELECT 'P3', 'Difficulty', 7.50, 'Moderate-high statistical and engineering rigor'
  UNION ALL SELECT 'P3', 'Personal Interest', 7.50, 'Baseline interest benchmark'

  UNION ALL SELECT 'P4', 'Programming', 8.50, 'Full-stack, architecture, and software craftsmanship'
  UNION ALL SELECT 'P4', 'Mathematics', 5.50, 'Moderate formal methods; applied engineering focus'
  UNION ALL SELECT 'P4', 'Alignment with Student Competencies', 8.50, 'Directly builds on ISIL software engineering core'
  UNION ALL SELECT 'P4', 'Career Opportunities', 9.00, 'Broadest and most versatile software job market'
  UNION ALL SELECT 'P4', 'Difficulty', 6.00, 'Balanced difficulty and structured progression'
  UNION ALL SELECT 'P4', 'Personal Interest', 8.00, 'Baseline interest benchmark'
) AS v
JOIN `specializations` s ON s.code = v.spec_code
JOIN `criteria` c ON c.name = v.crit_name
ON DUPLICATE KEY UPDATE
  `score` = VALUES(`score`),
  `notes` = VALUES(`notes`);

/*
-- Database schema & sample data verified by Sherina21
===============================================================================
  PUSL2019 Information Management & Retrieval — Coursework C1
  Project : AI Project Tracker — AI Freelancing and Project Monitoring System
  DBMS    : Microsoft SQL Server (SSMS 22 / T-SQL)

  Includes:
    - 14 Normalized Tables (3NF) with PK, FK, UNIQUE, CHECK, DEFAULT constraints
    - 3 User-Defined Functions (fn_GetAssignmentProgress, fn_GetOutstandingBalance,
      fn_GetFreelancerAvgRating)
    - 3 Views (vw_ProjectTrackerSummary, vw_ManagerPlatformReport,
      vw_FreelancerServicesSummary)
    - 3 Triggers (trg_Assignment_SetProjectInProgress,
      trg_Task_SyncProjectCompletion, trg_Payment_CheckOverpayment)
    - 3 Stored Procedures (sp_AcceptProposal, sp_FindFreelancersBySkill,
      sp_GetOverdueProjectsReport, sp_GetPaymentTrendsReport — 4 clean SPs total)
    - 10+ meaningful sample records per table (including Cake Shop Chatbot demo)
===============================================================================
*/

SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
GO

IF DB_ID('AIProjectTrackerDB') IS NULL
BEGIN
    CREATE DATABASE AIProjectTrackerDB;
END
GO

USE AIProjectTrackerDB;
GO

/* ============================================================================
   1. CLEAN DROP (Reverse Dependency Order for Safe Re-Execution)
   ============================================================================ */
IF OBJECT_ID('dbo.sp_GetPaymentTrendsReport', 'P')    IS NOT NULL DROP PROCEDURE dbo.sp_GetPaymentTrendsReport;
IF OBJECT_ID('dbo.sp_GetOverdueProjectsReport', 'P')  IS NOT NULL DROP PROCEDURE dbo.sp_GetOverdueProjectsReport;
IF OBJECT_ID('dbo.sp_FindFreelancersBySkill', 'P')    IS NOT NULL DROP PROCEDURE dbo.sp_FindFreelancersBySkill;
IF OBJECT_ID('dbo.sp_AcceptProposal', 'P')            IS NOT NULL DROP PROCEDURE dbo.sp_AcceptProposal;
GO

IF OBJECT_ID('dbo.vw_FreelancerServicesSummary', 'V') IS NOT NULL DROP VIEW dbo.vw_FreelancerServicesSummary;
IF OBJECT_ID('dbo.vw_ManagerPlatformReport', 'V')     IS NOT NULL DROP VIEW dbo.vw_ManagerPlatformReport;
IF OBJECT_ID('dbo.vw_ProjectTrackerSummary', 'V')     IS NOT NULL DROP VIEW dbo.vw_ProjectTrackerSummary;
GO

IF OBJECT_ID('dbo.Complaints', 'U')           IS NOT NULL DROP TABLE dbo.Complaints;
IF OBJECT_ID('dbo.Reviews', 'U')              IS NOT NULL DROP TABLE dbo.Reviews;
IF OBJECT_ID('dbo.Payments', 'U')             IS NOT NULL DROP TABLE dbo.Payments;
IF OBJECT_ID('dbo.Tasks', 'U')                IS NOT NULL DROP TABLE dbo.Tasks;
IF OBJECT_ID('dbo.Assignments', 'U')          IS NOT NULL DROP TABLE dbo.Assignments;
IF OBJECT_ID('dbo.Proposals', 'U')            IS NOT NULL DROP TABLE dbo.Proposals;
IF OBJECT_ID('dbo.Project_Requirements', 'U') IS NOT NULL DROP TABLE dbo.Project_Requirements;
IF OBJECT_ID('dbo.Projects', 'U')             IS NOT NULL DROP TABLE dbo.Projects;
IF OBJECT_ID('dbo.AI_Services', 'U')          IS NOT NULL DROP TABLE dbo.AI_Services;
IF OBJECT_ID('dbo.Freelancer_Skills', 'U')    IS NOT NULL DROP TABLE dbo.Freelancer_Skills;
IF OBJECT_ID('dbo.AI_Skills', 'U')            IS NOT NULL DROP TABLE dbo.AI_Skills;
IF OBJECT_ID('dbo.Freelancers', 'U')          IS NOT NULL DROP TABLE dbo.Freelancers;
IF OBJECT_ID('dbo.Clients', 'U')              IS NOT NULL DROP TABLE dbo.Clients;
IF OBJECT_ID('dbo.Users', 'U')                IS NOT NULL DROP TABLE dbo.Users;
GO

IF OBJECT_ID('dbo.fn_GetFreelancerAvgRating', 'FN') IS NOT NULL DROP FUNCTION dbo.fn_GetFreelancerAvgRating;
IF OBJECT_ID('dbo.fn_GetOutstandingBalance', 'FN')  IS NOT NULL DROP FUNCTION dbo.fn_GetOutstandingBalance;
IF OBJECT_ID('dbo.fn_GetAssignmentProgress', 'FN')  IS NOT NULL DROP FUNCTION dbo.fn_GetAssignmentProgress;
GO

/* ============================================================================
   2. TABLES (DDL WITH CONSTRAINTS — 3NF)
   ============================================================================ */

-- 1. Users
CREATE TABLE dbo.Users (
    user_id        INT IDENTITY(1,1) NOT NULL,
    full_name      NVARCHAR(100)     NOT NULL,
    email          NVARCHAR(150)     NOT NULL,
    password_hash  NVARCHAR(255)     NOT NULL,
    role           NVARCHAR(20)      NOT NULL,
    account_status NVARCHAR(20)      NOT NULL CONSTRAINT DF_Users_Status DEFAULT 'Active',
    created_at     DATETIME2         NOT NULL CONSTRAINT DF_Users_CreatedAt DEFAULT SYSDATETIME(),

    CONSTRAINT PK_Users PRIMARY KEY (user_id),
    CONSTRAINT UQ_Users_Email UNIQUE (email),
    CONSTRAINT CK_Users_Role CHECK (role IN ('Client', 'Freelancer', 'Admin', 'Manager')),
    CONSTRAINT CK_Users_Status CHECK (account_status IN ('Active', 'Suspended'))
);
GO

-- 2. Clients
CREATE TABLE dbo.Clients (
    client_id    INT IDENTITY(1,1) NOT NULL,
    user_id      INT               NOT NULL,
    company_name NVARCHAR(120)     NOT NULL,
    industry     NVARCHAR(80)      NULL,
    location     NVARCHAR(100)     NULL,

    CONSTRAINT PK_Clients PRIMARY KEY (client_id),
    CONSTRAINT UQ_Clients_User UNIQUE (user_id),
    CONSTRAINT FK_Clients_Users FOREIGN KEY (user_id) REFERENCES dbo.Users(user_id)
);
GO

-- 3. Freelancers
CREATE TABLE dbo.Freelancers (
    freelancer_id    INT IDENTITY(1,1) NOT NULL,
    user_id          INT               NOT NULL,
    headline         NVARCHAR(150)     NOT NULL,
    bio              NVARCHAR(1000)    NULL,
    hourly_rate      DECIMAL(10,2)     NOT NULL CONSTRAINT DF_Freelancers_Rate DEFAULT 0.00,
    experience_years INT               NOT NULL CONSTRAINT DF_Freelancers_Exp DEFAULT 0,

    CONSTRAINT PK_Freelancers PRIMARY KEY (freelancer_id),
    CONSTRAINT UQ_Freelancers_User UNIQUE (user_id),
    CONSTRAINT CK_Freelancers_Rate CHECK (hourly_rate >= 0),
    CONSTRAINT CK_Freelancers_Exp CHECK (experience_years >= 0),
    CONSTRAINT FK_Freelancers_Users FOREIGN KEY (user_id) REFERENCES dbo.Users(user_id)
);
GO

-- 4. AI_Skills
CREATE TABLE dbo.AI_Skills (
    skill_id   INT IDENTITY(1,1) NOT NULL,
    skill_name NVARCHAR(100)     NOT NULL,
    category   NVARCHAR(80)      NOT NULL,

    CONSTRAINT PK_AI_Skills PRIMARY KEY (skill_id),
    CONSTRAINT UQ_AI_Skills_Name UNIQUE (skill_name)
);
GO

-- 5. Freelancer_Skills (M:N Bridge: Freelancers <-> AI_Skills)
CREATE TABLE dbo.Freelancer_Skills (
    freelancer_id     INT          NOT NULL,
    skill_id          INT          NOT NULL,
    proficiency_level NVARCHAR(20) NOT NULL CONSTRAINT DF_FreeSkill_Level DEFAULT 'Intermediate',

    CONSTRAINT PK_Freelancer_Skills PRIMARY KEY (freelancer_id, skill_id),
    CONSTRAINT CK_FreeSkill_Level CHECK (proficiency_level IN ('Beginner', 'Intermediate', 'Expert')),
    CONSTRAINT FK_FreeSkill_Freelancers FOREIGN KEY (freelancer_id) REFERENCES dbo.Freelancers(freelancer_id) ON DELETE CASCADE,
    CONSTRAINT FK_FreeSkill_Skills      FOREIGN KEY (skill_id)      REFERENCES dbo.AI_Skills(skill_id)
);
GO

-- 6. AI_Services (Services offered by Freelancers)
CREATE TABLE dbo.AI_Services (
    service_id          INT IDENTITY(1,1) NOT NULL,
    freelancer_id       INT               NOT NULL,
    skill_id            INT               NOT NULL,
    service_title       NVARCHAR(150)     NOT NULL,
    service_description NVARCHAR(1000)    NULL,
    base_price          DECIMAL(12,2)     NOT NULL,
    delivery_days       INT               NOT NULL,

    CONSTRAINT PK_AI_Services PRIMARY KEY (service_id),
    CONSTRAINT CK_AI_Services_Price CHECK (base_price > 0),
    CONSTRAINT CK_AI_Services_Days CHECK (delivery_days > 0),
    CONSTRAINT FK_Services_Freelancers FOREIGN KEY (freelancer_id) REFERENCES dbo.Freelancers(freelancer_id) ON DELETE CASCADE,
    CONSTRAINT FK_Services_Skills      FOREIGN KEY (skill_id)      REFERENCES dbo.AI_Skills(skill_id)
);
GO

-- 7. Projects
CREATE TABLE dbo.Projects (
    project_id  INT IDENTITY(1,1) NOT NULL,
    client_id   INT               NOT NULL,
    title       NVARCHAR(150)     NOT NULL,
    description NVARCHAR(2000)    NOT NULL,
    budget      DECIMAL(12,2)     NOT NULL,
    deadline    DATE              NOT NULL,
    status      NVARCHAR(20)      NOT NULL CONSTRAINT DF_Projects_Status DEFAULT 'Open',
    created_at  DATETIME2         NOT NULL CONSTRAINT DF_Projects_CreatedAt DEFAULT SYSDATETIME(),

    CONSTRAINT PK_Projects PRIMARY KEY (project_id),
    CONSTRAINT CK_Projects_Budget CHECK (budget > 0),
    CONSTRAINT CK_Projects_Status CHECK (status IN ('Open', 'In Progress', 'Completed', 'Cancelled')),
    CONSTRAINT FK_Projects_Clients FOREIGN KEY (client_id) REFERENCES dbo.Clients(client_id)
);
GO

-- 8. Project_Requirements (M:N Bridge: Projects <-> AI_Skills)
CREATE TABLE dbo.Project_Requirements (
    project_id     INT          NOT NULL,
    skill_id       INT          NOT NULL,
    required_level NVARCHAR(20) NOT NULL CONSTRAINT DF_ProjReq_Level DEFAULT 'Intermediate',

    CONSTRAINT PK_Project_Requirements PRIMARY KEY (project_id, skill_id),
    CONSTRAINT CK_ProjReq_Level CHECK (required_level IN ('Beginner', 'Intermediate', 'Expert')),
    CONSTRAINT FK_ProjReq_Projects FOREIGN KEY (project_id) REFERENCES dbo.Projects(project_id) ON DELETE CASCADE,
    CONSTRAINT FK_ProjReq_Skills   FOREIGN KEY (skill_id)   REFERENCES dbo.AI_Skills(skill_id)
);
GO

-- 9. Proposals (Freelancer bids for Open Projects)
CREATE TABLE dbo.Proposals (
    proposal_id   INT IDENTITY(1,1) NOT NULL,
    project_id    INT               NOT NULL,
    freelancer_id INT               NOT NULL,
    bid_amount    DECIMAL(12,2)     NOT NULL,
    delivery_days INT               NOT NULL,
    cover_note    NVARCHAR(1500)    NOT NULL,
    status        NVARCHAR(20)      NOT NULL CONSTRAINT DF_Proposals_Status DEFAULT 'Pending',
    submitted_at  DATETIME2         NOT NULL CONSTRAINT DF_Proposals_SubmittedAt DEFAULT SYSDATETIME(),

    CONSTRAINT PK_Proposals PRIMARY KEY (proposal_id),
    CONSTRAINT UQ_Proposals_Project_Freelancer UNIQUE (project_id, freelancer_id),
    CONSTRAINT CK_Proposals_Bid CHECK (bid_amount > 0),
    CONSTRAINT CK_Proposals_Days CHECK (delivery_days > 0),
    CONSTRAINT CK_Proposals_Status CHECK (status IN ('Pending', 'Accepted', 'Rejected')),
    CONSTRAINT FK_Proposals_Projects    FOREIGN KEY (project_id)    REFERENCES dbo.Projects(project_id) ON DELETE CASCADE,
    CONSTRAINT FK_Proposals_Freelancers FOREIGN KEY (freelancer_id) REFERENCES dbo.Freelancers(freelancer_id)
);
GO

-- 10. Assignments (Single winning contract per project)
CREATE TABLE dbo.Assignments (
    assignment_id  INT IDENTITY(1,1) NOT NULL,
    project_id     INT               NOT NULL,
    proposal_id    INT               NOT NULL,
    freelancer_id  INT               NOT NULL,
    accepted_price DECIMAL(12,2)     NOT NULL,
    status         NVARCHAR(20)      NOT NULL CONSTRAINT DF_Assignments_Status DEFAULT 'Active',
    assigned_at    DATETIME2         NOT NULL CONSTRAINT DF_Assignments_AssignedAt DEFAULT SYSDATETIME(),

    CONSTRAINT PK_Assignments PRIMARY KEY (assignment_id),
    CONSTRAINT UQ_Assignments_Project  UNIQUE (project_id),   -- Enforces at most 1 accepted proposal per project
    CONSTRAINT UQ_Assignments_Proposal UNIQUE (proposal_id),
    CONSTRAINT CK_Assignments_Price  CHECK (accepted_price > 0),
    CONSTRAINT CK_Assignments_Status CHECK (status IN ('Active', 'Completed', 'Cancelled')),
    CONSTRAINT FK_Assignments_Projects    FOREIGN KEY (project_id)    REFERENCES dbo.Projects(project_id),
    CONSTRAINT FK_Assignments_Proposals   FOREIGN KEY (proposal_id)   REFERENCES dbo.Proposals(proposal_id),
    CONSTRAINT FK_Assignments_Freelancers FOREIGN KEY (freelancer_id) REFERENCES dbo.Freelancers(freelancer_id)
);
GO

-- 11. Tasks (Milestones / tasks tracked inside an Assignment)
CREATE TABLE dbo.Tasks (
    task_id       INT IDENTITY(1,1) NOT NULL,
    assignment_id INT               NOT NULL,
    title         NVARCHAR(150)     NOT NULL,
    description   NVARCHAR(1000)    NULL,
    due_date      DATE              NOT NULL,
    status        NVARCHAR(20)      NOT NULL CONSTRAINT DF_Tasks_Status DEFAULT 'Pending',
    completed_at  DATETIME2         NULL,

    CONSTRAINT PK_Tasks PRIMARY KEY (task_id),
    CONSTRAINT CK_Tasks_Status CHECK (status IN ('Pending', 'In Progress', 'Completed')),
    CONSTRAINT FK_Tasks_Assignments FOREIGN KEY (assignment_id) REFERENCES dbo.Assignments(assignment_id) ON DELETE CASCADE
);
GO

-- 12. Payments (Recorded by Clients against an Assignment)
CREATE TABLE dbo.Payments (
    payment_id     INT IDENTITY(1,1) NOT NULL,
    assignment_id  INT               NOT NULL,
    client_id      INT               NOT NULL,
    amount         DECIMAL(12,2)     NOT NULL,
    payment_date   DATE              NOT NULL CONSTRAINT DF_Payments_Date DEFAULT CAST(GETDATE() AS DATE),
    payment_method NVARCHAR(40)      NOT NULL,
    reference_no   NVARCHAR(80)      NULL,
    status         NVARCHAR(20)      NOT NULL CONSTRAINT DF_Payments_Status DEFAULT 'Completed',

    CONSTRAINT PK_Payments PRIMARY KEY (payment_id),
    CONSTRAINT CK_Payments_Amount CHECK (amount > 0),
    CONSTRAINT CK_Payments_Method CHECK (payment_method IN ('Bank Transfer', 'Card', 'Online Wallet', 'Cash')),
    CONSTRAINT CK_Payments_Status CHECK (status IN ('Completed', 'Pending')),
    CONSTRAINT FK_Payments_Assignments FOREIGN KEY (assignment_id) REFERENCES dbo.Assignments(assignment_id),
    CONSTRAINT FK_Payments_Clients     FOREIGN KEY (client_id)     REFERENCES dbo.Clients(client_id)
);
GO

-- 13. Reviews (Post-completion ratings: max 1 per reviewer per assignment)
CREATE TABLE dbo.Reviews (
    review_id        INT IDENTITY(1,1) NOT NULL,
    assignment_id    INT               NOT NULL,
    reviewer_user_id INT               NOT NULL,
    reviewee_user_id INT               NOT NULL,
    rating           INT               NOT NULL,
    comment          NVARCHAR(1000)    NOT NULL,
    created_at       DATETIME2         NOT NULL CONSTRAINT DF_Reviews_CreatedAt DEFAULT SYSDATETIME(),

    CONSTRAINT PK_Reviews PRIMARY KEY (review_id),
    CONSTRAINT UQ_Reviews_OnePerUser UNIQUE (assignment_id, reviewer_user_id),
    CONSTRAINT CK_Reviews_Rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT CK_Reviews_DistinctUsers CHECK (reviewer_user_id <> reviewee_user_id),
    CONSTRAINT FK_Reviews_Assignments FOREIGN KEY (assignment_id)    REFERENCES dbo.Assignments(assignment_id),
    CONSTRAINT FK_Reviews_Reviewer    FOREIGN KEY (reviewer_user_id) REFERENCES dbo.Users(user_id),
    CONSTRAINT FK_Reviews_Reviewee    FOREIGN KEY (reviewee_user_id) REFERENCES dbo.Users(user_id)
);
GO

-- 14. Complaints (Disputes/issues handled by Admin Staff)
CREATE TABLE dbo.Complaints (
    complaint_id     INT IDENTITY(1,1) NOT NULL,
    filed_by_user_id INT               NOT NULL,
    project_id       INT               NULL,
    subject          NVARCHAR(150)     NOT NULL,
    description      NVARCHAR(1500)    NOT NULL,
    status           NVARCHAR(20)      NOT NULL CONSTRAINT DF_Complaints_Status DEFAULT 'Open',
    resolution_note  NVARCHAR(1000)    NULL,
    created_at       DATETIME2         NOT NULL CONSTRAINT DF_Complaints_CreatedAt DEFAULT SYSDATETIME(),

    CONSTRAINT PK_Complaints PRIMARY KEY (complaint_id),
    CONSTRAINT CK_Complaints_Status CHECK (status IN ('Open', 'In Review', 'Resolved')),
    CONSTRAINT FK_Complaints_Users    FOREIGN KEY (filed_by_user_id) REFERENCES dbo.Users(user_id),
    CONSTRAINT FK_Complaints_Projects FOREIGN KEY (project_id)       REFERENCES dbo.Projects(project_id)
);
GO

/* ============================================================================
   3. USER-DEFINED FUNCTIONS (UDFs)
   ============================================================================ */

-- UDF 1: Calculate completion percentage (0 if no tasks; rounded e.g. 2/3 -> 67)
CREATE FUNCTION dbo.fn_GetAssignmentProgress (@assignment_id INT)
RETURNS INT
AS
BEGIN
    DECLARE @total_tasks INT = 0;
    DECLARE @completed_tasks INT = 0;

    SELECT
        @total_tasks = COUNT(*),
        @completed_tasks = SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END)
    FROM dbo.Tasks
    WHERE assignment_id = @assignment_id;

    IF @total_tasks IS NULL OR @total_tasks = 0
        RETURN 0;

    RETURN CAST(ROUND((@completed_tasks * 100.0) / @total_tasks, 0) AS INT);
END;
GO

-- UDF 2: Calculate remaining balance = accepted_price - SUM(completed payments)
CREATE FUNCTION dbo.fn_GetOutstandingBalance (@assignment_id INT)
RETURNS DECIMAL(12,2)
AS
BEGIN
    DECLARE @accepted_price DECIMAL(12,2) = 0.00;
    DECLARE @total_paid DECIMAL(12,2) = 0.00;

    SELECT @accepted_price = accepted_price
    FROM dbo.Assignments
    WHERE assignment_id = @assignment_id;

    IF @accepted_price IS NULL
        RETURN 0.00;

    SELECT @total_paid = ISNULL(SUM(amount), 0.00)
    FROM dbo.Payments
    WHERE assignment_id = @assignment_id
      AND status = 'Completed';

    RETURN @accepted_price - @total_paid;
END;
GO

-- UDF 3: Calculate average rating received by a freelancer
CREATE FUNCTION dbo.fn_GetFreelancerAvgRating (@freelancer_id INT)
RETURNS DECIMAL(3,2)
AS
BEGIN
    DECLARE @avg_rating DECIMAL(3,2);

    SELECT @avg_rating = CAST(AVG(CAST(r.rating AS DECIMAL(3,2))) AS DECIMAL(3,2))
    FROM dbo.Reviews r
    INNER JOIN dbo.Freelancers f ON r.reviewee_user_id = f.user_id
    WHERE f.freelancer_id = @freelancer_id;

    RETURN ISNULL(@avg_rating, 0.00);
END;
GO

/* ============================================================================
   4. TRIGGERS (Automated Status & Financial Integrity — Zero Duplicate Updates)
   ============================================================================ */

-- Trigger 1: When an Assignment is inserted, automatically mark Project 'In Progress'
CREATE TRIGGER dbo.trg_Assignment_SetProjectInProgress
ON dbo.Assignments
AFTER INSERT
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE p
    SET p.status = 'In Progress'
    FROM dbo.Projects p
    INNER JOIN INSERTED i ON p.project_id = i.project_id
    WHERE p.status = 'Open';
END;
GO

-- Trigger 2: When Tasks change, auto-sync Assignment & Project completion status
CREATE TRIGGER dbo.trg_Task_SyncProjectCompletion
ON dbo.Tasks
AFTER INSERT, UPDATE, DELETE
AS
BEGIN
    SET NOCOUNT ON;

    ;WITH AffectedAssignments AS (
        SELECT assignment_id FROM INSERTED
        UNION
        SELECT assignment_id FROM DELETED
    ),
    TaskStats AS (
        SELECT
            a.assignment_id,
            a.project_id,
            a.status AS current_assignment_status,
            COUNT(t.task_id) AS total_tasks,
            SUM(CASE WHEN t.status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks
        FROM dbo.Assignments a
        INNER JOIN AffectedAssignments aa ON a.assignment_id = aa.assignment_id
        LEFT JOIN dbo.Tasks t ON a.assignment_id = t.assignment_id
        WHERE a.status <> 'Cancelled'
        GROUP BY a.assignment_id, a.project_id, a.status
    )
    UPDATE a
    SET a.status = CASE
        WHEN ts.total_tasks > 0 AND ts.completed_tasks = ts.total_tasks THEN 'Completed'
        ELSE 'Active'
    END
    FROM dbo.Assignments a
    INNER JOIN TaskStats ts ON a.assignment_id = ts.assignment_id;

    UPDATE p
    SET p.status = CASE
        WHEN a.status = 'Completed' THEN 'Completed'
        ELSE 'In Progress'
    END
    FROM dbo.Projects p
    INNER JOIN dbo.Assignments a ON p.project_id = a.project_id
    INNER JOIN (
        SELECT assignment_id FROM INSERTED
        UNION
        SELECT assignment_id FROM DELETED
    ) aa ON a.assignment_id = aa.assignment_id
    WHERE a.status <> 'Cancelled';
END;
GO

-- Trigger 3: Prevent total recorded payments from exceeding accepted_price
CREATE TRIGGER dbo.trg_Payment_CheckOverpayment
ON dbo.Payments
AFTER INSERT, UPDATE
AS
BEGIN
    SET NOCOUNT ON;

    IF EXISTS (
        SELECT 1
        FROM dbo.Payments p
        INNER JOIN dbo.Assignments a ON p.assignment_id = a.assignment_id
        WHERE p.assignment_id IN (SELECT DISTINCT assignment_id FROM INSERTED)
          AND p.status = 'Completed'
        GROUP BY p.assignment_id, a.accepted_price
        HAVING SUM(p.amount) > a.accepted_price
    )
    BEGIN
        RAISERROR('Overpayment blocked: Total payments cannot exceed the accepted proposal price.', 16, 1);
        ROLLBACK TRANSACTION;
        RETURN;
    END
END;
GO

/* ============================================================================
   5. VIEWS
   ============================================================================ */

-- View 1: Unified Project Tracker Summary (Powers Dashboard, Browse, & Project Details)
CREATE VIEW dbo.vw_ProjectTrackerSummary
AS
SELECT
    p.project_id,
    p.title,
    p.description,
    p.budget,
    p.deadline,
    p.status AS project_status,
    p.created_at,
    c.client_id,
    c.company_name,
    c.location AS client_location,
    cu.user_id AS client_user_id,
    cu.full_name AS client_contact_name,
    a.assignment_id,
    a.accepted_price,
    a.status AS assignment_status,
    a.assigned_at,
    f.freelancer_id,
    fu.user_id AS freelancer_user_id,
    fu.full_name AS freelancer_name,
    f.headline AS freelancer_headline,
    (SELECT COUNT(*) FROM dbo.Proposals pr WHERE pr.project_id = p.project_id) AS proposal_count,
    (SELECT COUNT(*) FROM dbo.Tasks t WHERE t.assignment_id = a.assignment_id) AS total_tasks,
    (SELECT COUNT(*) FROM dbo.Tasks t WHERE t.assignment_id = a.assignment_id AND t.status = 'Completed') AS completed_tasks,
    CASE
        WHEN a.assignment_id IS NULL THEN 0
        ELSE dbo.fn_GetAssignmentProgress(a.assignment_id)
    END AS progress_percent,
    ISNULL((
        SELECT SUM(pay.amount)
        FROM dbo.Payments pay
        WHERE pay.assignment_id = a.assignment_id AND pay.status = 'Completed'
    ), 0.00) AS total_paid,
    CASE
        WHEN a.assignment_id IS NULL THEN 0.00
        ELSE dbo.fn_GetOutstandingBalance(a.assignment_id)
    END AS outstanding_balance,
    CASE
        WHEN p.deadline < CAST(GETDATE() AS DATE) AND p.status IN ('Open', 'In Progress') THEN 1
        ELSE 0
    END AS is_overdue
FROM dbo.Projects p
INNER JOIN dbo.Clients c  ON p.client_id = c.client_id
INNER JOIN dbo.Users cu   ON c.user_id = cu.user_id
LEFT JOIN dbo.Assignments a  ON p.project_id = a.project_id
LEFT JOIN dbo.Freelancers f  ON a.freelancer_id = f.freelancer_id
LEFT JOIN dbo.Users fu       ON f.user_id = fu.user_id;
GO

-- View 2: Manager Platform Report (Aggregates by Project Status + Overdue + Revenue)
CREATE VIEW dbo.vw_ManagerPlatformReport
AS
SELECT
    v.project_status,
    COUNT(*) AS project_count,
    SUM(v.is_overdue) AS overdue_count,
    SUM(v.budget) AS total_posted_budget,
    SUM(ISNULL(v.accepted_price, 0.00)) AS total_contract_value,
    SUM(v.total_paid) AS total_collected,
    SUM(v.outstanding_balance) AS total_outstanding
FROM dbo.vw_ProjectTrackerSummary v
GROUP BY v.project_status;
GO

-- View 3: Freelancer Summary (Skills, Services, Ratings, Assignments)
CREATE VIEW dbo.vw_FreelancerServicesSummary
AS
SELECT
    f.freelancer_id,
    u.user_id,
    u.full_name,
    u.email,
    f.headline,
    f.hourly_rate,
    f.experience_years,
    dbo.fn_GetFreelancerAvgRating(f.freelancer_id) AS avg_rating,
    (SELECT COUNT(*) FROM dbo.Freelancer_Skills fs WHERE fs.freelancer_id = f.freelancer_id) AS skill_count,
    (SELECT COUNT(*) FROM dbo.AI_Services s WHERE s.freelancer_id = f.freelancer_id) AS service_count,
    (SELECT COUNT(*) FROM dbo.Assignments a WHERE a.freelancer_id = f.freelancer_id) AS total_assignments
FROM dbo.Freelancers f
INNER JOIN dbo.Users u ON f.user_id = u.user_id
WHERE u.account_status = 'Active';
GO

/* ============================================================================
   6. STORED PROCEDURES
   ============================================================================ */

-- SP 1: Client accepts one proposal -> updates Proposals & creates Assignment
-- (Projects.status is updated exclusively by trg_Assignment_SetProjectInProgress)
CREATE PROCEDURE dbo.sp_AcceptProposal
    @proposal_id      INT,
    @acting_client_id INT
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @project_id INT;
    DECLARE @freelancer_id INT;
    DECLARE @bid_amount DECIMAL(12,2);
    DECLARE @owner_client_id INT;
    DECLARE @project_status NVARCHAR(20);

    SELECT
        @project_id      = pr.project_id,
        @freelancer_id   = pr.freelancer_id,
        @bid_amount      = pr.bid_amount,
        @owner_client_id = p.client_id,
        @project_status  = p.status
    FROM dbo.Proposals pr
    INNER JOIN dbo.Projects p ON pr.project_id = p.project_id
    WHERE pr.proposal_id = @proposal_id;

    IF @project_id IS NULL
    BEGIN
        RAISERROR('Proposal not found.', 16, 1);
        RETURN;
    END

    IF @owner_client_id <> @acting_client_id
    BEGIN
        RAISERROR('Only the client who posted this project can accept a proposal.', 16, 1);
        RETURN;
    END

    IF @project_status <> 'Open' OR EXISTS (SELECT 1 FROM dbo.Assignments WHERE project_id = @project_id)
    BEGIN
        RAISERROR('This project already has an accepted proposal or is no longer Open.', 16, 1);
        RETURN;
    END

    BEGIN TRANSACTION;

        UPDATE dbo.Proposals
        SET status = CASE WHEN proposal_id = @proposal_id THEN 'Accepted' ELSE 'Rejected' END
        WHERE project_id = @project_id;

        INSERT INTO dbo.Assignments (project_id, proposal_id, freelancer_id, accepted_price, status)
        VALUES (@project_id, @proposal_id, @freelancer_id, @bid_amount, 'Active');

    COMMIT TRANSACTION;
END;
GO

-- SP 2: Retrieve Freelancers by Required AI Skill (optional filter)
CREATE PROCEDURE dbo.sp_FindFreelancersBySkill
    @skill_id INT = NULL
AS
BEGIN
    SET NOCOUNT ON;

    SELECT DISTINCT
        v.freelancer_id,
        v.user_id,
        v.full_name,
        v.headline,
        v.hourly_rate,
        v.experience_years,
        v.avg_rating,
        v.skill_count,
        v.service_count,
        v.total_assignments
    FROM dbo.vw_FreelancerServicesSummary v
    LEFT JOIN dbo.Freelancer_Skills fs ON v.freelancer_id = fs.freelancer_id
    WHERE (@skill_id IS NULL OR fs.skill_id = @skill_id)
    ORDER BY v.avg_rating DESC, v.total_assignments DESC;
END;
GO

-- SP 3: Manager Report — Overdue Projects
CREATE PROCEDURE dbo.sp_GetOverdueProjectsReport
    @status_filter NVARCHAR(20) = NULL
AS
BEGIN
    SET NOCOUNT ON;

    SELECT
        project_id,
        title,
        company_name,
        freelancer_name,
        project_status,
        deadline,
        DATEDIFF(DAY, deadline, CAST(GETDATE() AS DATE)) AS days_overdue,
        ISNULL(accepted_price, budget) AS contract_or_budget,
        progress_percent,
        outstanding_balance
    FROM dbo.vw_ProjectTrackerSummary
    WHERE is_overdue = 1
      AND (@status_filter IS NULL OR @status_filter = '' OR project_status = @status_filter)
    ORDER BY days_overdue DESC;
END;
GO

-- SP 4: Manager Report — Monthly Payment Trends
CREATE PROCEDURE dbo.sp_GetPaymentTrendsReport
    @months_back INT = 6
AS
BEGIN
    SET NOCOUNT ON;

    SELECT
        FORMAT(pay.payment_date, 'yyyy-MM') AS payment_month,
        COUNT(*) AS payment_count,
        SUM(pay.amount) AS total_received,
        AVG(pay.amount) AS avg_payment
    FROM dbo.Payments pay
    WHERE pay.status = 'Completed'
      AND pay.payment_date >= DATEADD(MONTH, -@months_back, CAST(GETDATE() AS DATE))
    GROUP BY FORMAT(pay.payment_date, 'yyyy-MM')
    ORDER BY payment_month ASC;
END;
GO

/* ============================================================================
   7. SAMPLE SEED DATA (10+ MEANINGFUL RECORDS PER TABLE)
   Demo Password for all accounts: demo123
   ============================================================================ */

-- 22 Users: 1-10 Clients, 11-20 Freelancers, 21 Admin, 22 Manager
INSERT INTO dbo.Users (full_name, email, password_hash, role, account_status)
VALUES
    -- Clients (1-10)
    (N'Nimali Fernando',    N'cakeshop@example.com',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Rohan Jayawardena',  N'technova@example.com',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Dilshan Perera',     N'ceylonmed@example.com',   N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Sajini Wickrama',    N'lankamart@example.com',   N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Harsha Bandara',     N'greenagro@example.com',   N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Meera Rajapaksa',    N'serendibtour@example.com',N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Nuwan Senanayake',   N'finpay@example.com',      N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Thilini Gunasekara', N'eduspark@example.com',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Ashan De Silva',     N'swiftlogix@example.com',  N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),
    (N'Kavindi Ranasinghe', N'kandygems@example.com',   N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Client', N'Active'),

    -- Freelancers (11-20)
    (N'Amaya Perera',       N'amaya.ai@example.com',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Kasun Silva',        N'kasun.ml@example.com',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Tharindu Jayasinghe',N'tharindu.cv@example.com', N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Dinithi Kumari',     N'dinithi.ds@example.com',  N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Chamath Wijesinghe', N'chamath.llm@example.com', N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Sanduni Rathnayake', N'sanduni.nlp@example.com', N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Isuru Madushan',     N'isuru.dl@example.com',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Piumi Abeysekera',   N'piumi.bi@example.com',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Malith Rodrigo',     N'malith.mlops@example.com',N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),
    (N'Hiruni Samarasinghe',N'hiruni.ai@example.com',   N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Freelancer', N'Active'),

    -- Admin & Manager (21-22)
    (N'System Admin',       N'admin@aitracker.lk',      N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Admin',   N'Active'),
    (N'Operations Manager', N'manager@aitracker.lk',    N'$2y$10$flQUFOt68bR8DUogQAWqKOhc3nB45mgMILXfszJiJoVU2ZXBio/yi', N'Manager', N'Active');
GO

-- 10 Clients
INSERT INTO dbo.Clients (user_id, company_name, industry, location)
VALUES
    (1,  N'Sweet Crumb Cake Shop', N'Food & Bakery',         N'Colombo'),
    (2,  N'TechNova Analytics',    N'Software & BI',         N'Kandy'),
    (3,  N'CeylonMed Diagnostics', N'Healthcare',            N'Colombo'),
    (4,  N'LankaMart E-Commerce',  N'Retail & E-Commerce',   N'Galle'),
    (5,  N'GreenAgro Farms',       N'Agriculture',           N'Kurunegala'),
    (6,  N'Serendib Tours',        N'Travel & Hospitality',  N'Negombo'),
    (7,  N'FinPay Lanka',          N'FinTech',               N'Colombo'),
    (8,  N'EduSpark Academy',      N'EdTech',                N'Matara'),
    (9,  N'SwiftLogix Couriers',   N'Logistics',             N'Gampaha'),
    (10, N'Kandy Gems & Crafts',   N'Luxury Retail',         N'Kandy');
GO

-- 10 Freelancers
INSERT INTO dbo.Freelancers (user_id, headline, bio, hourly_rate, experience_years)
VALUES
    (11, N'NLP & Chatbot Engineer',            N'Builds customer-support chatbots and conversational AI workflows.', 3500.00, 3),
    (12, N'Machine Learning & Forecasting Pro',N'Experienced in demand forecasting, scikit-learn, and regression.', 4000.00, 4),
    (13, N'Computer Vision Specialist',        N'Object detection, medical imaging, and quality inspection AI.',  4500.00, 5),
    (14, N'Data Analytics & BI Engineer',      N'Turns raw operational data into predictive SQL/PowerBI insights.', 3200.00, 3),
    (15, N'Generative AI & LLM Architect',     N'RAG pipelines, prompt engineering, and custom AI assistants.',    5000.00, 4),
    (16, N'Sentiment & Text Mining Analyst',   N'Social listening, customer feedback classification, and NLP.',   3000.00, 2),
    (17, N'Deep Learning Researcher',          N'PyTorch and TensorFlow neural networks for audio and vision.',   4800.00, 5),
    (18, N'Recommendation Systems Developer',  N'Personalized product and course recommendation engines.',       3600.00, 3),
    (19, N'MLOps & Model Deployment Lead',     N'FastAPI, Docker, and scalable production AI pipelines.',       4200.00, 4),
    (20, N'Applied AI & Automation Engineer',  N'End-to-end AI workflow automation for SMEs.',                  3400.00, 2);
GO

-- 12 AI Skills
INSERT INTO dbo.AI_Skills (skill_name, category)
VALUES
    (N'Chatbot Development',         N'Natural Language Processing'),
    (N'Natural Language Processing', N'Natural Language Processing'),
    (N'Generative AI / LLMs',        N'Generative AI'),
    (N'Machine Learning',            N'Machine Learning'),
    (N'Deep Learning',               N'Deep Learning'),
    (N'Computer Vision',             N'Computer Vision'),
    (N'Data Analytics',              N'Data Science'),
    (N'Sentiment Analysis',          N'Natural Language Processing'),
    (N'Python & TensorFlow',         N'Deep Learning'),
    (N'Recommendation Systems',      N'Machine Learning'),
    (N'Fraud Detection ML',          N'Machine Learning'),
    (N'Time-Series Forecasting',     N'Data Science');
GO

-- 20 Freelancer_Skills
INSERT INTO dbo.Freelancer_Skills (freelancer_id, skill_id, proficiency_level)
VALUES
    (1, 1, N'Expert'),       (1, 2, N'Expert'),       (1, 3, N'Intermediate'),
    (2, 4, N'Expert'),       (2, 12, N'Expert'),      (2, 7, N'Intermediate'),
    (3, 6, N'Expert'),       (3, 5, N'Expert'),
    (4, 7, N'Expert'),       (4, 12, N'Intermediate'),
    (5, 3, N'Expert'),       (5, 1, N'Intermediate'),
    (6, 2, N'Expert'),       (6, 8, N'Expert'),
    (7, 5, N'Expert'),       (7, 9, N'Expert'),
    (8, 10, N'Expert'),      (8, 4, N'Intermediate'),
    (9, 4, N'Expert'),       (10, 1, N'Intermediate');
GO

-- 12 AI_Services
INSERT INTO dbo.AI_Services (freelancer_id, skill_id, service_title, service_description, base_price, delivery_days)
VALUES
    (1,  1,  N'Custom Retail Support Chatbot',     N'WhatsApp/Web FAQ & order-status chatbot setup.',       42000.00, 14),
    (1,  2,  N'Multilingual Intent Classifier',    N'English & Sinhala customer query routing model.',     38000.00, 10),
    (2,  12, N'Weekly Sales & Stock Forecasting',  N'Time-series ML forecast pipeline with CSV/SQL export.',55000.00, 15),
    (3,  6,  N'Defect Detection Vision Model',     N'Camera-based product quality inspection using YOLO.', 75000.00, 21),
    (4,  7,  N'Executive KPI & Churn Dashboard',   N'Customer churn modeling and visual BI summary.',      35000.00, 10),
    (5,  3,  N'Private Document RAG Assistant',    N'Chat with company PDFs using vector search & LLMs.',  65000.00, 14),
    (6,  8,  N'Review & Social Sentiment Monitor', N'Automated positive/negative feedback scoring.',       28000.00, 7),
    (7,  9,  N'Custom CNN Image Classifier',       N'TensorFlow image classification trained on your data.',60000.00, 18),
    (8,  10, N'E-Commerce Product Recommender',    N'Collaborative filtering engine for online stores.',   50000.00, 14),
    (9,  11, N'Transaction Anomaly Detector',      N'Real-time fraud scoring API for payment apps.',       80000.00, 20),
    (10, 1,  N'Lead Capture Booking Bot',          N'Automated appointment booking chatbot for SMEs.',     30000.00, 10),
    (2,  4,  N'Customer Segmentation Clustering',  N'K-Means customer grouping for targeted marketing.',   32000.00, 9);
GO

-- 12 Projects (Project 1 = Cake Shop Chatbot Rs. 50,000; includes Completed, Overdue, & Open)
INSERT INTO dbo.Projects (client_id, title, description, budget, deadline, status)
VALUES
    (1,  N'Customer-Support Chatbot for Cake Shop',  N'Build an AI chatbot to answer custom cake orders, prices, flavors, and delivery hours.', 50000.00, DATEADD(DAY, 14,  CAST(GETDATE() AS DATE)), N'Open'),
    (2,  N'Retail Sales Forecasting Model',          N'Time-series ML model to predict weekly store inventory demand.',                           65000.00, DATEADD(DAY, -30, CAST(GETDATE() AS DATE)), N'Open'),
    (3,  N'X-Ray Pneumonia Screening Prototype',     N'Deep learning computer vision classifier for chest X-ray triage.',                       90000.00, DATEADD(DAY, -20, CAST(GETDATE() AS DATE)), N'Open'),
    (4,  N'Personalized Product Recommendations',    N'Recommend related items at checkout based on shopping cart history.',                    55000.00, DATEADD(DAY, -15, CAST(GETDATE() AS DATE)), N'Open'),
    (6,  N'Tour Review Sentiment Analyzer',          N'Classify traveler feedback into positive, neutral, and negative themes.',                35000.00, DATEADD(DAY, -12, CAST(GETDATE() AS DATE)), N'Open'),
    (8,  N'Student Quiz Auto-Hint LLM Assistant',    N'Generative AI tutor that gives step-by-step hints without leaking answers.',            60000.00, DATEADD(DAY, -8,  CAST(GETDATE() AS DATE)), N'Open'),
    (7,  N'Card Fraud Anomaly Detection API',        N'Detect suspicious mobile wallet transactions in under 200ms.',                           85000.00, DATEADD(DAY, -5,  CAST(GETDATE() AS DATE)), N'Open'), -- Overdue!
    (5,  N'Leaf Disease Vision Classifier',          N'Mobile-friendly image classifier to detect crop leaf blight early.',                     70000.00, DATEADD(DAY, -9,  CAST(GETDATE() AS DATE)), N'Open'), -- Overdue!
    (9,  N'Parcel Delivery ETA Predictor',           N'Regression model predicting courier arrival windows from route traffic.',                48000.00, DATEADD(DAY, 10,  CAST(GETDATE() AS DATE)), N'Open'),
    (10, N'Gemstone Authenticity Image Tagging',     N'Deep learning image tagging for catalogued sapphires and rubies.',                       72000.00, DATEADD(DAY, 18,  CAST(GETDATE() AS DATE)), N'Open'),
    (4,  N'Voice-to-Text Support Ticket Tagger',     N'NLP classifier routing call transcripts to billing or delivery teams.',                  40000.00, DATEADD(DAY, 25,  CAST(GETDATE() AS DATE)), N'Open'), -- Remains Open
    (2,  N'HR Policy Document RAG Assistant',        N'Internal GenAI chatbot answering employee handbook questions.',                          58000.00, DATEADD(DAY, 30,  CAST(GETDATE() AS DATE)), N'Open'); -- Remains Open
GO

-- 18 Project_Requirements
INSERT INTO dbo.Project_Requirements (project_id, skill_id, required_level)
VALUES
    (1, 1, N'Expert'),       (1, 2, N'Intermediate'),
    (2, 4, N'Expert'),       (2, 12, N'Expert'),
    (3, 6, N'Expert'),       (3, 5, N'Expert'),
    (4, 10, N'Expert'),
    (5, 8, N'Expert'),       (5, 2, N'Intermediate'),
    (6, 3, N'Expert'),       (6, 1, N'Intermediate'),
    (7, 11, N'Expert'),      (7, 4, N'Expert'),
    (8, 6, N'Expert'),       (8, 9, N'Intermediate'),
    (9, 4, N'Intermediate'), (9, 7, N'Intermediate'),
    (10, 5, N'Expert'),
    (11, 2, N'Intermediate'),
    (12, 3, N'Expert');
GO

-- 16 Proposals (Project 1 has 2 proposals: Rs. 45,000 Accepted & Rs. 52,000 Rejected)
INSERT INTO dbo.Proposals (project_id, freelancer_id, bid_amount, delivery_days, cover_note, status)
VALUES
    (1,  1, 45000.00, 12, N'I will build a cake-shop FAQ & order-tracking chatbot with Dialogflow/LLM and web widget.', N'Accepted'),
    (1,  5, 52000.00, 14, N'I propose a custom RAG chatbot trained on your menu PDF and order spreadsheet.',            N'Rejected'),
    (2,  2, 62000.00, 14, N'Delivered 5+ retail forecasting models with weekly automated SQL reports.',                N'Accepted'),
    (2,  4, 64000.00, 16, N'Can build forecasting dashboard with interactive trend charts.',                            N'Rejected'),
    (3,  3, 85000.00, 20, N'Medical imaging CNN pipeline with precision/recall evaluation report.',                     N'Accepted'),
    (4,  8, 52000.00, 14, N'Hybrid collaborative + content recommendation API for checkout upsells.',                 N'Accepted'),
    (5,  6, 33000.00, 10, N'Fine-tuned transformer sentiment classifier for hospitality reviews.',                      N'Accepted'),
    (6,  5, 58000.00, 14, N'Guardrailed LLM tutor providing hints mapped to your syllabus.',                          N'Accepted'),
    (7,  9, 82000.00, 18, N'Low-latency Isolation Forest & XGBoost fraud API.',                                       N'Accepted'),
    (8,  7, 68000.00, 16, N'ResNet-based mobile leaf classifier exported to ONNX.',                                   N'Accepted'),
    (9,  2, 46000.00, 12, N'Gradient boosted ETA model using historical dispatch logs.',                              N'Accepted'),
    (10, 3, 70000.00, 15, N'Custom vision tagging pipeline for high-resolution gem photos.',                          N'Accepted'),
    (11, 6, 38000.00, 10, N'Ready to start NLP ticket tagging immediately.',                                          N'Pending'),
    (11, 1, 39500.00, 11, N'Can deliver multi-class ticket routing with 92%+ accuracy.',                              N'Pending'),
    (12, 5, 55000.00, 12, N'Private document RAG assistant with citations for HR policies.',                          N'Pending'),
    (12, 10,56000.00, 14, N'Simple web chat UI backed by vector search for HR team.',                                 N'Pending');
GO

-- 10 Assignments (Triggers automatically set Projects 1-10 to 'In Progress')
INSERT INTO dbo.Assignments (project_id, proposal_id, freelancer_id, accepted_price, status)
VALUES
    (1,  1,  1, 45000.00, N'Active'), -- Cake Shop Chatbot (Proposal 1 = Rs. 45,000)
    (2,  3,  2, 62000.00, N'Active'),
    (3,  5,  3, 85000.00, N'Active'),
    (4,  6,  8, 52000.00, N'Active'),
    (5,  7,  6, 33000.00, N'Active'),
    (6,  8,  5, 58000.00, N'Active'),
    (7,  9,  9, 82000.00, N'Active'),
    (8,  10, 7, 68000.00, N'Active'),
    (9,  11, 2, 46000.00, N'Active'),
    (10, 12, 3, 70000.00, N'Active');
GO

-- 22 Tasks
-- Assignment 1 (Cake Shop Chatbot): 3 tasks, 2 Completed -> 67% progress!
-- Assignments 2-6: All tasks Completed -> Trigger marks Assignments 2-6 & Projects 2-6 'Completed'!
-- Assignments 7-10: Mix of Completed / In Progress / Pending -> Remains 'In Progress' (7 & 8 are Overdue!)
INSERT INTO dbo.Tasks (assignment_id, title, description, due_date, status, completed_at)
VALUES
    -- Assignment 1 (Cake Shop Chatbot: 2 of 3 Completed = 67%)
    (1, N'Collect Cake Shop FAQ & Menu Dataset', N'Gather cake prices, custom order rules, and delivery areas.', DATEADD(DAY, 3,  CAST(GETDATE() AS DATE)), N'Completed',   SYSDATETIME()),
    (1, N'Train Intent & Chatbot NLP Model',     N'Train bot on customer intents and fallback responses.',     DATEADD(DAY, 8,  CAST(GETDATE() AS DATE)), N'Completed',   SYSDATETIME()),
    (1, N'Integrate Chat Widget on Website',     N'Embed widget and test live cake order inquiries.',         DATEADD(DAY, 13, CAST(GETDATE() AS DATE)), N'In Progress', NULL),

    -- Assignments 2-6 (All Completed -> Trigger marks Projects 2-6 Completed)
    (2, N'Clean Historical POS Sales Data',      N'Remove outliers and aggregate weekly SKU sales.',           DATEADD(DAY, -40, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -38, SYSDATETIME())),
    (2, N'Train & Validate ARIMA/XGBoost Model', N'Achieve < 8% MAPE on validation split.',                    DATEADD(DAY, -32, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -31, SYSDATETIME())),

    (3, N'Preprocess DICOM X-Ray Dataset',       N'Normalize resolution and augment training images.',         DATEADD(DAY, -28, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -26, SYSDATETIME())),
    (3, N'Evaluate CNN Sensitivity & Export',    N'Deliver confusion matrix and saved model weights.',         DATEADD(DAY, -21, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -20, SYSDATETIME())),

    (4, N'Build User-Item Interaction Matrix',   N'Prepare 6-month order history pairs.',                      DATEADD(DAY, -22, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -20, SYSDATETIME())),
    (4, N'Deploy Recommendation Endpoint',       N'Return top-5 related items per product ID.',                DATEADD(DAY, -16, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -15, SYSDATETIME())),

    (5, N'Label Sample Tour Reviews',            N'Annotate 500 historical reviews across 3 classes.',         DATEADD(DAY, -18, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -16, SYSDATETIME())),
    (5, N'Deliver Sentiment Scoring Script',     N'Batch CSV/JSON scoring pipeline.',                          DATEADD(DAY, -13, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -12, SYSDATETIME())),

    (6, N'Design Prompt Guardrails',             N'Prevent direct answer generation during quizzes.',          DATEADD(DAY, -14, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -12, SYSDATETIME())),
    (6, N'Integrate Hint API with LMS',          N'End-to-end testing with Stage 1 students.',                 DATEADD(DAY, -9,  CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -8,  SYSDATETIME())),

    -- Assignments 7-8 (Overdue & In Progress)
    (7, N'Extract Fraud Features from Logs',     N'Velocity and geolocation features.',                        DATEADD(DAY, -10, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -9, SYSDATETIME())),
    (7, N'Load-Test Real-Time Fraud API',        N'Benchmark latency under 200ms.',                            DATEADD(DAY, -5,  CAST(GETDATE() AS DATE)), N'In Progress', NULL),

    (8, N'Collect Diseased Crop Leaf Images',    N'Label 1,200 field photos.',                                 DATEADD(DAY, -14, CAST(GETDATE() AS DATE)), N'Completed',  DATEADD(DAY, -12, SYSDATETIME())),
    (8, N'Quantize Model for Mobile App',        N'Export TFLite model under 15MB.',                           DATEADD(DAY, -9,  CAST(GETDATE() AS DATE)), N'Pending',     NULL),

    -- Assignments 9-10 (Active & On Track)
    (9, N'Clean Dispatch Route Timestamps',      N'Compute segment travel durations.',                         DATEADD(DAY, 3,   CAST(GETDATE() AS DATE)), N'Completed',  SYSDATETIME()),
    (9, N'Train Route ETA Regressor',            N'Tune LightGBM on peak-hour traffic.',                       DATEADD(DAY, 8,   CAST(GETDATE() AS DATE)), N'In Progress', NULL),

    (10,N'Standardize Gem Studio Lighting Tags', N'Define 8 gemstone cut and clarity labels.',                 DATEADD(DAY, 5,   CAST(GETDATE() AS DATE)), N'In Progress', NULL),
    (10,N'Train Vision Classification Model',    N'Validate top-1 accuracy on test tray.',                     DATEADD(DAY, 14,  CAST(GETDATE() AS DATE)), N'Pending',     NULL);
GO

-- 12 Payments (Assignment 1 has Rs. 20,000 paid -> Rs. 25,000 outstanding!)
INSERT INTO dbo.Payments (assignment_id, client_id, amount, payment_date, payment_method, reference_no, status)
VALUES
    (1,  1, 20000.00, DATEADD(DAY, -2,   CAST(GETDATE() AS DATE)), N'Bank Transfer', N'TXN-CAKE-001', N'Completed'), -- Leaves Rs. 25,000
    (2,  2, 30000.00, DATEADD(DAY, -55,  CAST(GETDATE() AS DATE)), N'Bank Transfer', N'TXN-TN-001',   N'Completed'),
    (2,  2, 32000.00, DATEADD(DAY, -30,  CAST(GETDATE() AS DATE)), N'Bank Transfer', N'TXN-TN-002',   N'Completed'),
    (3,  3, 45000.00, DATEADD(DAY, -40,  CAST(GETDATE() AS DATE)), N'Card',          N'TXN-CM-001',   N'Completed'),
    (3,  3, 40000.00, DATEADD(DAY, -19,  CAST(GETDATE() AS DATE)), N'Bank Transfer', N'TXN-CM-002',   N'Completed'),
    (4,  4, 52000.00, DATEADD(DAY, -14,  CAST(GETDATE() AS DATE)), N'Online Wallet', N'TXN-LM-001',   N'Completed'),
    (5,  6, 33000.00, DATEADD(DAY, -11,  CAST(GETDATE() AS DATE)), N'Card',          N'TXN-ST-001',   N'Completed'),
    (6,  8, 28000.00, DATEADD(DAY, -20,  CAST(GETDATE() AS DATE)), N'Bank Transfer', N'TXN-ES-001',   N'Completed'),
    (6,  8, 30000.00, DATEADD(DAY, -7,   CAST(GETDATE() AS DATE)), N'Bank Transfer', N'TXN-ES-002',   N'Completed'),
    (7,  7, 40000.00, DATEADD(DAY, -15,  CAST(GETDATE() AS DATE)), N'Bank Transfer', N'TXN-FP-001',   N'Completed'),
    (8,  5, 25000.00, DATEADD(DAY, -18,  CAST(GETDATE() AS DATE)), N'Cash',          N'TXN-GA-001',   N'Completed'),
    (9,  9, 15000.00, DATEADD(DAY, -3,   CAST(GETDATE() AS DATE)), N'Online Wallet', N'TXN-SL-001',   N'Completed');
GO

-- 10 Reviews (Client + Freelancer reviews on Completed Assignments 2-6)
INSERT INTO dbo.Reviews (assignment_id, reviewer_user_id, reviewee_user_id, rating, comment)
VALUES
    (2, 2,  12, 5, N'Accurate weekly sales forecasts and very clear documentation.'),
    (2, 12, 2,  5, N'Great client! Clean POS dataset and fast milestone approvals.'),
    (3, 3,  13, 5, N'Outstanding computer vision accuracy and clinical evaluation report.'),
    (3, 13, 3,  4, N'Smooth communication throughout dataset preparation.'),
    (4, 4,  18, 5, N'Checkout recommendations increased average basket size immediately.'),
    (4, 18, 4,  5, N'Clear API requirements and prompt full payment.'),
    (5, 6,  16, 4, N'Helpful sentiment dashboard for our hotel and tour reviews.'),
    (5, 16, 6,  5, N'Very cooperative client and realistic timeline.'),
    (6, 8,  15, 5, N'Students loved the AI hint tutor without spoiling answers.'),
    (6, 15, 8,  5, N'Well-structured EdTech project with clear test cases.');
GO

-- 10 Complaints (For Admin moderation)
INSERT INTO dbo.Complaints (filed_by_user_id, project_id, subject, description, status, resolution_note)
VALUES
    (7,  7,    N'Overdue API benchmark',            N'Fraud API benchmark is 5 days past target deadline.',             N'Open',      NULL),
    (5,  8,    N'Delayed mobile TFLite export',     N'Waiting on quantized model build from freelancer.',               N'In Review', N'Admin contacted freelancer for revised ETA.'),
    (11, 1,    N'Clarification on Sinhala support', N'Need confirmation whether Sinhala script is in scope.',           N'Resolved',  N'Confirmed English-only for Phase 1.'),
    (12, 2,    N'Missing SKU column in CSV',        N'Initial sales export lacked store branch code.',                  N'Resolved',  N'Client uploaded updated CSV export.'),
    (3,  3,    N'DICOM viewer compatibility',       N'Needed PNG preview export alongside DICOM predictions.',          N'Resolved',  N'Freelancer added PNG preview script.'),
    (4,  4,    N'Staging API timeout',              N'Recommender timed out under 50 concurrent requests.',             N'Resolved',  N'Caching layer added before final sign-off.'),
    (16, 5,    N'Duplicate review records',         N'Input file contained 120 duplicate tour comments.',               N'Resolved',  N'Deduplication step added to pipeline.'),
    (8,  6,    N'Hint length too verbose',          N'Initial LLM hints exceeded 4 lines on mobile screens.',           N'Resolved',  N'Max token cap tuned to 2 concise sentences.'),
    (9,  9,    N'Traffic API key delay',            N'External route traffic key took 2 days to provision.',            N'In Review', N'Monitoring milestone timeline adjustment.'),
    (10, 10,   N'Gem lighting variation',           N'Some ruby photos have warm indoor lighting.',                   N'Open',      NULL);
GO

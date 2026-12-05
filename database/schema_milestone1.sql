/*
===============================================================================
  PUSL2019 Information Management & Retrieval
  Project: AI Project Tracker - AI Freelancing and Project Monitoring System
  Milestone 1: Core Schema (Users, Clients, Freelancers, AI_Skills, Projects,
               Project_Requirements) + Initial Seed Data
  Target DBMS: Microsoft SQL Server (SSMS 22 / T-SQL)
===============================================================================
*/

-- 1. Create Database if it does not already exist
IF DB_ID('AIProjectTrackerDB') IS NULL
BEGIN
    CREATE DATABASE AIProjectTrackerDB;
END
GO

USE AIProjectTrackerDB;
GO

-- 2. Drop Milestone 1 tables in reverse dependency order (safe re-run)
IF OBJECT_ID('dbo.Project_Requirements', 'U') IS NOT NULL DROP TABLE dbo.Project_Requirements;
IF OBJECT_ID('dbo.Projects', 'U')             IS NOT NULL DROP TABLE dbo.Projects;
IF OBJECT_ID('dbo.AI_Skills', 'U')            IS NOT NULL DROP TABLE dbo.AI_Skills;
IF OBJECT_ID('dbo.Freelancers', 'U')          IS NOT NULL DROP TABLE dbo.Freelancers;
IF OBJECT_ID('dbo.Clients', 'U')              IS NOT NULL DROP TABLE dbo.Clients;
IF OBJECT_ID('dbo.Users', 'U')                IS NOT NULL DROP TABLE dbo.Users;
GO

-- 3. Users (Authentication, Role, and Account Status)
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

-- 4. Clients (Organizations / Businesses posting AI projects)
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

-- 5. Freelancers (AI specialists applying for projects)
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

-- 6. AI_Skills (Master skill catalog managed by Admin)
CREATE TABLE dbo.AI_Skills (
    skill_id   INT IDENTITY(1,1) NOT NULL,
    skill_name NVARCHAR(100)     NOT NULL,
    category   NVARCHAR(80)      NOT NULL,

    CONSTRAINT PK_AI_Skills PRIMARY KEY (skill_id),
    CONSTRAINT UQ_AI_Skills_Name UNIQUE (skill_name)
);
GO

-- 7. Projects (Posted by Clients)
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

-- 8. Project_Requirements (Bridge table: Projects <-> AI_Skills)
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

/* ============================================================================
   SEED DATA FOR MILESTONE 1 TESTING
   ============================================================================ */

-- Users (Client, Freelancer, Admin, Manager)
INSERT INTO dbo.Users (full_name, email, password_hash, role, account_status)
VALUES
    (N'Nimali Fernando',   N'cakeshop@example.com',   N'demo_hash_1', N'Client',     N'Active'),
    (N'Rohan Jayawardena', N'technova@example.com',   N'demo_hash_2', N'Client',     N'Active'),
    (N'Amaya Perera',      N'amaya.ai@example.com',   N'demo_hash_3', N'Freelancer', N'Active'),
    (N'Kasun Silva',       N'kasun.ml@example.com',   N'demo_hash_4', N'Freelancer', N'Active'),
    (N'System Admin',      N'admin@aitracker.lk',     N'demo_hash_5', N'Admin',      N'Active'),
    (N'Project Manager',   N'manager@aitracker.lk',   N'demo_hash_6', N'Manager',    N'Active');
GO

-- Clients
INSERT INTO dbo.Clients (user_id, company_name, industry, location)
VALUES
    (1, N'Sweet Crumb Cake Shop', N'Food & Retail',       N'Colombo'),
    (2, N'TechNova Analytics',    N'Software & Finance',  N'Kandy');
GO

-- Freelancers
INSERT INTO dbo.Freelancers (user_id, headline, bio, hourly_rate, experience_years)
VALUES
    (3, N'NLP & Chatbot Engineer',         N'Specializes in customer-support chatbots and LLM integration.', 3500.00, 3),
    (4, N'Machine Learning & Data Expert', N'Builds predictive analytics models and computer vision pipelines.', 4000.00, 4);
GO

-- 10 AI Skills
INSERT INTO dbo.AI_Skills (skill_name, category)
VALUES
    (N'Chatbot Development',        N'Natural Language Processing'),
    (N'Natural Language Processing',N'Natural Language Processing'),
    (N'Generative AI / LLMs',       N'Generative AI'),
    (N'Machine Learning',           N'Machine Learning'),
    (N'Deep Learning',              N'Deep Learning'),
    (N'Computer Vision',            N'Computer Vision'),
    (N'Data Analytics',             N'Data Science'),
    (N'Sentiment Analysis',         N'Natural Language Processing'),
    (N'Python & TensorFlow',        N'Deep Learning'),
    (N'Recommendation Systems',     N'Machine Learning');
GO

-- Starter Open Project (so Freelancer Browse page has initial data before you post the Cake Shop project)
INSERT INTO dbo.Projects (client_id, title, description, budget, deadline, status)
VALUES
    (2,
     N'Retail Sales Forecasting Model',
     N'Build a time-series Machine Learning model to predict weekly store inventory demand.',
     65000.00,
     DATEADD(DAY, 30, CAST(GETDATE() AS DATE)),
     N'Open');
GO

INSERT INTO dbo.Project_Requirements (project_id, skill_id, required_level)
VALUES
    (1, 4, N'Expert'),        -- Machine Learning
    (1, 7, N'Intermediate');  -- Data Analytics
GO

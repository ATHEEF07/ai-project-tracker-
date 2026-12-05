# AI Project Tracker — AI Freelancing and Project Monitoring System

PUSL2019 Information Management & Retrieval (Group Coursework C1)

## Tech Stack
- **Web Application:** PHP 8.2 (XAMPP) + Bootstrap 5
- **Database:** Microsoft SQL Server (SSMS 22) via `PDO_ODBC` (`ODBC Driver 17 for SQL Server`)

---

## Quick Setup

### 1. Load the Full SQL Server Database
Run `database/ai_project_tracker_full.sql` in **SSMS 22** (or with `sqlcmd`):
```powershell
sqlcmd -S "localhost" -E -i "database\ai_project_tracker_full.sql"
```
This creates `AIProjectTrackerDB` with:
- **14 Normalized Tables (3NF)** + **10+ sample rows per table**
- **3 User-Defined Functions:** `fn_GetAssignmentProgress`, `fn_GetOutstandingBalance`, `fn_GetFreelancerAvgRating`
- **3 Views:** `vw_ProjectTrackerSummary`, `vw_ManagerPlatformReport`, `vw_FreelancerServicesSummary`
- **3 Triggers:** `trg_Assignment_SetProjectInProgress`, `trg_Task_SyncProjectCompletion`, `trg_Payment_CheckOverpayment`
- **4 Stored Procedures:** `sp_AcceptProposal`, `sp_FindFreelancersBySkill`, `sp_GetOverdueProjectsReport`, `sp_GetPaymentTrendsReport`

### 2. Run the Web App Locally
```powershell
C:\xampp\php\php.exe -d extension=pdo_odbc -S localhost:8000
```
Open **http://localhost:8000** in your browser. *(Seeded demo accounts use password `demo123`, or you can use the top-right role switcher.)*

*(To run under XAMPP Apache instead, enable `extension=pdo_odbc` in `C:\xampp\php\php.ini` and restart Apache.)*

---

## Cake Shop Chatbot Demo Walkthrough
1. Open **Project #1 (`Customer-Support Chatbot for Cake Shop`)** from the Dashboard:
   - Budget: **Rs. 50,000.00**
   - Proposals: **Rs. 45,000.00 (Accepted)** & **Rs. 52,000.00 (Rejected)**
   - Tasks: **2 of 3 Completed** → **67% Progress**
   - Payments: **Rs. 20,000.00 Paid** → **Rs. 25,000.00 Outstanding**
2. Switch to **Amaya Perera (Freelancer)**, mark the 3rd task **Completed** → Progress hits **100%** and trigger `trg_Task_SyncProjectCompletion` automatically marks the project **Completed** and unlocks **Reviews**.
3. Switch to **Nimali Fernando (Sweet Crumb Cake Shop - Client)**, try recording **Rs. 30,000** (exceeds Rs. 25,000 balance) → `trg_Payment_CheckOverpayment` blocks overpayment; record **Rs. 25,000** → Outstanding becomes **Rs. 0.00**, then submit a Client Review.
4. Switch to **System Admin** → open **Admin Panel** to manage accounts, AI skills, and complaints.
5. Switch to **Operations Manager** → open **Manager Reports** to view overdue projects and monthly payment trends.

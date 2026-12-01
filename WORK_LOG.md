# SmartFMIS: Work Log

Every command you run goes here, in order, with a short note. Complex steps get a longer description.
Status: DONE / TODO. Run PowerShell commands one block at a time.

---

## Phase 0: Setup

### Step 0.1: Create the project folders  [DONE]
**What / why:** One root folder with three parts, one per service (API, AI, UI).
```powershell
mkdir "D:\Project Documents\SmartFMIS\backend", "D:\Project Documents\SmartFMIS\ai-service", "D:\Project Documents\SmartFMIS\frontend"
```
Note: in Git Bash the comma stayed in the folder names (`backend,`). They were renamed to `backend` and `ai-service`. Use PowerShell for these commands.

### Step 0.2: Check installed tools  [DONE]
**What / why:** Confirm every tool is installed before building.
```powershell
php -v
composer -V
node -v
python --version
```
Result: PHP 8.4.5, Composer 2.10.2, Node v24.19.0, Python 3.14.7. All OK.

Heads-up: Python 3.14 is very new. If `pip install` fails for scikit-learn or xgboost in Phase 5, we will install Python 3.12 and use that for the AI service.

---

## Phase 1: Backend (Laravel + SQLite)  [TODO]
Steps will be added here as we go.

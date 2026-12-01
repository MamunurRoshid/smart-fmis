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

## Phase 1: Backend (Laravel + SQLite)

### Step 1.1: Create Laravel project and install JWT  [DONE]
**What / why:** Laravel is the API layer (login, database, business rules). `tymon/jwt-auth` issues login tokens (JWT) so the React app can prove who the user is on each request without sessions.
```powershell
cd "D:\Project Documents\SmartFMIS"
composer create-project laravel/laravel backend
cd backend
composer require tymon/jwt-auth
```
Result: installed tymon/jwt-auth 2.3.1 and lcobucci/jwt 5.7.0. No errors.

### Step 1.2: Configure JWT and the database  [DONE]
**What / why:** Publish the JWT config, generate a secret key used to sign tokens, and confirm Laravel uses SQLite (a single file, no database server needed).
```powershell
php artisan vendor:publish --provider="Tymon\JWTAuth\Providers\LaravelServiceProvider"
php artisan jwt:secret
php artisan migrate
```
Result: `config/jwt.php` created; `JWT_SECRET` written to `.env` (never share or commit it). `migrate` said "Nothing to migrate" because `composer create-project` already created the SQLite file and the default tables. This is normal.

### Step 1.3: Master data tables (cost centers, economic codes, financial years, quarters, user role)  [DONE]
**What / why:** These are the reference tables every budget, income and expenditure row points to.
- `cost_centers` = a department/unit that owns a budget.
- `economic_codes` = the account catalogue (salary, electricity, equipment...). `type` says whether a code is for income, expense or both. The AI code-suggestion feature will pick from this table.
- `financial_years` and `quarters` = the time periods.
- `users.role` = admin / officer / viewer. One column is enough here (simpler than a separate roles table).
A migration is a PHP file that describes a table, so the database can be rebuilt on any computer with one command.

**Commands run:** `php artisan make:model CostCenter -m` (same for EconomicCode, FinancialYear, Quarter), then `php artisan make:migration add_role_to_users_table --table=users`.
**Columns filled from the old project** (files in `backend/database/migrations/`):
- `cost_centers`: code (unique), name_en, name_bn, parent_id (self link, for hierarchy), type, status
- `economic_codes`: code (unique), name_en, name_bn, parent_id (self link), level, type (income/expense/both), status
- `financial_years`: name (unique), start_date, end_date, status
- `quarters`: name_en, name_bn, months (json), start_date, end_date, status
- `users` (added columns): username (unique), role (admin/officer/viewer), phone, status, cost_center_id (link to cost_centers; limits an officer to their own unit)
Design note: the old project used separate `roles` and `role_user` tables. We use one `role` column instead, which is simpler and enough for 3 roles. `status` is 1 = active, 0 = inactive.
Next command to run: `php artisan migrate`

#### Migration files with full code (`backend/database/migrations/`)

**migrations\2026_12_01_121918_create_cost_centers_table.php**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name_en');
            $table->string('name_bn')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('cost_centers')->nullOnDelete();
            $table->string('type')->nullable();
            $table->smallInteger('status')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cost_centers');
    }
};
```

**migrations\2026_12_01_121929_create_economic_codes_table.php**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('economic_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name_en');
            $table->string('name_bn')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('economic_codes')->nullOnDelete();
            $table->smallInteger('level')->default(1);
            $table->string('type')->nullable(); // income | expense | both
            $table->smallInteger('status')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('economic_codes');
    }
};
```

**migrations\2026_12_01_121937_create_financial_years_table.php**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('financial_years', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->smallInteger('status')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_years');
    }
};
```

**migrations\2026_12_01_121946_create_quarters_table.php**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('quarters', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_bn')->nullable();
            $table->json('months')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->smallInteger('status')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quarters');
    }
};
```

**migrations\2026_12_01_121954_add_role_to_users_table.php**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('id');
            $table->string('role')->default('viewer')->after('email'); // admin | officer | viewer
            $table->string('phone')->nullable()->after('role');
            $table->smallInteger('status')->default(1)->after('phone');
            $table->foreignId('cost_center_id')->nullable()->after('status')->constrained('cost_centers')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_center_id');
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'role', 'phone', 'status']);
        });
    }
};
```

Result of `php artisan migrate`: all 5 migrations DONE (no errors).

### Step 1.4: Transaction and AI tables  [TODO]
**What / why:** These tables hold the money data and the AI results.
- **Master-detail pattern:** `budgets` is the header (who, which year, which quarter, status). `budget_details` holds the lines (one row per economic code with an amount). `incomes` and `expenditures` work the same way.
- `economic_code_snapshot` (json) stores a copy of the code name at the time of entry, so old records stay correct if a code is renamed later.
- `status` follows a workflow: draft, submitted, approved, rejected. The old project had the column but no approve step. We add `approved_by`, `approved_at` and `created_by` so approvals can be audited.
- `ai_predictions` caches AI results so the model does not re-run on every page view. `ai_insights` stores insight text, and we add a `feedback` column (accepted/ignored) to record the officer's decision. This supports "AI recommends, human decides".
- Changes from the old project: the later patch migrations (`type` on budgets, wider `confidence`) are merged into the main create files, so we need fewer files.
Commands:
```powershell
php artisan make:model Budget -m
php artisan make:model BudgetDetail -m
php artisan make:model Income -m
php artisan make:model IncomeDetail -m
php artisan make:model Expenditure -m
php artisan make:model ExpenditureDetail -m
php artisan make:model AiPrediction -m
php artisan make:model AiInsight -m
```

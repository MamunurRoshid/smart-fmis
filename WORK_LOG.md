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

### Step 1.4: Transaction and AI tables  [DONE]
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

Result: 8 models and 8 migration files created. Columns filled from the old project, with these changes:
- `created_by`, `approved_by`, `approved_at` on budgets, incomes and expenditures (audit trail).
- `type` (income/expense) is in the budgets create file directly.
- `expenditure_details.amount` replaces the old `cumulative_amount` (clearer name).
- `ai_insights.feedback` and `feedback_by` added (officer Accept/Ignore).
Next command: `php artisan migrate`

#### Step 1.4 migration files with full code

**migrations\2026_12_01_122522_create_budgets_table.php**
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
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quarter_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('financial_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fund_type')->nullable();
            $table->string('type')->nullable(); // income | expense
            $table->string('status')->default('draft'); // draft | submitted | approved | rejected
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
```

**migrations\2026_12_01_122529_create_budget_details_table.php**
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
        Schema::create('budget_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained()->cascadeOnDelete();
            $table->foreignId('economic_code_id')->constrained()->cascadeOnDelete();
            $table->json('economic_code_snapshot')->nullable(); // copy of code name at entry time
            $table->decimal('demand_amount', 18, 2)->default(0);
            $table->decimal('allocation_amount', 18, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('budget_details');
    }
};
```

**migrations\2026_12_01_122533_create_incomes_table.php**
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
        Schema::create('incomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quarter_id')->nullable()->constrained()->nullOnDelete();
            $table->smallInteger('month_id')->nullable(); // 1-12
            $table->foreignId('financial_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fund_type')->nullable();
            $table->string('status')->default('draft'); // draft | submitted | approved | rejected
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incomes');
    }
};
```

**migrations\2026_12_01_122540_create_income_details_table.php**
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
        Schema::create('income_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('income_id')->constrained()->cascadeOnDelete();
            $table->foreignId('economic_code_id')->constrained()->cascadeOnDelete();
            $table->json('economic_code_snapshot')->nullable(); // copy of code name at entry time
            $table->decimal('income_amount', 18, 2)->default(0);
            $table->string('source')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('income_details');
    }
};
```

**migrations\2026_12_01_122552_create_expenditures_table.php**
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
        Schema::create('expenditures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quarter_id')->nullable()->constrained()->nullOnDelete();
            $table->smallInteger('month_id')->nullable(); // 1-12
            $table->foreignId('financial_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fund_type')->nullable();
            $table->string('status')->default('draft'); // draft | submitted | approved | rejected
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expenditures');
    }
};
```

**migrations\2026_12_01_122558_create_expenditure_details_table.php**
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
        Schema::create('expenditure_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expenditure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('economic_code_id')->constrained()->cascadeOnDelete();
            $table->json('economic_code_snapshot')->nullable(); // copy of code name at entry time
            $table->decimal('amount', 18, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expenditure_details');
    }
};
```

**migrations\2026_12_01_122606_create_ai_predictions_table.php**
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
        Schema::create('ai_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('economic_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model_type');                     // forecast | risk | anomaly
            $table->smallInteger('month_id')->nullable();
            $table->string('predicted_month')->nullable();
            $table->decimal('predicted_value', 18, 2)->default(0);
            $table->string('risk_level', 10)->nullable();      // LOW | MEDIUM | HIGH
            $table->decimal('confidence', 10, 2)->default(0);
            $table->json('input_snapshot')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_predictions');
    }
};
```

**migrations\2026_12_01_122615_create_ai_insights_table.php**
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
        Schema::create('ai_insights', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('insight_type')->nullable();
            $table->text('insight_text')->nullable();
            $table->decimal('score', 5, 2)->default(0);
            $table->string('feedback')->nullable();            // accepted | ignored (officer decision)
            $table->foreignId('feedback_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_insights');
    }
};
```

Result of `php artisan migrate`: all 8 migrations DONE. Database now has 16 tables.

### Step 1.5: Eloquent models and relationships  [DONE]
**What / why:** A model is a PHP class that represents one table. Relationships (`belongsTo`, `hasMany`) tell Laravel how tables link, so code like `$budget->details` or `$budget->costCenter` works without writing SQL joins.
- `belongsTo` = this row points to a parent (a budget belongs to one cost center).
- `hasMany` = this row owns many children (a budget has many detail lines).
- `$casts` turns json columns into PHP arrays.
- `$guarded = []` allows mass assignment (simple for a learning project; the controllers will validate input).
- `User` now implements `JWTSubject` (two methods the JWT package needs) and gets a `hasRole()` helper.
No terminal command was needed (the files were created in Step 1.4). Check: `php artisan tinker --execute='echo App\Models\Budget::count();'` printed 0 with no errors.

#### Model files with full code (`backend/app/Models/`)

**User.php**
```php
<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'phone', 'status', 'cost_center_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return ['role' => $this->role];
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
```

**CostCenter.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CostCenter extends Model
{
    protected $guarded = [];

    public function parent()
    {
        return $this->belongsTo(CostCenter::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(CostCenter::class, 'parent_id');
    }
}
```

**EconomicCode.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EconomicCode extends Model
{
    protected $guarded = [];

    public function parent()
    {
        return $this->belongsTo(EconomicCode::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(EconomicCode::class, 'parent_id');
    }
}
```

**FinancialYear.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancialYear extends Model
{
    protected $guarded = [];
}
```

**Quarter.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quarter extends Model
{
    protected $guarded = [];

    protected $casts = ['months' => 'array'];
}
```

**Budget.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    protected $guarded = [];

    protected $casts = ['approved_at' => 'datetime'];

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function quarter()
    {
        return $this->belongsTo(Quarter::class);
    }

    public function financialYear()
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function details()
    {
        return $this->hasMany(BudgetDetail::class);
    }
}
```

**BudgetDetail.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetDetail extends Model
{
    protected $guarded = [];

    protected $casts = ['economic_code_snapshot' => 'array'];

    public function budget()
    {
        return $this->belongsTo(Budget::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
```

**Income.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Income extends Model
{
    protected $guarded = [];

    protected $casts = ['approved_at' => 'datetime'];

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function quarter()
    {
        return $this->belongsTo(Quarter::class);
    }

    public function financialYear()
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function details()
    {
        return $this->hasMany(IncomeDetail::class);
    }
}
```

**IncomeDetail.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IncomeDetail extends Model
{
    protected $guarded = [];

    protected $casts = ['economic_code_snapshot' => 'array'];

    public function income()
    {
        return $this->belongsTo(Income::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
```

**Expenditure.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expenditure extends Model
{
    protected $guarded = [];

    protected $casts = ['approved_at' => 'datetime'];

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function quarter()
    {
        return $this->belongsTo(Quarter::class);
    }

    public function financialYear()
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function details()
    {
        return $this->hasMany(ExpenditureDetail::class);
    }
}
```

**ExpenditureDetail.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenditureDetail extends Model
{
    protected $guarded = [];

    protected $casts = ['economic_code_snapshot' => 'array'];

    public function expenditure()
    {
        return $this->belongsTo(Expenditure::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
```

**AiPrediction.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiPrediction extends Model
{
    protected $guarded = [];

    protected $casts = ['input_snapshot' => 'array'];

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
```

**AiInsight.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiInsight extends Model
{
    protected $guarded = [];
}
```

### Step 1.6: Auth setup (JWT guard, AuthController, role middleware)  [DONE]
**What / why:** Login flow: the user sends username + password, the server checks them and returns a signed token (JWT). React stores it and sends `Authorization: Bearer <token>` on every request. The `auth:api` middleware rejects requests without a valid token. The `role:` middleware then checks admin/officer/viewer.
**Theory (for the presentation):** JWT is stateless. The server keeps no session. The token itself carries the user id and role and is signed with `JWT_SECRET`, so it cannot be changed without detection. It expires (default 60 minutes).
Commands run:
```powershell
php artisan make:controller AuthController
php artisan make:middleware EnsureUserHasRole
```
Files changed:
- `app/Http/Controllers/AuthController.php`: register (always role viewer), login, me, logout
- `app/Http/Middleware/EnsureUserHasRole.php`: allows only listed roles, e.g. `role:admin,officer`
- `config/auth.php`: new guard `api` with driver `jwt`
- `bootstrap/app.php`: loads `routes/api.php` and registers the `role` alias
- `routes/api.php`: new file with 4 auth routes (`php artisan route:list --path=api` shows them)
- `database/seeders/DatabaseSeeder.php`: 3 demo users: admin / officer / viewer, all with password `password123` (demo only)
Note: the old project stored the hash in `password_hash`. We use Laravel's standard `password` column with the `hashed` cast, so it is hashed automatically.

**Commands run to test:**
```powershell
php artisan db:seed
php artisan serve
```
Then, in a second terminal, test login:
```powershell
curl -X POST http://127.0.0.1:8000/api/auth/login -H "Content-Type: application/json" -d '{"username":"admin","password":"password123"}'
```
Expected: JSON with `token`, `token_type`, `expires_in`, `user`.

**Test result (login works):**
```
curl -X POST http://127.0.0.1:8000/api/auth/login -H "Content-Type: application/json" -d '{"username":"admin","password":"password123"}'
```
Response (token shortened here; the real one is long):
```json
{"token":"eyJ0eXAiOiJKV1Qi...","token_type":"bearer","expires_in":3600,
 "user":{"id":1,"username":"admin","name":"System Admin","email":"admin@smartfmis.test","role":"admin","cost_center_id":null}}
```
What it shows: the password was checked, a signed token was issued (valid 3600 s = 1 hour), and the user's role is included. The token's payload also carries `role: admin` (from `getJWTCustomClaims`).
To use the token on later requests: `-H "Authorization: Bearer <token>"`.

#### Step 1.6 files with full code

**app/Http/Controllers/AuthController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    // Public sign-up. Everyone starts as "viewer"; only an admin can promote later.
    public function register(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:50|unique:users,username',
            'email'    => 'required|email|max:255|unique:users,email',
            'name'     => 'required|string|max:255',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = User::create($data + ['role' => 'viewer', 'status' => 1]);

        return $this->respondWithToken(auth('api')->login($user), $user, 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        // attempt() checks the password hash and returns a token, or false.
        if (! $token = auth('api')->attempt($credentials + ['status' => 1])) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        return $this->respondWithToken($token, auth('api')->user());
    }

    public function me()
    {
        return response()->json(auth('api')->user());
    }

    public function logout()
    {
        auth('api')->logout();

        return response()->json(['message' => 'Logged out']);
    }

    private function respondWithToken(string $token, User $user, int $status = 200)
    {
        return response()->json([
            'token'      => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
            'user'       => $user->only(['id', 'username', 'name', 'email', 'role', 'cost_center_id']),
        ], $status);
    }
}
```

**app/Http/Middleware/EnsureUserHasRole.php**
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    // Usage in routes: ->middleware('role:admin,officer')
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = auth('api')->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        if (! in_array($user->role, $roles, true)) {
            return response()->json(['message' => 'Forbidden: insufficient role'], 403);
        }

        return $next($request);
    }
}
```

**routes/api.php**
```php
<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Any logged-in user
Route::middleware('auth:api')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
});
```

**database/seeders/DatabaseSeeder.php**
```php
<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo accounts (change passwords before any real use).
        $users = [
            ['username' => 'admin',   'name' => 'System Admin',   'email' => 'admin@smartfmis.test',   'role' => 'admin'],
            ['username' => 'officer', 'name' => 'Finance Officer', 'email' => 'officer@smartfmis.test', 'role' => 'officer'],
            ['username' => 'viewer',  'name' => 'Report Viewer',  'email' => 'viewer@smartfmis.test',  'role' => 'viewer'],
        ];

        foreach ($users as $u) {
            User::updateOrCreate(
                ['username' => $u['username']],
                $u + ['password' => 'password123', 'status' => 1] // 'hashed' cast encrypts it
            );
        }
    }
}
```

**bootstrap/app.php**
```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

**config/auth.php** (only the changed part, inside `guards`)
```php
'api' => [
    'driver' => 'jwt',
    'provider' => 'users',
],
```

### Step 1.7 Part A: CRUD APIs for setup tables  [DONE]
**What / why:** CRUD = Create, Read, Update, Delete. These REST endpoints are what React calls to manage cost centers, economic codes, financial years and quarters.
**Design (explain this to your supervisor):**
- One base class `SetupCrudController` holds the shared logic (list with search/filter, show, create, update, delete). The four controllers only declare their model and validation rules. This avoids copying the same code four times.
- **Validation:** every create/update request is checked (required fields, unique code, valid dates, `end_date` after `start_date`). Bad input returns HTTP 422 with the reason.
- **Delete = deactivate** (`status = 0`). Budgets and expenditures point to these rows, and the database would cascade-delete them, so a real delete could wipe financial records. A safe deactivate keeps history.
- **Permissions:** all logged-in users can read (GET). Only `admin` can create/update/deactivate. Others get HTTP 403.
- Query options on the list: `?q=text` (search names), `?status=1`, `?type=expense`, `?per_page=20` (pages; without it you get the full list for dropdowns).
Commands run:
```powershell
php artisan make:controller CostCenterController --api
php artisan make:controller EconomicCodeController --api
php artisan make:controller FinancialYearController --api
php artisan make:controller QuarterController --api
```
Endpoints (each of the 4 resources: `cost-centers`, `economic-codes`, `financial-years`, `quarters`):
| Method | URL | Who |
|---|---|---|
| GET | /api/{resource} | any logged-in user |
| GET | /api/{resource}/{id} | any logged-in user |
| POST | /api/{resource} | admin |
| PUT/PATCH | /api/{resource}/{id} | admin |
| DELETE | /api/{resource}/{id} | admin (deactivates) |
Checks done by me: PHP syntax OK on all files, and `route:list` shows all 20 routes. Live curl tests are for you to run (see below).

**Test commands (Git Bash, second terminal, while `php artisan serve` is running):**
```bash
TOKEN=$(curl -s -X POST http://127.0.0.1:8000/api/auth/login -H "Content-Type: application/json" -d '{"username":"admin","password":"password123"}' | python -c "import sys,json;print(json.load(sys.stdin)['token'])")
curl -s -X POST http://127.0.0.1:8000/api/cost-centers -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" -d '{"code":"CC-001","name_en":"Head Office","type":"directorate"}'
curl -s http://127.0.0.1:8000/api/cost-centers -H "Authorization: Bearer $TOKEN"
```
Expected: create returns the new row (HTTP 201); list returns an array with it.

#### Step 1.7 Part A files with full code

**app/Http/Controllers/SetupCrudController.php**
```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Shared CRUD logic for the small "setup" tables
 * (cost centers, economic codes, financial years, quarters).
 * Each child controller only says which model and which validation rules.
 */
abstract class SetupCrudController extends Controller
{
    /** @var class-string<\Illuminate\Database\Eloquent\Model> */
    protected string $model;

    abstract protected function rules(?int $id = null): array;

    // GET /api/xxx?q=search&status=1&type=expense&per_page=20
    public function index(Request $request)
    {
        $query = $this->model::query()->orderBy($this->orderColumn());

        if ($request->filled('status')) {
            $query->where('status', $request->integer('status'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('q')) {
            $q = '%'.$request->q.'%';
            $query->where(fn ($w) => $w->where('name_en', 'like', $q)->orWhere('name_bn', 'like', $q));
        }

        // Dropdowns need the full list; tables can ask for pages.
        return $request->filled('per_page')
            ? $query->paginate($request->integer('per_page'))
            : $query->get();
    }

    public function show(int $id)
    {
        return $this->model::findOrFail($id);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        return response()->json($this->model::create($data), 201);
    }

    public function update(Request $request, int $id)
    {
        $row = $this->model::findOrFail($id);
        // On update, fields are optional ("sometimes") so a partial edit is allowed.
        $rules = array_map(fn ($r) => is_string($r) ? str_replace('required', 'sometimes', $r) : $r, $this->rules($id));
        $row->update($request->validate($rules));

        return $row;
    }

    // Soft delete: we only switch status to 0, because budgets/expenditures point to these rows.
    public function destroy(int $id)
    {
        $row = $this->model::findOrFail($id);
        $row->update(['status' => 0]);

        return response()->json(['message' => 'Deactivated']);
    }

    protected function orderColumn(): string
    {
        return 'id';
    }
}
```

**app/Http/Controllers/CostCenterController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\CostCenter;

class CostCenterController extends SetupCrudController
{
    protected string $model = CostCenter::class;

    protected function rules(?int $id = null): array
    {
        return [
            'code'      => 'required|string|max:30|unique:cost_centers,code,'.$id,
            'name_en'   => 'required|string|max:255',
            'name_bn'   => 'nullable|string|max:255',
            'parent_id' => 'nullable|exists:cost_centers,id',
            'type'      => 'nullable|string|max:50',
            'status'    => 'nullable|in:0,1',
        ];
    }

    protected function orderColumn(): string
    {
        return 'code';
    }
}
```

**app/Http/Controllers/EconomicCodeController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\EconomicCode;

class EconomicCodeController extends SetupCrudController
{
    protected string $model = EconomicCode::class;

    protected function rules(?int $id = null): array
    {
        return [
            'code'      => 'required|string|max:30|unique:economic_codes,code,'.$id,
            'name_en'   => 'required|string|max:255',
            'name_bn'   => 'nullable|string|max:255',
            'parent_id' => 'nullable|exists:economic_codes,id',
            'level'     => 'nullable|integer|min:1|max:6',
            'type'      => 'nullable|in:income,expense,both',
            'status'    => 'nullable|in:0,1',
        ];
    }

    protected function orderColumn(): string
    {
        return 'code';
    }
}
```

**app/Http/Controllers/FinancialYearController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\FinancialYear;

class FinancialYearController extends SetupCrudController
{
    protected string $model = FinancialYear::class;

    protected function rules(?int $id = null): array
    {
        return [
            'name'       => 'required|string|max:20|unique:financial_years,name,'.$id,
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date|after:start_date',
            'status'     => 'nullable|in:0,1',
        ];
    }

    protected function orderColumn(): string
    {
        return 'name';
    }
}
```

**app/Http/Controllers/QuarterController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\Quarter;

class QuarterController extends SetupCrudController
{
    protected string $model = Quarter::class;

    protected function rules(?int $id = null): array
    {
        return [
            'name_en'    => 'required|string|max:50',
            'name_bn'    => 'nullable|string|max:50',
            'months'     => 'nullable|array',        // e.g. [7,8,9]
            'months.*'   => 'integer|between:1,12',
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date',
            'status'     => 'nullable|in:0,1',
        ];
    }
}
```

**routes/api.php**
```php
<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CostCenterController;
use App\Http\Controllers\EconomicCodeController;
use App\Http\Controllers\FinancialYearController;
use App\Http\Controllers\QuarterController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Any logged-in user
Route::middleware('auth:api')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Setup tables: everyone can read
    Route::apiResource('cost-centers', CostCenterController::class)->only(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->only(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->only(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->only(['index', 'show']);
});

// Admin only: create / update / deactivate setup data
Route::middleware(['auth:api', 'role:admin'])->group(function () {
    Route::apiResource('cost-centers', CostCenterController::class)->except(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->except(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->except(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->except(['index', 'show']);
});
```

**Test result (Step 1.7 Part A works):**
- Login as admin returned a token (stored in `$TOKEN`).
- `POST /api/cost-centers` returned the new row with `id: 1` (code `CC-001`, name `Head Office`, type `directorate`). Defaults were applied: `status = 1`, `name_bn = null`.
- `GET /api/cost-centers` returned a list with that one row.
Note: this test row `CC-001` is now in the database. The seeder in Step 1.8 uses "update or create by code", so it will not duplicate it.

### Step 1.8: Seed data (economic codes, cost centers, years, demo transactions)  [DONE]
**What / why:** An AI model needs history to learn from. The seeders load a realistic data set so forecasting, risk and anomaly detection have something to work on. A seeder is a PHP class that fills tables, and it is safe to re-run (it updates by code instead of duplicating).
Commands run:
```powershell
php artisan make:seeder LookupSeeder
php artisan make:seeder EconomicCodeSeeder
php artisan make:seeder DemoDataSeeder
```
**Data source decision:** I checked the DAE FMIS project (`D:\Mamun\Projects\QIS_PARTNER_DAE\QIS\Apps\Server\FMIS\database\seeders`). It only holds 5 top-level chart-of-account rows (Chart of Accounts, Asset, Liability, Income, Expense) and no cost centers or transactions. So:
- Economic codes: the Income / Expenditure root structure comes from the DAE seed; the 28 level-2 codes (2101 Basic Pay ... 4204 Misc Income) are reused from the old MastersProject seeder. They are linked to the roots with `parent_id`.
- Cost centers, years, quarters and all transactions are dummy data I generated.

**What the demo data contains:**
- 3 cost centers: Head Office (size 1.0), Training Wing (0.6), Research Wing (0.45). `CC-001` from your curl test is reused, not duplicated.
- 4 financial years (2023-24 to 2026-27) and 4 quarters.
- 41 months of data (July 2023 to November 2026). Per month and cost center: 9 expense lines and up to 4 income lines.
- Realistic patterns: slow inflation (0.8% a month), a 5% salary step every July, summer power use, year-end computer purchases, a training season, and quarterly government grants.
- **Random but repeatable:** `mt_srand(42)` gives the same numbers each run, so thesis results can be reproduced.
- **6 seeded anomalies** (entries made 5 to 15 times larger), marked `remarks = 'seeded-anomaly'`. These are the "ground truth" we will use to measure how well the anomaly detector works (precision/recall).
- Annual budgets per cost center and year. The Training Wing is deliberately under-budgeted in 2025-26 and 2026-27 (88% of expected need), so the risk model has real overruns to find.
- Time axis for AI: series are ordered by financial year and then by month (`financial_year_id` + `month_id`), because `month_id` alone repeats every year.

**Check I ran (on a throw-away copy of the database, so your real data was not touched):** migrate + seed completed with no errors in about 11 seconds. Counts: 3 cost centers, 31 economic codes, 4 years, 4 quarters, 12 budgets, 123 expenditures (1,107 lines), 123 incomes (492 lines), 6 seeded anomalies. Example check: Training Wing spent 4.71M in 2025-26 against a 4.13M budget (14% over), while Head Office stayed about 3% under budget.

**Command run on the real database:**
```powershell
php artisan db:seed
```
Result: you reported it finished ("done"). Expected data in the database: 3 cost centers, 31 economic codes, 4 financial years, 4 quarters, 12 budgets, 123 expenditures, 123 incomes, 6 seeded anomalies.

#### Step 1.8 seeder files with full code

**database/seeders/LookupSeeder.php**
```php
<?php

namespace Database\Seeders;

use App\Models\CostCenter;
use App\Models\FinancialYear;
use App\Models\Quarter;
use Illuminate\Database\Seeder;

// Cost centers, financial years (Bangladesh fiscal year: July-June) and quarters.
class LookupSeeder extends Seeder
{
    public function run(): void
    {
        $centers = [
            ['code' => 'CC-001', 'name_en' => 'Head Office',    'name_bn' => 'প্রধান কার্যালয়',   'type' => 'directorate'],
            ['code' => 'CC-002', 'name_en' => 'Training Wing',  'name_bn' => 'প্রশিক্ষণ উইং',    'type' => 'wing'],
            ['code' => 'CC-003', 'name_en' => 'Research Wing',  'name_bn' => 'গবেষণা উইং',      'type' => 'wing'],
        ];
        foreach ($centers as $c) {
            CostCenter::updateOrCreate(['code' => $c['code']], $c + ['status' => 1]);
        }

        // 2026-27 is the "current" year (data is loaded only up to November 2026).
        foreach ([2023, 2024, 2025, 2026] as $startYear) {
            $name = $startYear.'-'.substr((string) ($startYear + 1), 2);
            FinancialYear::updateOrCreate(['name' => $name], [
                'start_date' => $startYear.'-07-01',
                'end_date'   => ($startYear + 1).'-06-30',
                'status'     => 1,
            ]);
        }

        $quarters = [
            ['name_en' => 'Quarter 1', 'name_bn' => 'প্রথম ত্রৈমাসিক',     'months' => [7, 8, 9]],
            ['name_en' => 'Quarter 2', 'name_bn' => 'দ্বিতীয় ত্রৈমাসিক', 'months' => [10, 11, 12]],
            ['name_en' => 'Quarter 3', 'name_bn' => 'তৃতীয় ত্রৈমাসিক',   'months' => [1, 2, 3]],
            ['name_en' => 'Quarter 4', 'name_bn' => 'চতুর্থ ত্রৈমাসিক',   'months' => [4, 5, 6]],
        ];
        foreach ($quarters as $q) {
            Quarter::updateOrCreate(['name_en' => $q['name_en']], $q + ['status' => 1]);
        }
    }
}
```

**database/seeders/EconomicCodeSeeder.php**
```php
<?php

namespace Database\Seeders;

use App\Models\EconomicCode;
use Illuminate\Database\Seeder;

// Chart of accounts. Two level-1 roots (Expenditure / Income), taken from the structure of the
// DAE FMIS seed file. Level-2 codes below them are the codes used for entries and for the AI classifier.
class EconomicCodeSeeder extends Seeder
{
    public function run(): void
    {
        $roots = [
            ['code' => '2000', 'name_en' => 'Expenditure', 'name_bn' => 'ব্যয়', 'type' => 'expense'],
            ['code' => '4000', 'name_en' => 'Income',      'name_bn' => 'আয়',   'type' => 'income'],
        ];
        $rootId = [];
        foreach ($roots as $r) {
            $row = EconomicCode::updateOrCreate(['code' => $r['code']], $r + ['level' => 1, 'status' => 1]);
            $rootId[$r['type']] = $row->id;
        }

        $codes = [
            // expense
            ['2101', 'Basic Pay',                      'মৌলিক বেতন',                   'expense'],
            ['2102', 'Allowances',                     'ভাতা',                         'expense'],
            ['2103', 'Overtime Pay',                   'ওভারটাইম বেতন',                 'expense'],
            ['2201', 'Utilities (Power/Gas/Water)',    'বিদ্যুৎ, গ্যাস ও পানি',          'expense'],
            ['2202', 'Fuel & Lubricants',              'জ্বালানি ও লুব্রিকেন্ট',         'expense'],
            ['2203', 'Telephone & Internet',           'টেলিফোন ও ইন্টারনেট',            'expense'],
            ['2204', 'Postage & Courier',              'ডাক ও কুরিয়ার',                'expense'],
            ['2301', 'Office Supplies & Stationery',   'অফিস সামগ্রী ও স্টেশনারি',       'expense'],
            ['2302', 'Printing & Publications',        'মুদ্রণ ও প্রকাশনা',              'expense'],
            ['2303', 'Library Books',                  'গ্রন্থাগার বই',                 'expense'],
            ['2401', 'Building Maintenance & Repair',  'ভবন মেরামত ও রক্ষণাবেক্ষণ',     'expense'],
            ['2402', 'Equipment Maintenance',          'যন্ত্রপাতি মেরামত',              'expense'],
            ['2403', 'Transportation Services',        'পরিবহন সেবা',                  'expense'],
            ['2404', 'Travel & Daily Allowance',       'ভ্রমণ ভাতা ও দৈনিক ভাতা',       'expense'],
            ['2501', 'Computer & Accessories',         'কম্পিউটার ও আনুষঙ্গিক',          'expense'],
            ['2502', 'Office Furniture',               'অফিস আসবাবপত্র',               'expense'],
            ['2503', 'Vehicle Purchase',               'যানবাহন ক্রয়',                 'expense'],
            ['2504', 'Lab Equipment',                  'ল্যাব যন্ত্রপাতি',               'expense'],
            ['2601', 'Training & Workshop',            'প্রশিক্ষণ ও কর্মশালা',           'expense'],
            ['2602', 'Seminar & Conference',           'সেমিনার ও সম্মেলন',             'expense'],
            ['2603', 'Consultancy Service',            'পরামর্শ সেবা',                  'expense'],
            ['2604', 'Research & Survey',              'গবেষণা ও জরিপ',                 'expense'],
            ['2701', 'Contingencies',                  'আনুষঙ্গিক খরচ',                 'expense'],
            // income
            ['4101', 'Government Grant',               'সরকারি অনুদান',                 'income'],
            ['4102', 'Project Allocation',             'প্রকল্প বরাদ্দ',                'income'],
            ['4201', 'Training Fees',                  'প্রশিক্ষণ ফি',                  'income'],
            ['4202', 'Service Charges',                'সার্ভিস চার্জ',                 'income'],
            ['4203', 'Rental Income',                  'ভাড়া আয়',                     'income'],
            ['4204', 'Miscellaneous Income',           'বিবিধ আয়',                     'income'],
        ];

        foreach ($codes as [$code, $en, $bn, $type]) {
            EconomicCode::updateOrCreate(['code' => $code], [
                'name_en'   => $en,
                'name_bn'   => $bn,
                'type'      => $type,
                'level'     => 2,
                'parent_id' => $rootId[$type],
                'status'    => 1,
            ]);
        }
    }
}
```

**database/seeders/DemoDataSeeder.php**
```php
<?php

namespace Database\Seeders;

use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\EconomicCode;
use App\Models\Expenditure;
use App\Models\FinancialYear;
use App\Models\Income;
use App\Models\Quarter;
use Illuminate\Database\Seeder;

/**
 * Generates 41 months of dummy data (July 2023 - November 2026) for 3 cost centers.
 * It is random but REPEATABLE: the fixed seed (mt_srand 42) gives the same numbers every run.
 * Some entries are deliberately inflated ("seeded anomalies", marked in remarks) so we can
 * later check whether the anomaly detector finds them.
 */
class DemoDataSeeder extends Seeder
{
    private const MONTHS = 41; // Jul 2023 .. Nov 2026

    // code => [base monthly amount for scale 1.0, noise fraction]
    private const EXPENSE = [
        '2101' => [300000, 0.01], // Basic Pay
        '2102' => [50000, 0.02],  // Allowances
        '2201' => [20000, 0.10],  // Utilities
        '2203' => [10000, 0.05],  // Telephone & Internet
        '2301' => [15000, 0.25],  // Office Supplies
        '2401' => [20000, 0.30],  // Building Maintenance
        '2404' => [25000, 0.20],  // Travel & DA
        '2501' => [18000, 0.40],  // Computer & Accessories
        '2601' => [22000, 0.20],  // Training & Workshop
    ];

    private const INCOME = [
        '4101' => [0, 0.0],       // Government Grant (quarterly lump sum, computed)
        '4201' => [40000, 0.25],  // Training Fees
        '4203' => [30000, 0.02],  // Rental Income
        '4204' => [5000, 0.60],   // Miscellaneous Income
    ];

    // [cost center index, month index, code, multiplier]
    private const ANOMALIES = [
        [0, 14, '2501', 6], [1, 22, '2401', 5], [2, 30, '2404', 7],
        [0, 33, '2301', 8], [1, 38, '2501', 6], [0, 20, '4204', 15],
    ];

    private array $scale = [1.0, 0.6, 0.45]; // size of each cost center

    public function run(): void
    {
        mt_srand(42);

        // Re-runnable: remove old transactions (detail rows are removed by the foreign key cascade).
        Budget::query()->delete();
        Income::query()->delete();
        Expenditure::query()->delete();

        $centers = CostCenter::orderBy('code')->take(3)->get();
        $years   = FinancialYear::orderBy('start_date')->get()->values();
        $codes   = EconomicCode::pluck('id', 'code');
        $names   = EconomicCode::get()->keyBy('code');
        $quarter = [];
        foreach (Quarter::all() as $q) {
            foreach ($q->months as $m) {
                $quarter[$m] = $q->id;
            }
        }

        $snap = fn (string $c) => ['code' => $c, 'name' => $names[$c]->name_en, 'level' => $names[$c]->level];

        foreach ($centers as $ci => $cc) {
            // ---- budgets: one per cost center per financial year (annual allocation) ----
            foreach ($years as $yi => $fy) {
                // cost center 2 is deliberately under-budgeted in the last 2 years -> overrun risk
                $factor = ($ci === 1 && $yi >= 2) ? 0.88 : 1.05;
                $budget = Budget::create([
                    'cost_center_id' => $cc->id, 'financial_year_id' => $fy->id, 'type' => 'expense',
                    'fund_type' => 'revenue', 'status' => 'approved', 'approved_at' => now(),
                    'remarks' => 'Annual allocation (demo)',
                ]);
                foreach (self::EXPENSE as $code => $cfg) {
                    $annual = 0;
                    for ($k = 0; $k < 12; $k++) {
                        $annual += $this->expected($code, $yi * 12 + $k, $ci);
                    }
                    $amount = $this->round($annual * $factor);
                    $budget->details()->create([
                        'economic_code_id' => $codes[$code], 'economic_code_snapshot' => $snap($code),
                        'demand_amount' => $amount, 'allocation_amount' => $amount,
                    ]);
                }
            }

            // ---- monthly expenditure and income ----
            for ($m = 0; $m < self::MONTHS; $m++) {
                $yi = intdiv($m, 12);
                $cal = (($m + 6) % 12) + 1; // calendar month: m=0 is July
                $base = [
                    'cost_center_id' => $cc->id, 'financial_year_id' => $years[$yi]->id,
                    'quarter_id' => $quarter[$cal], 'month_id' => $cal, 'fund_type' => 'revenue', 'status' => 'approved',
                    'approved_at' => now(),
                ];

                $exp = Expenditure::create($base + ['remarks' => 'Monthly expenditure (demo)']);
                foreach (self::EXPENSE as $code => [$b, $noise]) {
                    [$amount, $flag] = $this->actual($code, $m, $ci, $noise);
                    $exp->details()->create([
                        'economic_code_id' => $codes[$code], 'economic_code_snapshot' => $snap($code),
                        'amount' => $amount, 'remarks' => $flag,
                    ]);
                }

                $inc = Income::create($base + ['remarks' => 'Monthly income (demo)']);
                foreach (self::INCOME as $code => [$b, $noise]) {
                    if ($code === '4101') {
                        // grant arrives in July, October, January, April (start of each quarter)
                        if (! in_array($cal, [7, 10, 1, 4], true)) {
                            continue;
                        }
                        $amount = $this->round(3 * 0.85 * $this->monthlyExpenseTotal($m, $ci));
                        $flag = null;
                    } else {
                        [$amount, $flag] = $this->actual($code, $m, $ci, $noise);
                    }
                    $inc->details()->create([
                        'economic_code_id' => $codes[$code], 'economic_code_snapshot' => $snap($code),
                        'income_amount' => $amount, 'source' => 'demo', 'remarks' => $flag,
                    ]);
                }
            }
        }
    }

    // Expected (noise-free) monthly amount: base x center size x slow inflation x seasonality.
    private function expected(string $code, int $m, int $ci): float
    {
        $cfg = self::EXPENSE[$code] ?? self::INCOME[$code];
        $cal = (($m + 6) % 12) + 1;
        $value = $cfg[0] * $this->scale[$ci] * (1.008 ** $m);

        if ($code === '2101') {
            $value *= 1.05 ** intdiv($m, 12); // salary step each July
        }
        $season = match ($code) {
            '2201' => in_array($cal, [4, 5, 6]) ? 1.25 : (in_array($cal, [12, 1, 2]) ? 0.9 : 1.0), // summer power use
            '2501' => $cal === 6 ? 2.0 : ($cal === 5 ? 1.3 : 1.0),                                  // year-end purchases
            '2601' => in_array($cal, [9, 10, 11, 3]) ? 1.4 : 0.8,                                   // training season
            '2404' => in_array($cal, [11, 12]) ? 1.3 : 1.0,
            default => 1.0,
        };

        return $value * $season;
    }

    private function monthlyExpenseTotal(int $m, int $ci): float
    {
        return array_sum(array_map(fn ($c) => $this->expected($c, $m, $ci), array_keys(self::EXPENSE)));
    }

    // Expected amount + random noise, or an inflated value if this entry is a seeded anomaly.
    private function actual(string $code, int $m, int $ci, float $noise): array
    {
        $value = $this->expected($code, $m, $ci) * (1 + $noise * (mt_rand() / mt_getrandmax() * 2 - 1));
        $flag = null;
        foreach (self::ANOMALIES as [$aci, $am, $acode, $mult]) {
            if ($aci === $ci && $am === $m && $acode === $code) {
                $value *= $mult;
                $flag = 'seeded-anomaly';
            }
        }

        return [$this->round($value), $flag];
    }

    private function round(float $v): float
    {
        return round($v / 100) * 100;
    }
}
```

**database/seeders/DatabaseSeeder.php**
```php
<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo accounts (change passwords before any real use).
        $users = [
            ['username' => 'admin',   'name' => 'System Admin',   'email' => 'admin@smartfmis.test',   'role' => 'admin'],
            ['username' => 'officer', 'name' => 'Finance Officer', 'email' => 'officer@smartfmis.test', 'role' => 'officer'],
            ['username' => 'viewer',  'name' => 'Report Viewer',  'email' => 'viewer@smartfmis.test',  'role' => 'viewer'],
        ];

        foreach ($users as $u) {
            User::updateOrCreate(
                ['username' => $u['username']],
                $u + ['password' => 'password123', 'status' => 1] // 'hashed' cast encrypts it
            );
        }

        // Order matters: lookups and codes first, then transactions that point to them.
        $this->call([
            LookupSeeder::class,
            EconomicCodeSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
```

### Step 1.9: Transaction APIs (budgets, incomes, expenditures) with approval workflow  [DONE, tested]
**What / why:** These endpoints let the app list, create, edit and approve the money records. Each record has a header (cost center, year, month, status) and detail lines (one per economic code with an amount). This is the data the AI reads.
Commands run:
```powershell
php artisan make:controller BudgetController --api
php artisan make:controller IncomeController --api
php artisan make:controller ExpenditureController --api
```
**Design (explain this to your supervisor):**
- One base class `TransactionController` holds all shared logic. The three controllers only say which model, which amount column and which validation rules. Budget = `allocation_amount`, Income = `income_amount`, Expenditure = `amount`.
- **Header and lines are saved together inside one database transaction.** If any line fails, nothing is saved, so there are no half-saved records.
- **Status workflow:** `draft -> submitted -> approved`, or `submitted -> rejected -> (edit) -> draft`. Only draft and rejected records can be edited. Only draft records can be deleted. Approved records are locked.
- **Maker-checker control:** the person who created a record cannot approve it. This is a standard financial-control rule.
- **Audit trail:** `created_by`, `approved_by` and `approved_at` are stored. A rejection reason is added to the remarks.
- **Code snapshot:** each line stores a copy of the economic code name at entry time (`economic_code_snapshot`), so old records stay correct if a code is renamed.
- **Data scope:** a user tied to a cost center (`users.cost_center_id`) only sees and writes that cost center's records; others get HTTP 403.
- **Validation:** required fields, valid ids, month 1 to 12, amounts must be numbers >= 0, at least one line, no repeated code in one record. Bad input returns HTTP 422 with the reason.
- List filters: `?cost_center_id=&financial_year_id=&quarter_id=&month_id=&status=&type=&per_page=20`. Each row also has `total_amount` (sum of its lines).

Endpoints (`{res}` = `budgets`, `incomes` or `expenditures`):
| Method | URL | Who |
|---|---|---|
| GET | /api/{res}, /api/{res}/{id} | any logged-in user |
| POST | /api/{res} | admin, officer |
| PUT | /api/{res}/{id} | admin, officer (draft/rejected only) |
| DELETE | /api/{res}/{id} | admin, officer (draft only) |
| POST | /api/{res}/{id}/submit | admin, officer |
| POST | /api/{res}/{id}/approve | admin |
| POST | /api/{res}/{id}/reject  body `{"reason":"..."}` | admin |

**Test I ran (in-process on a throw-away copy of the database; your real data was not changed). All results matched what was expected:**
| Case | Expected | Result |
|---|---|---|
| List expenditures | 123 rows, with total per row | OK |
| Viewer tries to create | 403 | 403 |
| Officer sends incomplete data | 422 | 422 |
| Officer creates expenditure with 2 lines | 201, status draft | 201 |
| Admin approves a draft | 422 | 422 |
| Officer submits | 200 | 200 |
| Edit a submitted record | 422 | 422 |
| Officer tries to approve | 403 | 403 |
| Admin approves | 200, approver recorded | 200, approved_by = System Admin |
| Delete an approved record | 422 | 422 |
| Admin rejects, officer edits, record returns to draft, then delete | 200 / 200 / 200 | OK |
| Budget and income create | 201 | 201 |
| Officer tied to Training Wing writes to another cost center | 403 | 403 |
| Same officer lists expenditures | only own cost center (41 rows) | 41 |
Note: the officer's `cost_center_id` was set only in the throw-away copy.

**Manual test for you (Git Bash, server running):**
```bash
OFF=$(curl -s -X POST http://127.0.0.1:8000/api/auth/login -H "Content-Type: application/json" -d '{"username":"officer","password":"password123"}' | python -c "import sys,json;print(json.load(sys.stdin)['token'])")
curl -s "http://127.0.0.1:8000/api/expenditures?per_page=2" -H "Authorization: Bearer $OFF"
```

#### Step 1.9 files with full code

**app/Http/Controllers/TransactionController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\EconomicCode;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Shared logic for Budget, Income and Expenditure (header + detail lines + approval workflow).
 *
 * Status flow:  draft -> submitted -> approved
 *                          \-> rejected -> (edit) -> draft
 * Only draft / rejected records can be edited or deleted. Approved records are locked.
 */
abstract class TransactionController extends Controller
{
    /** @var class-string<\Illuminate\Database\Eloquent\Model> */
    protected string $model;

    /** Name of the money column inside the detail table. */
    protected string $amountColumn;

    /** Extra header validation rules (child class). */
    abstract protected function headerRules(): array;

    /** Extra detail-line fields, e.g. ['source' => 'nullable|string'] (child class). */
    protected function extraDetailRules(): array
    {
        return [];
    }

    // ------------------------------------------------------------------ read

    // GET /api/xxx?cost_center_id=&financial_year_id=&status=&month_id=&per_page=20
    public function index(Request $request)
    {
        $query = $this->model::query()
            ->with(['costCenter:id,code,name_en', 'financialYear:id,name'])
            ->withSum('details as total_amount', $this->amountColumn)
            ->latest('id');

        $this->scopeToUser($query);

        foreach (['cost_center_id', 'financial_year_id', 'quarter_id', 'month_id', 'status', 'type'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->input($f));
            }
        }

        return $query->paginate($request->integer('per_page', 20));
    }

    public function show(int $id)
    {
        return $this->find($id, ['costCenter', 'financialYear', 'quarter', 'details.economicCode:id,code,name_en', 'creator:id,name', 'approver:id,name']);
    }

    // ----------------------------------------------------------------- write

    public function store(Request $request)
    {
        $data = $request->validate($this->allRules());
        $this->assertOwnCostCenter($data['cost_center_id']);

        $row = DB::transaction(function () use ($data) {
            $row = $this->model::create(Arr::except($data, 'details') + [
                'status' => 'draft', 'created_by' => auth('api')->id(),
            ]);
            $this->saveLines($row, $data['details']);

            return $row;
        });

        return response()->json($this->find($row->id, ['details']), 201);
    }

    public function update(Request $request, int $id)
    {
        $row = $this->find($id);
        $this->assertEditable($row);

        $data = $request->validate($this->allRules());
        $this->assertOwnCostCenter($data['cost_center_id']);

        DB::transaction(function () use ($row, $data) {
            $row->update(Arr::except($data, 'details') + ['status' => 'draft']); // rejected -> draft again
            $row->details()->delete();
            $this->saveLines($row, $data['details']);
        });

        return $this->find($id, ['details']);
    }

    public function destroy(int $id)
    {
        $row = $this->find($id);
        if ($row->status !== 'draft') {
            return response()->json(['message' => 'Only draft records can be deleted'], 422);
        }
        $row->delete(); // detail lines are removed by the foreign key cascade

        return response()->json(['message' => 'Deleted']);
    }

    // -------------------------------------------------------------- workflow

    // POST /api/xxx/{id}/submit   (officer or admin)
    public function submit(int $id)
    {
        $row = $this->find($id);
        $this->assertEditable($row);
        $row->update(['status' => 'submitted']);

        return $row;
    }

    // POST /api/xxx/{id}/approve  (admin only)
    public function approve(int $id)
    {
        $row = $this->find($id);
        if ($row->status !== 'submitted') {
            return response()->json(['message' => 'Only submitted records can be approved'], 422);
        }
        // Maker-checker rule: the person who created a record cannot approve it.
        if ($row->created_by === auth('api')->id()) {
            return response()->json(['message' => 'You cannot approve a record you created'], 403);
        }
        $row->update(['status' => 'approved', 'approved_by' => auth('api')->id(), 'approved_at' => now()]);

        return $row;
    }

    // POST /api/xxx/{id}/reject   body: {"reason": "..."}   (admin only)
    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $row = $this->find($id);
        if ($row->status !== 'submitted') {
            return response()->json(['message' => 'Only submitted records can be rejected'], 422);
        }
        $row->update([
            'status'  => 'rejected',
            'remarks' => trim(($row->remarks ? $row->remarks.' | ' : '').'Rejected: '.$data['reason']),
        ]);

        return $row;
    }

    // --------------------------------------------------------------- helpers

    private function allRules(): array
    {
        return $this->headerRules() + [
            'details'                      => 'required|array|min:1',
            'details.*.economic_code_id'   => 'required|distinct|exists:economic_codes,id',
            'details.*.remarks'            => 'nullable|string|max:255',
        ] + $this->extraDetailRules();
    }

    private function saveLines($row, array $lines): void
    {
        $fields = array_map(fn ($k) => str_replace('details.*.', '', $k),
            array_filter(array_keys($this->extraDetailRules()), fn ($k) => str_starts_with($k, 'details.*.')));

        foreach ($lines as $line) {
            $code = EconomicCode::findOrFail($line['economic_code_id']);
            $row->details()->create(Arr::only($line, array_merge(['economic_code_id', 'remarks'], $fields)) + [
                // copy of the code name at entry time, so old records stay correct if the code is renamed
                'economic_code_snapshot' => ['code' => $code->code, 'name' => $code->name_en, 'level' => $code->level],
            ]);
        }
    }

    private function find(int $id, array $with = [])
    {
        $query = $this->model::query()->with($with);
        $this->scopeToUser($query);

        return $query->findOrFail($id);
    }

    private function assertEditable($row): void
    {
        if (! in_array($row->status, ['draft', 'rejected'], true)) {
            abort(422, 'Only draft or rejected records can be changed');
        }
    }

    // An officer tied to a cost center only sees that cost center's records.
    private function scopeToUser($query): void
    {
        $ccId = auth('api')->user()?->cost_center_id;
        if ($ccId) {
            $query->where('cost_center_id', $ccId);
        }
    }

    private function assertOwnCostCenter(int $costCenterId): void
    {
        $ccId = auth('api')->user()?->cost_center_id;
        if ($ccId && $ccId !== $costCenterId) {
            abort(403, 'You may only use your own cost center');
        }
    }
}
```

**app/Http/Controllers/BudgetController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\Budget;

class BudgetController extends TransactionController
{
    protected string $model = Budget::class;
    protected string $amountColumn = 'allocation_amount';

    protected function headerRules(): array
    {
        return [
            'cost_center_id'    => 'required|exists:cost_centers,id',
            'financial_year_id' => 'required|exists:financial_years,id',
            'quarter_id'        => 'nullable|exists:quarters,id',
            'type'              => 'required|in:income,expense',
            'fund_type'         => 'nullable|string|max:50',
            'remarks'           => 'nullable|string|max:500',
        ];
    }

    protected function extraDetailRules(): array
    {
        return [
            'details.*.demand_amount'     => 'nullable|numeric|min:0',
            'details.*.allocation_amount' => 'required|numeric|min:0',
        ];
    }
}
```

**app/Http/Controllers/IncomeController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\Income;

class IncomeController extends TransactionController
{
    protected string $model = Income::class;
    protected string $amountColumn = 'income_amount';

    protected function headerRules(): array
    {
        return [
            'cost_center_id'    => 'required|exists:cost_centers,id',
            'financial_year_id' => 'required|exists:financial_years,id',
            'quarter_id'        => 'nullable|exists:quarters,id',
            'month_id'          => 'required|integer|between:1,12',
            'fund_type'         => 'nullable|string|max:50',
            'remarks'           => 'nullable|string|max:500',
        ];
    }

    protected function extraDetailRules(): array
    {
        return [
            'details.*.income_amount' => 'required|numeric|min:0',
            'details.*.source'        => 'nullable|string|max:255',
        ];
    }
}
```

**app/Http/Controllers/ExpenditureController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\Expenditure;

class ExpenditureController extends TransactionController
{
    protected string $model = Expenditure::class;
    protected string $amountColumn = 'amount';

    protected function headerRules(): array
    {
        return [
            'cost_center_id'    => 'required|exists:cost_centers,id',
            'financial_year_id' => 'required|exists:financial_years,id',
            'quarter_id'        => 'nullable|exists:quarters,id',
            'month_id'          => 'required|integer|between:1,12',
            'fund_type'         => 'nullable|string|max:50',
            'remarks'           => 'nullable|string|max:500',
        ];
    }

    protected function extraDetailRules(): array
    {
        return [
            'details.*.amount' => 'required|numeric|min:0',
        ];
    }
}
```

**routes/api.php**
```php
<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CostCenterController;
use App\Http\Controllers\EconomicCodeController;
use App\Http\Controllers\ExpenditureController;
use App\Http\Controllers\FinancialYearController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\QuarterController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Any logged-in user: read-only
Route::middleware('auth:api')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Setup tables
    Route::apiResource('cost-centers', CostCenterController::class)->only(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->only(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->only(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->only(['index', 'show']);

    // Transactions
    Route::apiResource('budgets', BudgetController::class)->only(['index', 'show']);
    Route::apiResource('incomes', IncomeController::class)->only(['index', 'show']);
    Route::apiResource('expenditures', ExpenditureController::class)->only(['index', 'show']);
});

// Admin only: setup data
Route::middleware(['auth:api', 'role:admin'])->group(function () {
    Route::apiResource('cost-centers', CostCenterController::class)->except(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->except(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->except(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->except(['index', 'show']);

    // Approval
    foreach (['budgets' => BudgetController::class, 'incomes' => IncomeController::class, 'expenditures' => ExpenditureController::class] as $path => $ctrl) {
        Route::post("/$path/{id}/approve", [$ctrl, 'approve']);
        Route::post("/$path/{id}/reject", [$ctrl, 'reject']);
    }
});

// Admin or officer: enter data and submit it
Route::middleware(['auth:api', 'role:admin,officer'])->group(function () {
    Route::apiResource('budgets', BudgetController::class)->except(['index', 'show']);
    Route::apiResource('incomes', IncomeController::class)->except(['index', 'show']);
    Route::apiResource('expenditures', ExpenditureController::class)->except(['index', 'show']);

    foreach (['budgets' => BudgetController::class, 'incomes' => IncomeController::class, 'expenditures' => ExpenditureController::class] as $path => $ctrl) {
        Route::post("/$path/{id}/submit", [$ctrl, 'submit']);
    }
});
```

---

## Phase 2: AI service (Python + FastAPI)

### Step 2.1: Python environment and /health endpoint  [DONE]
**What / why:** The AI runs as a separate small web service (FastAPI) on port 8001. Laravel sends it numbers over HTTP and shows the answer; the AI never touches the database. A **virtual environment** (`.venv`) keeps this project's Python packages separate from the rest of the computer. `requirements.txt` lists the packages so anyone can rebuild the environment with one command.
Commands run:
```powershell
cd "D:\Project Documents\SmartFMISi-service"
python -m venv .venv
.venv\Scriptsctivate
pip install fastapi uvicorn scikit-learn xgboost numpy pandas
```
Result: all packages installed on Python 3.14.7 (no need to switch to 3.12): fastapi 0.165, scikit-learn 1.9.1, xgboost 3.4.1, numpy 2.5.5, pandas 3.1.2, uvicorn 0.55. Only a harmless "new pip version available" notice.
Packages and what they are for: `fastapi` + `uvicorn` = the web service; `numpy` + `pandas` = number and table handling; `scikit-learn` = Linear Regression, Random Forest, Isolation Forest, TF-IDF + SVM; `xgboost` = gradient boosting forecaster.
Note: we did NOT install `torch` (about 2 GB). LSTM / BERT are left as optional future work.
Checked by me: `main.py` imports without errors, `health()` returns the expected answer, and the route `/health` is registered.

**Command run:**
```powershell
uvicorn main:app --reload --port 8001
```
Result: http://127.0.0.1:8001/health returned `{"status":"ok","service":"smartfmis-ai","version":"0.1.0"}`.
Then open http://127.0.0.1:8001/health in the browser. Expected: `{"status":"ok","service":"smartfmis-ai","version":"0.1.0"}`. Interactive docs (Swagger): http://127.0.0.1:8001/docs

**ai-service/requirements.txt**
```
fastapi>=0.115
uvicorn>=0.30
scikit-learn>=1.5
xgboost>=2.0
numpy>=2.0
pandas>=2.2
```

**ai-service/main.py**
```python
from fastapi import FastAPI

app = FastAPI(title="SmartFMIS AI Service", version="0.1.0")


@app.get("/health")
def health():
    """Laravel (and you) can call this to check that the AI service is alive."""
    return {"status": "ok", "service": "smartfmis-ai", "version": "0.1.0"}
```

### Step 2.2: Forecast endpoint `/forecast`  [DONE]
**What / why:** Predict the next months of expenditure (or income) and compare several models so we can show which one is best. This is the first thesis result.
**Theory (simple):**
- A time series is turned into a normal table: each row = the last 3 months, target = the next month. Then any regression model can learn from it.
- **Fix of the old project's weakness:** the old code used only "month number" as input, so Random Forest / XGBoost predicted a flat line (trees cannot extend a trend). Here each 3-month window is divided by its own average, so the models learn the *shape* and still work when the numbers grow.
- **Models compared:** Naive (= "same as last month", the baseline every model must beat), Linear Regression, Random Forest, XGBoost.
- **Walk-forward validation:** for each of the last 6 months, train only on the months before it and predict it. This copies real use (no peeking at the future) and is more honest than one random split.
- **Metrics:** MAE (average error in money), RMSE (punishes big errors), MAPE (% error), R2 (1 = perfect, 0 = no better than the average).
- Multi-month forecast is done one month at a time; each prediction becomes input for the next one.
- By default the best model (lowest MAE) is used; `model` can force one.
**Files:** new `ai-service/forecast.py` (logic) and updated `ai-service/main.py` (endpoint `POST /forecast`). No new package needed.
Request body: `series` (at least 12 monthly totals, oldest first), `horizon` (1 to 12, default 3), `model` (optional), `start_month` (optional, calendar month of the first value, 7 = July).

**Result of my test on the seeded data (41 months, approved expenditure; only read from the database):**
| Cost center | Model | MAE | MAPE % | R2 |
|---|---|---|---|---|
| Head Office | Naive | 19,800 | 2.75 | -0.14 |
| Head Office | Linear | 31,345 | 4.42 | -3.07 |
| Head Office | Random Forest | 18,839 | 2.62 | -0.16 |
| Head Office | **XGBoost (best)** | **16,594** | **2.30** | 0.12 |
| Training Wing | Naive | 33,517 | 6.97 | -0.73 |
| Training Wing | Linear | 29,409 | 6.04 | -0.28 |
| Training Wing | Random Forest | 26,700 | 5.43 | -0.17 |
| Training Wing | **XGBoost (best)** | **24,481** | **4.99** | -0.07 |
Forecast next 3 months: Head Office 747,039 / 783,762 / 756,563; Training Wing 463,333 / 468,052 / 461,577.
**How to read this honestly (good for the viva):**
1. XGBoost beats the naive baseline on both cost centers, but only by 10 to 16%. Monthly spending is noisy, so R2 stays near zero. Say this openly; do not oversell.
2. Linear Regression is worst on Head Office (R2 -3). With only 35 training rows, a straight-line model is unstable on a window of 3 months.
3. **Experiment:** adding month-of-year as an input made things worse here (Head Office MAE: Random Forest 13,969 without vs 18,839 with; Linear 18,570 without vs 31,345 with). With about 35 rows there is too little data to learn seasonality, and the seasonal pattern differs per expense code. So `start_month` is optional and off by default. Report this as a finding and as future work (more years of data, or forecasting each expense code separately).

**Test (Git Bash; the server from Step 2.1 reloads by itself):**
```bash
curl -s -X POST http://127.0.0.1:8001/forecast -H "Content-Type: application/json" -d '{"type":"expenditure","series":[100,105,98,110,115,120,118,125,130,128,135,140,138,145],"horizon":3}'
```
Or open http://127.0.0.1:8001/docs, choose POST /forecast, click "Try it out".

**Your curl test result:** the output matched my test exactly: `model_used: xgboost`, `predictions: [150.69, 148.56, 156.27]`, XGBoost MAE 0.39 (best), Naive MAE 4.5. Step 2.2 works.

#### Step 2.2 files with full code

**ai-service/forecast.py**
```python
"""Monthly forecasting: compare Naive, Linear Regression, Random Forest and XGBoost.

Idea: turn the time series into a normal table.
    row = the last N months (+ month-of-year)   ->   target = the next month
Every window is divided by its own average, so the models learn the *shape*
(trend / seasonality) instead of the absolute size. This also lets tree models
(Random Forest, XGBoost) handle series that grow over time.
"""
import numpy as np
from sklearn.ensemble import RandomForestRegressor
from sklearn.linear_model import LinearRegression
from xgboost import XGBRegressor

N_LAGS = 3
MODELS = ["linear", "random_forest", "xgboost"]


def _make_model(name):
    if name == "random_forest":
        return RandomForestRegressor(n_estimators=100, random_state=42)
    if name == "xgboost":
        return XGBRegressor(n_estimators=100, max_depth=3, learning_rate=0.1, random_state=42)
    return LinearRegression()


def _month_features(month):
    """Month of year as a circle (so December is next to January)."""
    angle = 2 * np.pi * (month - 1) / 12
    return [np.sin(angle), np.cos(angle)]


def _row(window, month):
    """One feature row from the last N values. month = calendar month of the value to predict (or None)."""
    scale = float(np.mean(window)) or 1.0
    feats = list(np.array(window) / scale)
    if month is not None:
        feats += _month_features(month)
    return feats, scale


def _month_of(index, start_month):
    return None if start_month is None else (start_month - 1 + index) % 12 + 1


def _build_table(y, start_month):
    X, t = [], []
    for i in range(N_LAGS, len(y)):
        feats, scale = _row(y[i - N_LAGS:i], _month_of(i, start_month))
        X.append(feats)
        t.append(y[i] / scale)
    return np.array(X), np.array(t)


def _fit_predict_next(name, history, start_month):
    """Train on `history` and predict the single next value."""
    X, t = _build_table(history, start_month)
    model = _make_model(name).fit(X, t)
    feats, scale = _row(history[-N_LAGS:], _month_of(len(history), start_month))
    return float(model.predict([feats])[0] * scale)


def _metrics(actual, predicted):
    a, p = np.array(actual), np.array(predicted)
    err = a - p
    ss_tot = float(np.sum((a - a.mean()) ** 2))
    return {
        "mae": round(float(np.mean(np.abs(err))), 2),
        "rmse": round(float(np.sqrt(np.mean(err ** 2))), 2),
        "mape": round(float(np.mean(np.abs(err / a)) * 100), 2),
        "r2": round(1 - float(np.sum(err ** 2)) / ss_tot, 4) if ss_tot else 0.0,
    }


def compare_models(series, start_month=None, test_size=None):
    """Walk-forward test: for each of the last `test_size` months, train only on the months before it
    and predict it. This mimics real use (no peeking into the future). Returns metrics per model."""
    y = list(map(float, series))
    n = len(y)
    test_size = test_size or min(6, max(2, n // 5))
    first_test = n - test_size
    actual = y[first_test:]

    results = {"naive": _metrics(actual, [y[i - 1] for i in range(first_test, n)])}  # "same as last month"
    for name in MODELS:
        preds = [_fit_predict_next(name, y[:i], start_month) for i in range(first_test, n)]
        results[name] = _metrics(actual, preds)
    return results


def forecast(series, horizon=3, model=None, start_month=None):
    """Compare all models, then forecast `horizon` months with `model` (default: lowest MAE)."""
    y = list(map(float, series))
    comparison = compare_models(y, start_month)
    best = min(MODELS, key=lambda m: comparison[m]["mae"])
    chosen = model if model in MODELS else best

    history = y[:]
    predictions = []
    for _ in range(horizon):  # one month at a time; each prediction becomes input for the next
        nxt = _fit_predict_next(chosen, history, start_month)
        predictions.append(round(nxt, 2))
        history.append(nxt)

    return {
        "model_used": chosen,
        "best_model": best,
        "predictions": predictions,
        "comparison": comparison,
    }
```

**ai-service/main.py**
```python
from fastapi import FastAPI
from pydantic import BaseModel, Field

import forecast as fc

app = FastAPI(title="SmartFMIS AI Service", version="0.1.0")


@app.get("/health")
def health():
    """Laravel (and you) can call this to check that the AI service is alive."""
    return {"status": "ok", "service": "smartfmis-ai", "version": "0.1.0"}


class ForecastRequest(BaseModel):
    type: str = "expenditure"                       # expenditure | income
    series: list[float] = Field(min_length=12)      # monthly totals, oldest first
    horizon: int = Field(default=3, ge=1, le=12)    # how many months ahead
    model: str | None = None                        # linear | random_forest | xgboost (default: best one)
    start_month: int | None = Field(default=None, ge=1, le=12)  # calendar month of series[0] (7 = July)


@app.post("/forecast")
def forecast(req: ForecastRequest):
    result = fc.forecast(req.series, req.horizon, req.model, req.start_month)
    return {"type": req.type, "n": len(req.series), "horizon": req.horizon, **result}
```

#### Step 2.2 plain-language explanation of the code (সহজ ব্যাখ্যা, for learning and the viva)

**Big picture in one line:** AI looks for a pattern in old months and uses it to guess the next month.
Example training table the models learn from (each row = last 3 months -> next month):
| Last 3 months | Next month (answer) |
|---|---|
| 70, 72, 75 | 77 |
| 72, 75, 77 | 80 |
| 75, 77, 80 | 82 |
41 months of data give about 38 such rows.

**The 4 methods compared:** Naive = "same as last month" (the minimum every model must beat); Linear Regression = draws a straight line; Random Forest = 100 decision trees, takes their average; XGBoost = builds trees one by one, each fixing the mistakes of the previous one.

**Walk-forward test (the honest exam):** hide one of the last 6 months, train only on the months before it, guess it, compare with the real value, repeat for 6 months, then average the error. The model never sees the future.

**main.py (the door):**
- `app = FastAPI(...)`: the web service that `uvicorn main:app` runs.
- `@app.get("/health")`: opening /health tells you the service is alive.
- `class ForecastRequest`: the form rules. `series` = monthly totals (at least 12), `horizon` = months ahead (1 to 12, default 3), `model` = optional, `start_month` = optional calendar month of the first value (7 = July). Wrong input is rejected automatically.
- `@app.post("/forecast")`: receives the data, passes it to `forecast.py`, and returns the result with `type`, `n` and `horizon` added.

**forecast.py (the brain), function by function:**
1. `N_LAGS = 3`, `MODELS = [...]`: look at the previous 3 months; the three AI methods (Naive is calculated separately).
2. `_make_model(name)`: a factory that creates the chosen model. `n_estimators=100` = 100 trees, `max_depth=3` = simple trees (less memorising), `random_state=42` = same result every run.
3. `_month_features(month)`: puts months on a circle (sin/cos) so December is next to January. Optional and off by default.
4. `_row(window, month)`: divides the 3 values by their own average, e.g. [300000, 330000, 360000] becomes [0.91, 1.0, 1.09]. The model learns the shape (rising), not the big numbers. `scale` is kept so the answer can be multiplied back to money. This fixes the old project's flat-line problem.
5. `_build_table(y, start_month)`: builds the training table. X = previous 3 months (divided by their average); t = the real next month (divided by the same average).
6. `_fit_predict_next(name, history, start_month)`: build table, train the model (`.fit`), take the last 3 months, predict (`.predict`), multiply by `scale` to get money.
7. `_metrics(actual, predicted)`: the marksheet. MAE = average error in money (lower is better); RMSE = punishes big errors; MAPE = % error; R2 = 1 perfect, 0 = no better than the average.
8. `compare_models(series, start_month)`: walk-forward test on the last 6 months for Naive and the three models; returns one marksheet per model.
9. `forecast(series, horizon, model, start_month)`: runs `compare_models`, picks the model with the lowest MAE (`best`) unless the user forced one (`chosen`), then predicts month by month; each prediction is added to the history and used to predict the next month.

**Flow:** data in (main.py) -> marksheets and best model (compare_models) -> 3-month guess with the best model (forecast) -> answer out (main.py).

#### What `/forecast` finally returns (real output for the 14-point example series [100,105,98,110,115,120,118,125,130,128,135,140,138,145], horizon 3)
```json
{
  "type": "expenditure",
  "n": 14,
  "horizon": 3,
  "model_used": "xgboost",
  "best_model": "xgboost",
  "predictions": [150.69, 148.56, 156.27],
  "comparison": {
    "naive":         {"mae": 4.5,  "rmse": 5.15, "mape": 3.14, "r2": -1.1633},
    "linear":        {"mae": 3.57, "rmse": 4.13, "mape": 2.56, "r2": -0.3925},
    "random_forest": {"mae": 0.71, "rmse": 0.73, "mape": 0.5,  "r2": 0.9566},
    "xgboost":       {"mae": 0.39, "rmse": 0.46, "mape": 0.27, "r2": 0.9825}
  }
}
```
Meaning of each field:
- `type`, `n`, `horizon`: what you sent (kind of data, number of months given, months asked for).
- `model_used`: the model that produced `predictions`.
- `best_model`: the model with the lowest error in the walk-forward test.
- `predictions`: the guessed values for the next 3 months, in the same unit as the input.
- `comparison`: the marksheet of every model. This is the table for the thesis. Here XGBoost has the smallest MAE (0.39), so it was chosen.
Note: this small example series is a clean upward trend, so the errors are tiny. The real seeded data is noisier (see the table above).

#### Step 2.2 the four metrics explained (MAE, RMSE, MAPE, R2): মাপকাঠির সহজ ব্যাখ্যা
All four answer one question: **how far was the AI's guess from the real value?** Only the way of measuring differs.

Worked example (3 months):
| Month | Actual | AI guess | Error (actual - guess) |
|---|---|---|---|
| 1 | 100 | 98 | +2 |
| 2 | 110 | 115 | -5 |
| 3 | 120 | 118 | +2 |

1. **MAE (Mean Absolute Error)**: drop the plus/minus signs, then average the errors: (2 + 5 + 2) / 3 = **3**. Reading: "the AI is wrong by 3 on average". It is in the same unit as the data (money), so it is the easiest to read. Lower is better.
2. **RMSE (Root Mean Squared Error)**: square each error, average, then take the square root: sqrt((4 + 25 + 4) / 3) = sqrt(11) = **3.32**. Reading: like MAE, but one big mistake pushes it up. If RMSE is much bigger than MAE, the model sometimes makes a very large error, which is dangerous in finance. Lower is better.
3. **MAPE (Mean Absolute Percentage Error)**: divide each error by the real value and average: (2% + 4.5% + 1.7%) / 3 = **2.7%**. Reading: "the AI is wrong by 2.7% on average". Because it is a percentage, you can compare a big cost center with a small one. Lower is better. Rough guide: below 10% very good, 10 to 20% good, 20 to 50% acceptable, above 50% weak.
4. **R2 (R-squared)**: asks "how much better is the AI than always guessing the average?" Here the average is 110 and R2 = **0.84**. 1 = perfect, 0.8 to 1 = very good, 0.5 = so-so, 0 = no better than always saying the average, **negative = worse than saying the average**. Higher is better.

How to read our real result (Head Office):
| Model | MAE | MAPE | R2 |
|---|---|---|---|
| Naive | 19,800 | 2.75% | -0.14 |
| XGBoost | 16,594 | 2.30% | 0.12 |
- XGBoost makes smaller errors than Naive (MAE and MAPE), so it is better.
- R2 is low for both because monthly spending moves up and down randomly. The money is large and steady (salary), so the % error stays small, but the small month-to-month wiggles are hard to catch.
- Say this in the viva: "We use MAE and MAPE for the average error, RMSE to catch big mistakes, and R2 to see how much better the AI is than a plain average. XGBoost beat the Naive baseline on all of them."

### Step 2.3: Risk endpoint `/risk` and anomaly endpoint `/anomaly`  [CODE WRITTEN, test with curl below]
**What / why:** Two early-warning features. `/risk` says whether a budget will run out before the year ends. `/anomaly` finds unusually large or small entries in a monthly series.
New files: `ai-service/risk.py`, `ai-service/anomaly.py`; `main.py` updated with the two endpoints. No new package.

#### A. Risk (`/risk`): rule-based, fully explainable
**Idea (simple):** like fuel in a car. If you have used 70% of the budget and the year is 67% over, check the speed, not only the level.
1. **Speed** = average monthly spending (last 3 months if given, else spent / months passed).
2. **Projected year-end** = spent so far + speed x months left.
3. **Compare with budget:** projected above 100% = **HIGH**; 90 to 100% = **MEDIUM**; below 90% = **LOW**.
4. It also returns the expected overrun amount, the month the money may run out, and a list of plain-language `reasons`. This "why" is what makes the AI trustworthy for an officer.
**Honest note for the viva:** this is a rule-based risk score (a transparent formula), not a trained ML classifier. It is the right choice because we have only 3 cost centers x 4 years of budgets (too few for training) and officers need to see the reason. A trained classifier is future work once real data exists.
Request: `budget`, `spent`, `elapsed_months` (required); `total_months` (default 12), `series` (optional monthly spending).
My checks (formula test only):
| Case | Utilization | Projected | Result |
|---|---|---|---|
| Training Wing, month 8: budget 4,127,400, spent 2,900,000 | 70.3% | 105.4% | **HIGH**, overrun about 222,600, runs out around month 11.4 |
| Head Office, full year: budget 8,207,900, spent 7,973,500 | 97.1% | 97.1% | MEDIUM |
| Safe: budget 1,000,000, spent 300,000, month 6 | 30% | 60% | LOW |

#### B. Anomaly (`/anomaly`): two detectors on one monthly series
**Use it on ONE series, for example "Travel expense of the Training Wing".** (A whole-cost-center total hides a spike in one code.)
- **Step 0, remove the normal trend:** each value is divided by the median of its neighbouring months (window of 5). Result `ratio`: 1.0 = normal, 6.0 = six times the usual. So normal inflation or growth is not flagged.
- **Detector 1, robust z-score:** how far is the ratio from typical, measured with the median and MAD (a spike cannot hide itself by pulling the average).
- **Detector 2, Isolation Forest (ML):** an unsupervised model that isolates odd points quickly; it needs no labels.
- **Materiality rule (my fix):** a point is flagged only if it is also at least 50% away from the usual level. Without it, very stable lines like salary (about +-1%) flagged every small normal change.
- Each flagged point returns `ratio`, `z_score`, which detector found it, `confirmed_by_both`, and a reason such as "4.3x higher than the usual level of its neighbouring months".
**Evaluation against the 6 seeded anomalies (ground truth) on 36 series x 41 months = 1,476 points (read only from the database):**
| Setting | Found | False alarms | Precision | Recall |
|---|---|---|---|---|
| Z-score only, no materiality rule | 6 of 6 | 100 | 0.06 | 1.00 |
| Isolation Forest only, no rule | 6 of 6 | 66 | 0.08 | 1.00 |
| **Both agree, with 50% materiality rule (default)** | **6 of 6** | **9** | **0.40** | **1.00** |
| Both agree, 100% materiality rule | 6 of 6 | 5 | 0.55 | 1.00 |
**How to read it honestly:**
1. **Recall is 100%:** every injected anomaly was found. Our injected spikes are large (5 to 15 times), so this is the easy case. Real fraud can be smaller.
2. **The remaining 9 false alarms are all real seasonal peaks, not random errors:** Training & Workshop in March (8 cases), Computer purchases in June (2), and one Miscellaneous Income noise. The model sees "twice the usual" and does not know that March is training season.
3. **Improvement (future work, good idea for the thesis):** compare each month with the **same month of the previous year** (seasonal baseline). That should remove most false alarms.
4. "Confirmed by both" cuts false alarms about 4 times (from 32 to 9 at the same setting). Use it as a high-confidence flag; use single-detector flags as "please check".

**Test commands (Git Bash; the service reloads by itself):**
```bash
curl -s -X POST http://127.0.0.1:8001/risk -H "Content-Type: application/json" -d '{"budget":4127400,"spent":2900000,"elapsed_months":8}'
```
```bash
curl -s -X POST http://127.0.0.1:8001/anomaly -H "Content-Type: application/json" -d '{"series":[100,102,98,105,101,99,630,103,104,100,101,99,102,97]}'
```
Expected: the first returns `risk_level: HIGH` with reasons; the second flags index 6 (value 630) with ratio about 6.

#### Step 2.3 files with full code

**ai-service/risk.py**
```python
"""Budget overrun risk: "at the current spending speed, will the budget run out before the year ends?"

Method (rule-based, fully explainable):
  1. speed      = average monthly spending (last 3 months if we have them, else spent / months passed)
  2. projected  = spent so far + speed x months left
  3. compare projected with the budget -> LOW / MEDIUM / HIGH
Every answer also lists the reasons, so an officer can see WHY it was flagged.
"""

HIGH_AT = 1.00    # projected spend above 100% of the budget
MEDIUM_AT = 0.90  # projected spend between 90% and 100%


def assess(budget, spent, elapsed_months, total_months=12, series=None):
    left = max(total_months - elapsed_months, 0)
    utilization = spent / budget if budget else 0.0
    time_used = elapsed_months / total_months if total_months else 0.0

    # spending speed per month
    if series and len(series) >= 3:
        speed = sum(series[-3:]) / 3
        speed_basis = "average of the last 3 months"
    elif elapsed_months > 0:
        speed = spent / elapsed_months
        speed_basis = "average since the start of the year"
    else:
        speed, speed_basis = 0.0, "no spending history yet"

    projected = spent + speed * left
    projected_ratio = projected / budget if budget else 0.0
    overrun = max(projected - budget, 0.0)

    # in which month will the money run out (counted from the start of the year)?
    runs_out_in = None
    if speed > 0 and spent < budget:
        extra_months = (budget - spent) / speed
        if extra_months <= left:
            runs_out_in = round(elapsed_months + extra_months, 1)
    elif spent >= budget:
        runs_out_in = float(elapsed_months)

    if projected_ratio > HIGH_AT or utilization >= 1:
        level = "HIGH"
    elif projected_ratio >= MEDIUM_AT:
        level = "MEDIUM"
    else:
        level = "LOW"

    reasons = [
        f"{utilization:.0%} of the budget is spent after {elapsed_months} of {total_months} months ({time_used:.0%} of the year).",
        f"Spending speed is {speed:,.0f} per month ({speed_basis}).",
        f"At this speed the year will end at {projected:,.0f}, which is {projected_ratio:.0%} of the budget.",
    ]
    if overrun > 0:
        reasons.append(f"Expected overrun: {overrun:,.0f}.")
    if runs_out_in is not None and spent < budget:
        reasons.append(f"The budget may run out around month {runs_out_in}.")
    if utilization > time_used + 0.10:
        reasons.append("Spending is running ahead of the calendar.")

    return {
        "risk_level": level,
        "utilization_pct": round(utilization * 100, 1),
        "time_elapsed_pct": round(time_used * 100, 1),
        "monthly_speed": round(speed, 2),
        "projected_total": round(projected, 2),
        "projected_pct": round(projected_ratio * 100, 1),
        "expected_overrun": round(overrun, 2),
        "runs_out_in_month": runs_out_in,
        "reasons": reasons,
    }
```

**ai-service/anomaly.py**
```python
"""Anomaly detection on one monthly series (for example: Travel expense of one cost center).

Two detectors look at the same series:
  1. Robust z-score  - "how far from the usual level, measured with the median (not the average)"
  2. Isolation Forest - an ML model that isolates points that are easy to separate from the rest

Both detectors must also pass a materiality rule (at least 50% away from the usual level).

Step 0 (both use it): remove the slow trend. Each value is divided by the median of its
neighbours (rolling window), so a normal rise because of inflation is not called an anomaly.
ratio 1.0 = normal, 6.0 = six times the usual level.
"""
import numpy as np
import pandas as pd
from sklearn.ensemble import IsolationForest


def detect(series, z_threshold=3.5, contamination=0.03, window=5, min_change=0.5):
    y = np.array(series, dtype=float)
    n = len(y)

    # Step 0: usual level around each month = rolling median of the neighbours
    local = np.array(pd.Series(y).rolling(window, center=True, min_periods=1).median(), dtype=float)
    local[local <= 0] = np.nan
    ratio = np.where(np.isnan(local), 1.0, y / local)

    # Detector 1: robust z-score on the ratios (median and MAD are not distorted by the spike itself)
    med = np.median(ratio)
    mad = np.median(np.abs(ratio - med)) or 1e-9
    z = 0.6745 * (ratio - med) / mad
    # Materiality rule: a point must also be at least `min_change` (50%) away from the usual level.
    # Without it, very stable lines (e.g. salary, +-1%) would flag every small normal change.
    material = np.abs(ratio - 1) >= min_change
    z_flags = (np.abs(z) > z_threshold) & material

    # Detector 2: Isolation Forest on the ratios
    forest = IsolationForest(contamination=contamination, random_state=42)
    if_flags = (forest.fit_predict(ratio.reshape(-1, 1)) == -1) & material

    points = []
    for i in range(n):
        if z_flags[i] or if_flags[i]:
            kind = "higher" if ratio[i] > 1 else "lower"
            points.append({
                "index": i,
                "value": round(float(y[i]), 2),
                "usual": None if np.isnan(local[i]) else round(float(local[i]), 2),
                "ratio": round(float(ratio[i]), 2),
                "z_score": round(float(z[i]), 2),
                "by_zscore": bool(z_flags[i]),
                "by_isolation_forest": bool(if_flags[i]),
                "confirmed_by_both": bool(z_flags[i] and if_flags[i]),
                "reason": f"{ratio[i]:.1f}x {kind} than the usual level of its neighbouring months",
            })

    return {
        "n": n,
        "zscore_indices": [i for i in range(n) if z_flags[i]],
        "isolation_forest_indices": [i for i in range(n) if if_flags[i]],
        "confirmed_indices": [i for i in range(n) if z_flags[i] and if_flags[i]],
        "points": points,
    }
```

**ai-service/main.py**
```python
from fastapi import FastAPI
from pydantic import BaseModel, Field

import anomaly as an
import forecast as fc
import risk as rk

app = FastAPI(title="SmartFMIS AI Service", version="0.1.0")


@app.get("/health")
def health():
    """Laravel (and you) can call this to check that the AI service is alive."""
    return {"status": "ok", "service": "smartfmis-ai", "version": "0.1.0"}


# ---------------------------------------------------------------- forecast
class ForecastRequest(BaseModel):
    type: str = "expenditure"                       # expenditure | income
    series: list[float] = Field(min_length=12)      # monthly totals, oldest first
    horizon: int = Field(default=3, ge=1, le=12)    # how many months ahead
    model: str | None = None                        # linear | random_forest | xgboost (default: best one)
    start_month: int | None = Field(default=None, ge=1, le=12)  # calendar month of series[0] (7 = July)


@app.post("/forecast")
def forecast(req: ForecastRequest):
    result = fc.forecast(req.series, req.horizon, req.model, req.start_month)
    return {"type": req.type, "n": len(req.series), "horizon": req.horizon, **result}


# -------------------------------------------------------------------- risk
class RiskRequest(BaseModel):
    budget: float = Field(gt=0)                     # annual allocation
    spent: float = Field(ge=0)                      # spent so far this year
    elapsed_months: int = Field(ge=0, le=12)        # months passed in the financial year
    total_months: int = Field(default=12, ge=1, le=12)
    series: list[float] | None = None               # monthly spending so far (optional, oldest first)


@app.post("/risk")
def risk(req: RiskRequest):
    return rk.assess(req.budget, req.spent, req.elapsed_months, req.total_months, req.series)


# ----------------------------------------------------------------- anomaly
class AnomalyRequest(BaseModel):
    type: str = "expenditure"
    series: list[float] = Field(min_length=8)       # monthly values of ONE cost center / ONE code
    z_threshold: float = Field(default=3.5, gt=0)
    contamination: float = Field(default=0.03, gt=0, lt=0.5)


@app.post("/anomaly")
def anomaly(req: AnomalyRequest):
    return {"type": req.type, **an.detect(req.series, req.z_threshold, req.contamination)}
```

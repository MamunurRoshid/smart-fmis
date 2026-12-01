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

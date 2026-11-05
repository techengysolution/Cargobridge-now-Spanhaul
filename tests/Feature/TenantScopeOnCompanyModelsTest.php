<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ApiCredential;
use App\Models\CompanySubscription;
use App\Models\CreditTopup;
use App\Models\CustomerAccessCode;
use App\Models\CustomerInvite;
use App\Models\IntegrationEvent;
use App\Models\OfflineReceive;
use App\Models\Payment;
use App\Models\UsageStatement;
use App\Models\User;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Company-owned tables must filter by the signed-in user's company, the same
 * as the other company models. Without the trait a query from one company's
 * staff could read another company's rows by id.
 */
class TenantScopeOnCompanyModelsTest extends TestCase
{
    public static function companyModels(): array
    {
        return [
            'ActivityLog' => [ActivityLog::class],
            'ApiCredential' => [ApiCredential::class],
            'CustomerAccessCode' => [CustomerAccessCode::class],
            'CustomerInvite' => [CustomerInvite::class],
            'IntegrationEvent' => [IntegrationEvent::class],
            'OfflineReceive' => [OfflineReceive::class],
            'Payment' => [Payment::class],
            'UsageStatement' => [UsageStatement::class],
            'CompanySubscription' => [CompanySubscription::class],
            'CreditTopup' => [CreditTopup::class],
        ];
    }

    #[DataProvider('companyModels')]
    public function test_model_uses_the_company_scope(string $model): void
    {
        $this->assertContains(BelongsToCompany::class, class_uses_recursive($model));
    }

    #[DataProvider('companyModels')]
    public function test_queries_are_limited_to_the_signed_in_company(string $model): void
    {
        $user = (new User)->forceFill(['company_id' => 5]);
        Auth::setUser($user);

        $sql = $model::query()->toRawSql();

        $this->assertMatchesRegularExpression('/company_id\W+=\W+5\b/', $sql, $model.' is not scoped: '.$sql);
    }
}

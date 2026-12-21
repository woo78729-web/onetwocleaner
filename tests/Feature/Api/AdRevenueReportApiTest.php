<?php

namespace Tests\Feature\Api;

use App\Models\AdSettlementSetting;
use App\Models\DailySchedule;
use App\Models\User;
use App\Support\CustomerSource;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesScheduleTestData;
use Tests\TestCase;

class AdRevenueReportApiTest extends TestCase
{
    use CreatesScheduleTestData;
    use RefreshDatabase;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'account' => 'admin1',
            'password' => Hash::make('password123'),
            'name' => '管理員',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->employee = User::query()->create([
            'account' => 'emp1',
            'password' => Hash::make('password123'),
            'name' => '員工',
            'role' => 'employee',
            'is_active' => true,
            'rules_accepted_at' => now(),
            'must_change_password' => false,
        ]);
    }

    public function test_ad_revenue_report_only_shows_selected_month_weeks(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 11, 12, 0, 0, 'Asia/Taipei'));
        Sanctum::actingAs($this->admin);
        AdSettlementSetting::query()->delete();

        $weekA = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-20',
            'customer_name' => '客戶A',
            'customer_phone' => '0911111111',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 3000,
        ]));
        $weekA->forceFill(['created_at' => '2026-11-10 09:30:00'])->save();

        $weekB = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-21',
            'customer_name' => '客戶B',
            'customer_phone' => '0922222222',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 1500,
        ]));
        $weekB->forceFill(['created_at' => '2026-11-12 14:00:00'])->save();

        $earlierInMonth = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-05',
            'customer_name' => '客戶C',
            'customer_phone' => '0933333333',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 9000,
        ]));
        $earlierInMonth->forceFill(['created_at' => '2026-11-03 09:30:00'])->save();

        // 上月不應出現在 11 月週次
        DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-10-30',
            'customer_name' => '上月客戶',
            'customer_phone' => '0944444444',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 99999,
        ]))->forceFill(['created_at' => '2026-10-28 09:00:00'])->save();

        // 一般 FB 不計入
        DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-12',
            'customer_name' => '一般FB',
            'customer_phone' => '0955555555',
            'customer_source' => CustomerSource::FB,
            'cleaning_price' => 5000,
        ]))->forceFill(['created_at' => '2026-11-10 10:00:00'])->save();

        $response = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.basis', 'created_at')
            ->assertJsonPath('data.monthly.year_month', '2026-11')
            ->assertJsonPath('data.monthly.orders_received', 3)
            ->assertJsonPath('data.monthly.deal_amount', 13500)
            ->assertJsonPath('data.monthly.vendor_fee_amount', 675);

        $weeks = collect($response->json('data.weeks'));
        $this->assertTrue($weeks->every(fn (array $week) => str_starts_with($week['week_start'], '2026-11')));
        $this->assertSame(['1101-1107', '1108-1114', '1115-1121', '1122-1128', '1129-1130'], $weeks->pluck('label')->all());

        $this->assertSame(1, $weeks->firstWhere('label', '1101-1107')['orders_received']);
        $this->assertSame(9000, $weeks->firstWhere('label', '1101-1107')['deal_amount']);
        $this->assertSame(2, $weeks->firstWhere('label', '1108-1114')['orders_received']);
        $this->assertSame(4500, $weeks->firstWhere('label', '1108-1114')['deal_amount']);

        Carbon::setTestNow();
    }

    public function test_ad_revenue_counts_deals_not_units_and_ignores_work_date_changes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 11, 12, 0, 0, 'Asia/Taipei'));
        Sanctum::actingAs($this->admin);
        AdSettlementSetting::query()->delete();

        $schedule = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-10',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 4500,
            'ac_units' => 3,
            'pricing_lines' => [
                ['ac_units' => 3, 'unit_price' => 1500],
            ],
            'task_details' => '3台4500',
        ]));
        $schedule->forceFill(['created_at' => '2026-11-10 09:30:00'])->save();

        $before = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')->assertOk();
        $beforeWeek = collect($before->json('data.weeks'))->firstWhere('label', '1108-1114');
        $this->assertSame(1, $beforeWeek['orders_received']);
        $this->assertSame(4500, $beforeWeek['deal_amount']);

        $this->patchJson('/api/admin/schedules/'.$schedule->id, [
            'work_date' => '2026-11-25',
        ])->assertOk();

        $after = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')->assertOk();
        $weeks = collect($after->json('data.weeks'));
        $this->assertSame(1, $weeks->firstWhere('label', '1108-1114')['orders_received']);
        $this->assertSame(4500, $weeks->firstWhere('label', '1108-1114')['deal_amount']);
        $this->assertSame(0, $weeks->firstWhere('label', '1122-1128')['orders_received']);
        $this->assertSame(1, $after->json('data.monthly.orders_received'));

        Carbon::setTestNow();
    }

    public function test_schedule_accepts_fb_ad_source(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/admin/schedules', $this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => now()->addDays(3)->toDateString(),
            'customer_source' => CustomerSource::FB_AD,
            'fb_display_name' => '廣告客戶',
            'cleaning_price' => 3000,
            'ac_units' => 2,
            'pricing_lines' => [
                ['ac_units' => 2, 'unit_price' => 1500],
            ],
            'task_details' => '2台3000',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.customer_source', 'fb_ad');
    }

    public function test_ad_revenue_groups_same_name_and_phone_as_one_order(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 11, 12, 0, 0, 'Asia/Taipei'));
        Sanctum::actingAs($this->admin);
        AdSettlementSetting::query()->delete();

        $first = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-12',
            'customer_name' => '王小明',
            'customer_phone' => '0912-345-678',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 3000,
            'ac_units' => 2,
        ]));
        $first->forceFill(['created_at' => '2026-11-10 09:00:00'])->save();

        $second = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-18',
            'customer_name' => '王 小明',
            'customer_phone' => '0912345678',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 1500,
            'ac_units' => 1,
        ]));
        $second->forceFill(['created_at' => '2026-11-12 11:00:00'])->save();

        $other = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-13',
            'customer_name' => '李太太',
            'customer_phone' => '0987654321',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 4500,
            'ac_units' => 3,
        ]));
        $other->forceFill(['created_at' => '2026-11-11 15:00:00'])->save();

        $response = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.monthly.orders_received', 2)
            ->assertJsonPath('data.monthly.deal_amount', 9000);

        $weeks = collect($response->json('data.weeks'));
        $weekItems = collect($weeks->firstWhere('label', '1108-1114')['items']);
        $this->assertSame(2, $weeks->firstWhere('label', '1108-1114')['orders_received']);
        $this->assertSame(9000, $weeks->firstWhere('label', '1108-1114')['deal_amount']);
        $this->assertCount(2, $weekItems);

        $wang = $weekItems->firstWhere('customer_name', '王小明');
        $this->assertNotNull($wang);
        $this->assertSame(2, $wang['schedule_count']);
        $this->assertSame(4500, $wang['deal_amount']);
        $this->assertSame('2026-11-10 09:00', $wang['schedules'][0]['intake_at']);
        $this->assertSame('2026-11-12', $wang['schedules'][0]['work_date']);
        $this->assertSame($first->id, $wang['schedules'][0]['schedule_id']);
        $this->assertSame('2026-11-12 11:00', $wang['schedules'][1]['intake_at']);
        $this->assertSame('2026-11-18', $wang['schedules'][1]['work_date']);

        Carbon::setTestNow();
    }

    public function test_formal_settlement_starts_today_and_counts_later_orders_by_week(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 10, 15, 0, 0, 'Asia/Taipei'));
        Sanctum::actingAs($this->admin);
        AdSettlementSetting::query()->delete();

        $beforeStart = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-12',
            'customer_name' => '起算前',
            'customer_phone' => '0911000001',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 8000,
        ]));
        $beforeStart->forceFill(['created_at' => '2026-11-09 18:00:00'])->save();

        $onStart = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-12',
            'customer_name' => '起算當天',
            'customer_phone' => '0911000002',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 3000,
        ]));
        $onStart->forceFill(['created_at' => '2026-11-10 09:30:00'])->save();

        $later = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-20',
            'customer_name' => '下一週',
            'customer_phone' => '0911000003',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 2000,
        ]));
        $later->forceFill(['created_at' => '2026-11-16 10:00:00'])->save();

        $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.formal_settlement.active', false)
            ->assertJsonPath('data.monthly.deal_amount', 13000);

        $this->postJson('/api/admin/ad-revenue-report/start-settlement', [
            'year_month' => '2026-11',
            'started_on' => '2026-11-10',
        ])->assertOk()
            ->assertJsonPath('data.formal_settlement.active', true)
            ->assertJsonPath('data.formal_settlement.started_on', '2026-11-10')
            ->assertJsonPath('data.monthly.orders_received', 2)
            ->assertJsonPath('data.monthly.deal_amount', 5000)
            ->assertJsonPath('data.monthly.vendor_fee_amount', 250);

        $response = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')->assertOk();
        $monthly = $response->json('data.formal_settlement.monthly');

        $this->assertTrue($monthly['applies']);
        $this->assertSame('2026-11-10', $monthly['period_start']);
        $this->assertSame('2026-11-16', $monthly['period_end']);
        $this->assertSame(2, $monthly['orders_received']);
        $this->assertSame(5000, $monthly['deal_amount']);
        $this->assertSame(250, $monthly['vendor_fee_amount']);
        $this->assertSame(250, $response->json('data.formal_settlement.since_start.vendor_fee_amount'));

        $weeks = collect($response->json('data.weeks'));
        $this->assertSame(5000, $weeks->firstWhere('label', '1110-1116')['deal_amount']);
        $this->assertSame(0, $weeks->firstWhere('label', '1117-1123')['deal_amount']);

        $this->postJson('/api/admin/ad-revenue-report/start-settlement', [
            'year_month' => '2026-11',
            'started_on' => '2026-11-18',
        ])->assertOk()
            ->assertJsonPath('data.formal_settlement.started_on', '2026-11-18');

        $restarted = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')->assertOk();
        $this->assertSame(0, $restarted->json('data.formal_settlement.monthly.deal_amount'));
        $this->assertSame(0, $restarted->json('data.formal_settlement.monthly.vendor_fee_amount'));
        $this->assertSame(0, $restarted->json('data.formal_settlement.since_start.vendor_fee_amount'));

        Carbon::setTestNow();
    }

    public function test_formal_settlement_includes_partial_week_that_starts_last_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 11, 0, 0, 'Asia/Taipei'));
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/admin/ad-revenue-report/start-settlement', [
            'year_month' => '2026-12',
            'started_on' => '2026-12-02',
        ])->assertOk()
            ->assertJsonPath('data.formal_settlement.started_on', '2026-12-02');

        $opening = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-12-04',
            'customer_name' => '跨月週',
            'customer_phone' => '0912000001',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 4000,
        ]));
        $opening->forceFill(['created_at' => '2026-12-03 08:00:00'])->save();

        $next = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-12-08',
            'customer_name' => '完整週',
            'customer_phone' => '0912000002',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 1000,
        ]));
        $next->forceFill(['created_at' => '2026-12-07 08:00:00'])->save();

        $before = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-12-01',
            'customer_name' => '起算前跨月',
            'customer_phone' => '0912000003',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 9000,
        ]));
        $before->forceFill(['created_at' => '2026-11-30 12:00:00'])->save();

        $response = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-12')->assertOk();
        $monthly = $response->json('data.formal_settlement.monthly');
        $this->assertTrue($monthly['applies']);
        $this->assertSame('2026-12-02', $monthly['period_start']);
        $this->assertSame('2026-12-08', $monthly['period_end']);
        $this->assertSame(5000, $monthly['deal_amount']);
        $this->assertSame(250, $monthly['vendor_fee_amount']);

        $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.formal_settlement.monthly.applies', false)
            ->assertJsonPath('data.formal_settlement.monthly.vendor_fee_amount', 0);

        Carbon::setTestNow();
    }

    public function test_formal_settlement_rounds_once_per_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 12, 0, 0, 'Asia/Taipei'));
        Sanctum::actingAs($this->admin);
        AdSettlementSetting::query()->delete();

        $this->postJson('/api/admin/ad-revenue-report/start-settlement', [
            'year_month' => '2026-12',
            'started_on' => '2026-12-08',
        ])->assertOk();

        $firstWeek = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-12-09',
            'customer_name' => '上旬',
            'customer_phone' => '0913000001',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 10,
        ]));
        $firstWeek->forceFill(['created_at' => '2026-12-08 09:00:00'])->save();

        $secondWeek = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-12-15',
            'customer_name' => '中旬',
            'customer_phone' => '0913000002',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 10,
        ]));
        $secondWeek->forceFill(['created_at' => '2026-12-14 09:00:00'])->save();

        $nextMonth = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2027-01-05',
            'customer_name' => '下個月',
            'customer_phone' => '0913000003',
            'customer_source' => CustomerSource::FB_AD,
            'cleaning_price' => 100,
        ]));
        $nextMonth->forceFill(['created_at' => '2027-01-03 09:00:00'])->save();

        $this->getJson('/api/admin/ad-revenue-report?year_month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.formal_settlement.monthly.period_start', '2026-12-08')
            ->assertJsonPath('data.formal_settlement.monthly.period_end', '2026-12-14')
            ->assertJsonPath('data.formal_settlement.monthly.deal_amount', 20)
            ->assertJsonPath('data.formal_settlement.monthly.vendor_fee_amount', 1)
            ->assertJsonPath('data.formal_settlement.since_start.vendor_fee_amount', 6);

        $january = $this->getJson('/api/admin/ad-revenue-report?year_month=2027-01')->assertOk();
        $this->assertFalse($january->json('data.formal_settlement.monthly.applies'));
        $januaryWeeks = collect($january->json('data.weeks'));
        $this->assertSame(100, $januaryWeeks->firstWhere('label', '0101-0104')['deal_amount']);

        Carbon::setTestNow();
    }

    public function test_ad_settlement_excludes_customer_tax_from_deal_amount(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 11, 12, 0, 0, 'Asia/Taipei'));
        Sanctum::actingAs($this->admin);
        AdSettlementSetting::query()->delete();

        $taxed = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-12',
            'customer_name' => '含稅客戶',
            'customer_phone' => '0914000001',
            'customer_source' => CustomerSource::FB_AD,
            'ac_units' => 2,
            'unit_price' => 1500,
            'pricing_lines' => [[
                'ac_units' => 2,
                'unit_price' => 1500,
                'invoice_type' => 'duplicate',
                'charge_customer_tax' => true,
            ]],
            'needs_invoice' => true,
            'invoice_charge_customer_tax' => true,
            'cleaning_price' => 3150,
            'task_details' => '2台1500(二聯)(含5%)=3150',
        ]));
        $taxed->forceFill(['created_at' => '2026-11-10 09:30:00'])->save();

        $untaxed = DailySchedule::query()->create($this->scheduleAttributes([
            'user_id' => $this->employee->id,
            'work_date' => '2026-11-12',
            'customer_name' => '未稅客戶',
            'customer_phone' => '0914000002',
            'customer_source' => CustomerSource::FB_AD,
            'ac_units' => 2,
            'unit_price' => 1500,
            'pricing_lines' => [[
                'ac_units' => 2,
                'unit_price' => 1500,
                'invoice_type' => 'none',
                'charge_customer_tax' => false,
            ]],
            'cleaning_price' => 3000,
            'task_details' => '2台3000',
        ]));
        $untaxed->forceFill(['created_at' => '2026-11-10 10:00:00'])->save();

        $response = $this->getJson('/api/admin/ad-revenue-report?year_month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.monthly.orders_received', 2)
            ->assertJsonPath('data.monthly.deal_amount', 6000)
            ->assertJsonPath('data.monthly.vendor_fee_amount', 300);

        $week = collect($response->json('data.weeks'))->firstWhere('label', '1108-1114');
        $this->assertSame(6000, $week['deal_amount']);

        $taxedItem = collect($week['items'])->firstWhere('customer_name', '含稅客戶');
        $this->assertSame(3000, $taxedItem['deal_amount']);
        $this->assertSame(3000, $taxedItem['schedules'][0]['amount']);

        Carbon::setTestNow();
    }

    public function test_non_admin_cannot_start_formal_ad_settlement(): void
    {
        Sanctum::actingAs($this->employee);

        $this->postJson('/api/admin/ad-revenue-report/start-settlement')
            ->assertForbidden();
    }
}

<?php

namespace App\Support;

use App\Models\AdSettlementSetting;
use App\Models\DailySchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AdRevenueReportSupport
{
    /** 月結：成交總額 × 比例 = 應付廠商廣告費 */
    public const VENDOR_FEE_RATE = 0.05;

    public static function vendorFeeAmount(int $dealAmount): int
    {
        return (int) round($dealAmount * self::VENDOR_FEE_RATE);
    }

    /**
     * @return array{week_start: string, week_end: string, range_start: Carbon, range_end: Carbon, label: string}
     */
    public static function resolveWeek(?string $weekStart = null): array
    {
        $anchor = $weekStart
            ? Carbon::parse($weekStart, config('app.timezone'))
            : Carbon::now(config('app.timezone'));

        // 與成效指標追蹤表一致：週日～週六（例 1108-1114、1115-1121）
        $start = $anchor->copy()->startOfWeek(Carbon::SUNDAY)->startOfDay();
        $end = $start->copy()->addDays(6)->endOfDay();

        return [
            'week_start' => $start->toDateString(),
            'week_end' => $end->toDateString(),
            'range_start' => $start,
            'range_end' => $end,
            'label' => self::weekLabel($start, $end),
        ];
    }

    public static function weekLabel(Carbon $start, Carbon $end): string
    {
        return $start->format('md').'-'.$end->format('md');
    }

    /**
     * @return array{year_month: string, month_start: Carbon, month_end: Carbon}
     */
    public static function resolveMonth(?string $yearMonth = null): array
    {
        if ($yearMonth && preg_match('/^\d{4}-\d{2}$/', $yearMonth)) {
            $anchor = Carbon::createFromFormat('Y-m-d', $yearMonth.'-01', config('app.timezone'));
        } else {
            $anchor = Carbon::now(config('app.timezone'));
        }

        $start = $anchor->copy()->startOfMonth()->startOfDay();
        $end = $anchor->copy()->endOfMonth()->endOfDay();

        return [
            'year_month' => $start->format('Y-m'),
            'month_start' => $start,
            'month_end' => $end,
        ];
    }

    /**
     * 只統計來源＝FB廣告；週次只列當月（週日起日在該月內）。
     * 「已收單」依姓名＋電話去重成組；歸週只看進單時間 created_at，改施工日不影響。
     * 成交總額仍加總各班表金額；items 供點開查帳。
     *
     * @return array{
     *   basis: string,
     *   weeks: list<array{
     *     week_start: string,
     *     week_end: string,
     *     label: string,
     *     orders_received: int,
     *     deal_amount: int,
     *     items: list<array<string, mixed>>
     *   }>,
     *   monthly: array{
     *     year_month: string,
     *     orders_received: int,
     *     deal_amount: int,
     *     vendor_fee_rate: float,
     *     vendor_fee_amount: int,
     *     items: list<array<string, mixed>>
     *   },
     *   formal_settlement: array<string, mixed>
     * }
     */
    public static function build(?string $yearMonth = null): array
    {
        $month = self::resolveMonth($yearMonth);
        $countStart = self::monthCountStart($month['month_start'], $month['month_end']);

        /** @var Collection<int, DailySchedule> $schedules */
        $schedules = $countStart === null
            ? collect()
            : DailySchedule::query()
                ->where('customer_source', CustomerSource::FB_AD)
                ->select([
                    'id',
                    'created_at',
                    'work_date',
                    'cleaning_price',
                    'customer_name',
                    'customer_phone',
                    'fb_display_name',
                ])
                ->where('created_at', '>=', $countStart)
                ->where('created_at', '<=', $month['month_end'])
                ->orderBy('created_at')
                ->get();

        $rows = [];
        $cursor = self::resolveWeek($month['month_start']->toDateString())['range_start']->copy();

        // 若月初不是週日，從「該月第一個週日」開始列週
        if ($cursor->format('Y-m') !== $month['year_month']) {
            $cursor->addWeek();
        }

        while ($cursor->format('Y-m') === $month['year_month']) {
            $week = self::resolveWeek($cursor->toDateString());
            // 當月金額：只計打單時間落在「該週 ∩ 該月」內
            $rangeStart = $week['range_start']->lt($month['month_start'])
                ? $month['month_start']->copy()
                : $week['range_start']->copy();
            $rangeEnd = $week['range_end']->gt($month['month_end'])
                ? $month['month_end']->copy()
                : $week['range_end']->copy();

            if ($countStart !== null && $rangeStart->lt($countStart)) {
                $rangeStart = $countStart->copy();
            }

            if ($rangeStart->gt($rangeEnd)) {
                $cursor->addWeek();
                continue;
            }

            $matched = self::matchByCreatedAt($schedules, $rangeStart, $rangeEnd);
            $items = self::buildGroupItems($matched);

            $rows[] = [
                'week_start' => $rangeStart->toDateString(),
                'week_end' => $rangeEnd->toDateString(),
                'label' => self::weekLabel($rangeStart, $rangeEnd),
                'orders_received' => count($items),
                'deal_amount' => (int) $matched->sum(fn (DailySchedule $schedule) => (int) $schedule->cleaning_price),
                'items' => $items,
            ];

            $cursor->addWeek();
        }

        $monthlyItems = self::buildGroupItems($schedules);
        $monthlyDealAmount = (int) $schedules->sum(fn (DailySchedule $schedule) => (int) $schedule->cleaning_price);

        return [
            'basis' => 'created_at',
            'weeks' => $rows,
            'monthly' => [
                'year_month' => $month['year_month'],
                'orders_received' => count($monthlyItems),
                'deal_amount' => $monthlyDealAmount,
                'vendor_fee_rate' => self::VENDOR_FEE_RATE,
                'vendor_fee_amount' => self::vendorFeeAmount($monthlyDealAmount),
                'items' => $monthlyItems,
            ],
            'formal_settlement' => self::formalSettlement($yearMonth),
        ];
    }

    /**
     * 依指定日期開始正式結算。再送一次則把起算日改成新日期。
     */
    public static function startFormalSettlement(string $startedOn, ?int $userId = null): AdSettlementSetting
    {
        $day = Carbon::parse($startedOn, config('app.timezone'))->startOfDay()->toDateString();
        $setting = AdSettlementSetting::current();
        $setting->started_on = $day;
        $setting->started_by = $userId;
        $setting->save();

        return $setting;
    }

    /**
     * 起算日（含）之後的派單才進正式結算。每個月結一次：該月成交總額 × 5%，只四捨五入一次。
     * 起算當月從起算日算到月底，之後每個月整月各結一次。累計是各月廣告費相加。
     *
     * @return array<string, mixed>
     */
    public static function formalSettlement(?string $yearMonth = null): array
    {
        $startedOn = self::formalStartedOn();
        $emptyMonth = [
            'applies' => false,
            'year_month' => null,
            'period_start' => null,
            'period_end' => null,
            'orders_received' => 0,
            'deal_amount' => 0,
            'vendor_fee_amount' => 0,
            'items' => [],
        ];
        $empty = [
            'active' => false,
            'started_on' => null,
            'monthly' => $emptyMonth,
            'since_start' => [
                'orders_received' => 0,
                'deal_amount' => 0,
                'vendor_fee_amount' => 0,
            ],
        ];

        if (! $startedOn) {
            return $empty;
        }

        $month = self::resolveMonth($yearMonth);
        $schedules = self::fbAdSchedules($startedOn, null);
        $through = self::formalThrough($schedules);
        $selected = self::formalMonthSlice(
            $schedules,
            $startedOn,
            $month['month_start'],
            $through,
            true,
        );

        $sinceFee = 0;
        $cursor = $startedOn->copy()->startOfMonth();
        $lastMonth = $through->copy()->startOfMonth();
        while ($cursor->lte($lastMonth)) {
            $slice = self::formalMonthSlice($schedules, $startedOn, $cursor, $through, false);
            $sinceFee += (int) ($slice['vendor_fee_amount'] ?? 0);
            $cursor->addMonth();
        }

        return [
            'active' => true,
            'started_on' => $startedOn->toDateString(),
            'monthly' => $selected ?? $emptyMonth,
            'since_start' => [
                'orders_received' => count(self::buildGroupItems($schedules)),
                'deal_amount' => (int) $schedules->sum(fn (DailySchedule $schedule) => (int) $schedule->cleaning_price),
                'vendor_fee_amount' => $sinceFee,
            ],
        ];
    }

    /**
     * 已設定起算日時，這個月只從起算日（含）算到月底。整月都在起算日之前則不算。
     */
    private static function monthCountStart(Carbon $monthStart, Carbon $monthEnd): ?Carbon
    {
        $startedOn = self::formalStartedOn();

        if (! $startedOn) {
            return $monthStart->copy();
        }

        if ($startedOn->gt($monthEnd)) {
            return null;
        }

        if ($startedOn->gt($monthStart)) {
            return $startedOn->copy()->startOfDay();
        }

        return $monthStart->copy();
    }

    private static function formalStartedOn(): ?Carbon
    {
        $startedOn = AdSettlementSetting::current()->started_on;
        if (! $startedOn) {
            return null;
        }

        return Carbon::parse($startedOn->toDateString(), config('app.timezone'))->startOfDay();
    }

    /**
     * @return Collection<int, DailySchedule>
     */
    private static function fbAdSchedules(Carbon $from, ?Carbon $to): Collection
    {
        $query = DailySchedule::query()
            ->where('customer_source', CustomerSource::FB_AD)
            ->select([
                'id',
                'created_at',
                'work_date',
                'cleaning_price',
                'customer_name',
                'customer_phone',
                'fb_display_name',
            ])
            ->where('created_at', '>=', $from)
            ->orderBy('created_at');

        if ($to) {
            $query->where('created_at', '<=', $to);
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, DailySchedule>  $schedules
     */
    private static function formalThrough(Collection $schedules): Carbon
    {
        $lastCreated = $schedules->max(fn (DailySchedule $schedule) => $schedule->created_at
            ? Carbon::parse($schedule->created_at)->timezone(config('app.timezone'))
            : null);
        $through = Carbon::now(config('app.timezone'))->endOfDay();
        if ($lastCreated instanceof Carbon && $lastCreated->gt($through)) {
            $through = $lastCreated->copy()->endOfDay();
        }

        return $through;
    }

    /**
     * 一個日曆月結一次。起算日若落在月中，該月只算起算日之後。整月在起算日之前則不結。
     *
     * @param  Collection<int, DailySchedule>  $schedules
     * @return array<string, mixed>|null
     */
    private static function formalMonthSlice(
        Collection $schedules,
        Carbon $startedOn,
        Carbon $monthStart,
        Carbon $through,
        bool $withItems,
    ): ?array {
        $rangeStart = $monthStart->copy()->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->endOfDay();
        if ($monthEnd->lt($startedOn)) {
            return null;
        }
        if ($rangeStart->lt($startedOn)) {
            $rangeStart = $startedOn->copy();
        }

        $orderEnd = $monthEnd->copy();
        if ($orderEnd->gt($through)) {
            $orderEnd = $through->copy();
        }

        $matched = $rangeStart->gt($orderEnd)
            ? collect()
            : self::matchByCreatedAt($schedules, $rangeStart, $orderEnd);
        $items = self::buildGroupItems($matched);
        $dealAmount = (int) $matched->sum(fn (DailySchedule $schedule) => (int) $schedule->cleaning_price);

        return [
            'applies' => true,
            'year_month' => $monthStart->copy()->startOfMonth()->format('Y-m'),
            'period_start' => $rangeStart->toDateString(),
            'period_end' => $monthEnd->toDateString(),
            'orders_received' => count($items),
            'deal_amount' => $dealAmount,
            'vendor_fee_amount' => self::vendorFeeAmount($dealAmount),
            'items' => $withItems ? $items : [],
        ];
    }

    /**
     * @param  Collection<int, DailySchedule>  $schedules
     * @return Collection<int, DailySchedule>
     */
    private static function matchByCreatedAt(Collection $schedules, Carbon $rangeStart, Carbon $rangeEnd): Collection
    {
        return $schedules->filter(function (DailySchedule $schedule) use ($rangeStart, $rangeEnd) {
            if (! $schedule->created_at) {
                return false;
            }

            $createdAt = Carbon::parse($schedule->created_at)->timezone(config('app.timezone'));

            return $createdAt->betweenIncluded($rangeStart, $rangeEnd);
        })->values();
    }

    /**
     * @param  Collection<int, DailySchedule>  $schedules
     * @return list<array<string, mixed>>
     */
    private static function buildGroupItems(Collection $schedules): array
    {
        $timezone = config('app.timezone');

        return $schedules
            ->groupBy(fn (DailySchedule $schedule) => self::groupKey($schedule))
            ->map(function (Collection $groupSchedules) use ($timezone) {
                /** @var DailySchedule $first */
                $first = $groupSchedules->sortBy('created_at')->first();
                $schedules = $groupSchedules
                    ->sortBy('created_at')
                    ->values()
                    ->map(function (DailySchedule $schedule) use ($timezone) {
                        $createdAt = Carbon::parse($schedule->created_at)->timezone($timezone);

                        return [
                            'schedule_id' => $schedule->id,
                            'intake_at' => $createdAt->format('Y-m-d H:i'),
                            'intake_date' => $createdAt->toDateString(),
                            'work_date' => $schedule->work_date?->format('Y-m-d'),
                            'amount' => (int) $schedule->cleaning_price,
                        ];
                    })
                    ->all();

                return [
                    'group_key' => self::groupKey($first),
                    'customer_name' => self::displayName($first),
                    'customer_phone' => (string) ($first->customer_phone ?: ''),
                    'schedule_count' => count($schedules),
                    'deal_amount' => (int) collect($schedules)->sum('amount'),
                    'first_intake_at' => $schedules[0]['intake_at'] ?? null,
                    'schedules' => $schedules,
                ];
            })
            ->sortBy('first_intake_at')
            ->values()
            ->all();
    }

    public static function groupKey(DailySchedule $schedule): string
    {
        $name = self::normalizeName(
            (string) ($schedule->customer_name ?: ($schedule->fb_display_name ?: ''))
        );
        $phone = self::normalizePhone($schedule->customer_phone);

        if ($name === '' && $phone === '') {
            return 'id:'.$schedule->id;
        }

        return $name.'|'.$phone;
    }

    private static function displayName(DailySchedule $schedule): string
    {
        return trim((string) ($schedule->customer_name ?: ($schedule->fb_display_name ?: '未填名稱'))) ?: '未填名稱';
    }

    private static function normalizeName(?string $value): string
    {
        $name = trim((string) $value);
        $name = preg_replace('/\s+/u', '', $name) ?? '';

        return mb_strtolower($name);
    }

    private static function normalizePhone(?string $value): string
    {
        return preg_replace('/\D+/', '', (string) $value) ?? '';
    }
}

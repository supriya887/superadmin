<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CrmAttendanceSession extends Model
{
    protected $connection = 'pgsql_crm';

    protected $table = 'crm_attendance_sessions';

    protected $fillable = [
        'user_id',
        'token_id',
        'login_at',
        'logout_at',
        'scheduled_start_at',
        'scheduled_end_at',
        'ip_address',
        'user_agent',
        'source',
    ];

    protected $casts = [
        'login_at' => 'datetime',
        'logout_at' => 'datetime',
        'scheduled_start_at' => 'datetime',
        'scheduled_end_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(CrmUser::class, 'user_id');
    }

    public function isOpen(): bool
    {
        return $this->logout_at === null
            && $this->login_at !== null
            && now()->lt($this->expectedShiftEndAt());
    }

    public function missedCheckOut(): bool
    {
        return $this->logout_at === null
            && $this->login_at !== null
            && now()->gte($this->expectedShiftEndAt());
    }

    public function expectedShiftEndAt(): Carbon
    {
        if ($this->scheduled_end_at) {
            return $this->scheduled_end_at->copy();
        }

        $shiftStart = $this->scheduled_start_at
            ? $this->scheduled_start_at->copy()
            : $this->login_at->copy()->startOfDay()->setTimeFromTimeString(self::DUTY_START);
        $shiftEnd = $shiftStart->copy()->startOfDay()->setTimeFromTimeString(self::DUTY_END);

        if ($shiftEnd->lte($shiftStart)) {
            $shiftEnd->addDay();
        }

        return $shiftEnd;
    }

    /**
     * Return the current shift window, or the next window if the employee is between shifts.
     *
     * @return array{start: Carbon, end: Carbon, active: bool}
     */
    public static function shiftWindow(CrmUser $user, ?Carbon $at = null): array
    {
        $at = $at ? $at->copy() : now();
        $startTime = self::normalizeShiftTime($user->shift_start ?? null, self::DUTY_START);
        $endTime = self::normalizeShiftTime($user->shift_end ?? null, self::DUTY_END);
        $today = self::makeShiftWindow($at->copy()->startOfDay(), $startTime, $endTime);
        $yesterday = self::makeShiftWindow($at->copy()->subDay()->startOfDay(), $startTime, $endTime);

        foreach ([$today, $yesterday] as $window) {
            if ($at->gte($window['start']) && $at->lt($window['end'])) {
                $window['active'] = true;

                return $window;
            }
        }

        $next = $at->lt($today['start'])
            ? $today
            : self::makeShiftWindow($at->copy()->addDay()->startOfDay(), $startTime, $endTime);
        $next['active'] = false;

        return $next;
    }

    /**
     * @return array{start: Carbon, end: Carbon}
     */
    private static function makeShiftWindow(Carbon $date, string $startTime, string $endTime): array
    {
        $start = $date->copy()->setTimeFromTimeString($startTime);
        $end = $date->copy()->setTimeFromTimeString($endTime);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return ['start' => $start, 'end' => $end];
    }

    private static function normalizeShiftTime(?string $value, string $default): string
    {
        $value = trim((string) $value);
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value)) {
            return $default;
        }

        return strlen($value) === 5 ? $value . ':00' : $value;
    }

    /**
     * Frontend sends `source`: web | app
     * - app → Mobile (smartphone)
     * - web on desktop → Web (laptop)
     * - web on phone browser → Mobile Web (smartphone)
     *
     * @return array{device: string, device_icon: string, device_label: string, location_label: string}
     */
    public static function deviceMeta(?string $source = null, ?string $userAgent = null): array
    {
        $ua = strtolower((string) $userAgent);
        $src = strtolower(trim((string) $source));
        if (in_array($src, ['api', 'phone'], true)) {
            $src = 'app';
        }

        $isMobileBrowser = str_contains($ua, 'android')
            || str_contains($ua, 'iphone')
            || str_contains($ua, 'ipad')
            || str_contains($ua, 'ipod')
            || str_contains($ua, 'mobile');

        if ($src === 'app') {
            $device = 'mobile';
            $icon = 'smartphone';
            $label = 'Mobile Check-in';
        } elseif ($isMobileBrowser) {
            // Checked in via web site, but from a phone browser.
            $device = 'mobile_web';
            $icon = 'smartphone';
            $label = 'Mobile Web Check-in';
        } else {
            $device = 'web';
            $icon = 'laptop';
            $label = 'Web Check-in';
        }

        return [
            'device' => $device,
            'device_icon' => $icon,
            'device_label' => $label,
            'location_label' => $label,
        ];
    }

    /**
     * Read source/platform/device from check-in request body. Only web | app.
     */
    public static function sourceFromRequest(Request $request, string $default = 'app'): string
    {
        $raw = $request->input('source', $request->input('platform', $request->input('device', $default)));
        $src = strtolower(trim((string) $raw));
        if (in_array($src, ['api', 'phone'], true)) {
            $src = 'app';
        }

        return $src === 'web' ? 'web' : 'app';
    }

    public static function recordCheckIn(
        CrmUser $user,
        Request $request,
        ?int $tokenId = null,
        ?string $source = null
    ): array {
        return DB::connection('pgsql_crm')->transaction(function () use ($user, $request, $tokenId, $source) {
            CrmUser::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $now = now();
            $window = self::shiftWindow($user, $now);
            if (!$window['active']) {
                return [
                    'session' => null,
                    'created' => false,
                    'error' => 'Check-in opens at ' . $window['start']->format('d M Y h:i A') . '.',
                ];
            }

            $existing = static::query()
                ->where('user_id', $user->getKey())
                ->where('scheduled_start_at', $window['start'])
                ->whereNull('logout_at')
                ->orderByDesc('login_at')
                ->first();

            if ($existing && $existing->isOpen()) {
                return [
                    'session' => $existing,
                    'created' => false,
                    'error' => 'There is already an open check-in for this shift.',
                ];
            }

            $resolved = $source !== null && $source !== ''
                ? self::sourceFromRequest(new Request(['source' => $source]), 'app')
                : self::sourceFromRequest($request, 'app');

            $session = static::query()->create([
                'user_id' => $user->getKey(),
                'token_id' => $tokenId,
                'login_at' => $now,
                'scheduled_start_at' => $window['start'],
                'scheduled_end_at' => $window['end'],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
                'source' => $resolved,
            ]);

            return ['session' => $session, 'created' => true, 'error' => null];
        });
    }

    public static function recordCheckOut(CrmUser $user): ?self
    {
        return DB::connection('pgsql_crm')->transaction(function () use ($user) {
            CrmUser::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $now = now();
            $window = self::shiftWindow($user, $now);
            if (!$window['active']) {
                return null;
            }

            $session = static::query()
                ->where('user_id', $user->getKey())
                ->where('scheduled_start_at', $window['start'])
                ->whereNull('logout_at')
                ->orderByDesc('login_at')
                ->first();

            if (!$session || !$session->isOpen()) {
                return null;
            }

            $session->update(['logout_at' => $now]);

            return $session->refresh();
        });
    }

    /** Duty window: 9:30 AM – 6:30 PM. First check-in after duty start = Late. */
    public const DUTY_START = '09:30:00';
    public const DUTY_END = '18:30:00';
    public const LATE_AFTER = self::DUTY_START;

    /** Under this many duty hours in a day = half day. */
    public const HALF_DAY_HOURS = 4;

    /**
     * KPI cards for Attendance Overview: Present / Half Day / Absent / Late.
     * Present = ≥ 4 duty hrs; Half day = checked in but &lt; 4 duty hrs.
     * Pass $onlyUserId to scope KPIs to one employee (self view).
     *
     * @return array{total:int,present:int,half_day:int,absent:int,late:int,duty_time:string}
     */
    public static function attendanceKpis(?string $from = null, ?string $to = null, ?int $onlyUserId = null): array
    {
        if ($onlyUserId && $onlyUserId > 0) {
            $total = 1;
        } else {
            $total = (int) CrmUser::query()
                ->whereRaw("LOWER(COALESCE(status,'')) = 'active'")
                ->count();
        }

        $empty = [
            'total' => $total,
            'present' => 0,
            'half_day' => 0,
            'absent' => $total,
            'late' => 0,
            'duty_time' => '9:30 AM - 6:30 PM',
        ];

        if (!Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions')) {
            return $empty;
        }

        $from = $from ?: now()->toDateString();
        $to = $to ?: $from;
        $halfSeconds = self::HALF_DAY_HOURS * 3600;

        try {
            // Per user + day: ≥4 duty hrs = full; otherwise any check-in is half.
            $sessionsQuery = static::query()
                ->whereDate('login_at', '>=', $from)
                ->whereDate('login_at', '<=', $to);
            if ($onlyUserId && $onlyUserId > 0) {
                $sessionsQuery->where('user_id', $onlyUserId);
            }
            $sessions = $sessionsQuery->get([
                'user_id',
                'login_at',
                'logout_at',
                'scheduled_start_at',
                'scheduled_end_at',
            ]);

            $secondsByUserDay = [];
            $lateUsers = [];
            foreach ($sessions as $session) {
                if (!$session->login_at) {
                    continue;
                }
                $uid = (int) $session->user_id;
                $dayKey = ($session->scheduled_start_at ?: $session->login_at)->toDateString();
                $key = $uid . '|' . $dayKey;
                if (!isset($secondsByUserDay[$key])) {
                    $secondsByUserDay[$key] = ['user_id' => $uid, 'secs' => 0.0];
                }
                $secondsByUserDay[$key]['secs'] += self::dutySeconds(
                    $session->login_at,
                    $session->logout_at,
                    $session->scheduled_start_at,
                    $session->scheduled_end_at
                );
                $shiftStart = $session->scheduled_start_at
                    ?: $session->login_at->copy()->startOfDay()->setTimeFromTimeString(self::DUTY_START);
                if ($session->login_at->gt($shiftStart)) {
                    $lateUsers[$uid] = true;
                }
            }

            $userBest = []; // user_id => 'full'|'half'
            foreach ($secondsByUserDay as $row) {
                $uid = $row['user_id'];
                $mark = $row['secs'] >= $halfSeconds ? 'full' : 'half';
                if (!isset($userBest[$uid]) || ($mark === 'full' && $userBest[$uid] === 'half')) {
                    $userBest[$uid] = $mark;
                }
            }

            $present = 0;
            $halfDay = 0;
            foreach ($userBest as $mark) {
                if ($mark === 'full') {
                    $present++;
                } else {
                    $halfDay++;
                }
            }

            $loggedIn = $present + $halfDay;

            $late = count($lateUsers);

            $absent = max(0, $total - $loggedIn);

            return [
                'total' => $total,
                'present' => $present,
                'half_day' => $halfDay,
                'absent' => $absent,
                'late' => $late,
                'duty_time' => '9:30 AM - 6:30 PM',
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    /**
     * Overlap of a check-in session with its scheduled shift (seconds).
     */
    public static function dutySeconds(
        ?Carbon $loginAt,
        ?Carbon $logoutAt = null,
        ?Carbon $scheduledStartAt = null,
        ?Carbon $scheduledEndAt = null
    ): float
    {
        if (!$loginAt) {
            return 0;
        }

        $out = $logoutAt ?: now();
        $day = $loginAt->copy()->startOfDay();
        $dutyStart = $scheduledStartAt
            ? $scheduledStartAt->copy()
            : $day->copy()->setTimeFromTimeString(self::DUTY_START);
        $dutyEnd = $scheduledEndAt
            ? $scheduledEndAt->copy()
            : $day->copy()->setTimeFromTimeString(self::DUTY_END);
        if (!$scheduledEndAt && $dutyEnd->lte($dutyStart)) {
            $dutyEnd->addDay();
        }
        if ($out->gt($dutyEnd)) {
            $out = $dutyEnd;
        }

        $start = $loginAt->gt($dutyStart) ? $loginAt->copy() : $dutyStart->copy();
        $end = $out->lt($dutyEnd) ? $out->copy() : $dutyEnd->copy();

        if ($end->lte($start)) {
            return 0;
        }

        return (float) max(0, $end->getTimestamp() - $start->getTimestamp());
    }

    /**
     * Monthly attendance stats for one employee (calendar month).
     * working_hrs = time inside duty window 9:30–18:30 only.
     * Day with duty hrs &lt; 4 = half day (counts as 0.5 present).
     *
     * @return array{month:string,present_days:float,full_days:int,half_days:int,absent_days:float,working_days:int,working_hrs:float,working_hrs_label:string,duty_time:string}
     */
    public static function monthlyStatsForUser(int $userId, ?Carbon $month = null): array
    {
        $month = $month ? $month->copy()->startOfMonth() : now()->copy()->startOfMonth();
        $start = $month->copy()->startOfDay();
        $end = $month->copy()->endOfMonth()->endOfDay();
        $today = now();
        if ($end->gt($today)) {
            $end = $today->copy()->endOfDay();
        }

        $workingDays = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if (!$d->isWeekend()) {
                $workingDays++;
            }
        }

        $fullDays = 0;
        $halfDays = 0;
        $workingSeconds = 0.0;
        $halfSeconds = self::HALF_DAY_HOURS * 3600;

        if ($userId > 0 && Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions')) {
            try {
                $sessions = static::query()
                    ->where('user_id', $userId)
                    ->where('login_at', '>=', $start)
                    ->where('login_at', '<=', $end)
                    ->get(['login_at', 'logout_at', 'scheduled_start_at', 'scheduled_end_at']);

                $secondsByDay = [];
                foreach ($sessions as $session) {
                    if (!$session->login_at) {
                        continue;
                    }
                    $dayKey = ($session->scheduled_start_at ?: $session->login_at)->toDateString();
                    $secs = self::dutySeconds(
                        $session->login_at,
                        $session->logout_at,
                        $session->scheduled_start_at,
                        $session->scheduled_end_at
                    );
                    if (!isset($secondsByDay[$dayKey])) {
                        $secondsByDay[$dayKey] = 0.0;
                    }
                    $secondsByDay[$dayKey] += $secs;
                    $workingSeconds += $secs;
                }

                foreach ($secondsByDay as $secs) {
                    if ($secs >= $halfSeconds) {
                        $fullDays++;
                    } elseif ($secs > 0) {
                        $halfDays++;
                    }
                }
            } catch (\Throwable $e) {
                // keep zeros
            }
        }

        $presentDays = round($fullDays + ($halfDays * 0.5), 1);
        $hrs = round($workingSeconds / 3600, 1);
        $absentDays = max(0, round($workingDays - $presentDays, 1));

        return [
            'month' => $month->format('Y-m'),
            'present_days' => $presentDays,
            'full_days' => $fullDays,
            'half_days' => $halfDays,
            'absent_days' => $absentDays,
            'working_days' => $workingDays,
            'working_hrs' => $hrs,
            'working_hrs_label' => number_format($hrs, 1) . ' hrs',
            'duty_time' => '9:30 AM - 6:30 PM',
        ];
    }

    /**
     * Sum of duty-window working hours for many users in a month (or date range).
     *
     * @param  array<int>  $userIds  empty = all users with sessions in range
     */
    public static function totalWorkingHrs(
        array $userIds = [],
        ?string $from = null,
        ?string $to = null
    ): array {
        $from = $from ?: now()->copy()->startOfMonth()->toDateString();
        $to = $to ?: now()->toDateString();
        $hrs = 0.0;

        if (!Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions')) {
            return [
                'total_working_hrs' => 0.0,
                'total_working_hrs_label' => '0.0 hrs',
            ];
        }

        try {
            $query = static::query()
                ->whereDate('login_at', '>=', $from)
                ->whereDate('login_at', '<=', $to);
            if ($userIds !== []) {
                $query->whereIn('user_id', array_map('intval', $userIds));
            }
            foreach ($query->get(['login_at', 'logout_at', 'scheduled_start_at', 'scheduled_end_at']) as $session) {
                $hrs += self::dutySeconds(
                    $session->login_at,
                    $session->logout_at,
                    $session->scheduled_start_at,
                    $session->scheduled_end_at
                ) / 3600;
            }
        } catch (\Throwable $e) {
            $hrs = 0.0;
        }

        $hrs = round($hrs, 1);

        return [
            'total_working_hrs' => $hrs,
            'total_working_hrs_label' => number_format($hrs, 1) . ' hrs',
        ];
    }
}

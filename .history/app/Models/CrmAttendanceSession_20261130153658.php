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

    /** Minutes with no API activity before an open session is treated as logged out (tab closed). */
    public const IDLE_MINUTES = 30;

    protected $fillable = [
        'user_id',
        'token_id',
        'login_at',
        'logout_at',
        'ip_address',
        'user_agent',
        'source',
    ];

    protected $casts = [
        'login_at' => 'datetime',
        'logout_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(CrmUser::class, 'user_id');
    }

    public function isOpen(): bool
    {
        return $this->logout_at === null;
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
            $label = 'Mobile Login';
        } elseif ($isMobileBrowser) {
            // Logged in via web site, but from a phone browser
            $device = 'mobile_web';
            $icon = 'smartphone';
            $label = 'Mobile Web Login';
        } else {
            $device = 'web';
            $icon = 'laptop';
            $label = 'Web Login';
        }

        return [
            'device' => $device,
            'device_icon' => $icon,
            'device_label' => $label,
            'location_label' => $label,
        ];
    }

    /**
     * Read source/platform/device from login request body. Only web | app.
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

    public static function recordLogin(CrmUser $user, Request $request, ?int $tokenId = null, ?string $source = null): self
    {
        // Close any still-open sessions for this user before opening a new one.
        static::query()
            ->where('user_id', $user->getKey())
            ->whereNull('logout_at')
            ->update(['logout_at' => now(), 'updated_at' => now()]);

        $resolved = $source !== null && $source !== ''
            ? self::sourceFromRequest(new Request(['source' => $source]), 'app')
            : self::sourceFromRequest($request, 'app');

        return static::query()->create([
            'user_id' => $user->getKey(),
            'token_id' => $tokenId,
            'login_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
            'source' => $resolved,
        ]);
    }

    /**
     * Close open session(s). Returns the logout timestamp used, or null if nothing updated.
     */
    public static function recordLogout(?int $userId, ?int $tokenId = null): ?Carbon
    {
        if (!$userId && !$tokenId) {
            return null;
        }

        $now = now();
        $updated = 0;

        if ($tokenId) {
            $updated = static::query()
                ->whereNull('logout_at')
                ->where('token_id', $tokenId)
                ->update(['logout_at' => $now, 'updated_at' => $now]);
        }

        // Fallback: close all open sessions for this user (covers missing/mismatched token_id).
        if ($updated === 0 && $userId) {
            $updated = static::query()
                ->where('user_id', $userId)
                ->whereNull('logout_at')
                ->update(['logout_at' => $now, 'updated_at' => $now]);
        }

        return $updated > 0 ? $now : null;
    }

    /**
     * Closing a tab does not call logout. Mark sessions idle (no API use) as logged out.
     * Uses personal_access_tokens.last_used_at (updated on every CRM API request).
     */
    public static function closeIdleSessions(int $idleMinutes = self::IDLE_MINUTES): int
    {
        if (!Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions')) {
            return 0;
        }

        $cutoff = now()->subMinutes(max(1, $idleMinutes));
        $closed = 0;

        try {
            // Token still exists but unused → logout_at = last API activity time
            if (Schema::connection('pgsql_crm')->hasTable('personal_access_tokens')) {
                $closed += (int) DB::connection('pgsql_crm')->update(
                    'UPDATE crm_attendance_sessions AS s
                     SET logout_at = COALESCE(t.last_used_at, s.login_at),
                         updated_at = NOW()
                     FROM personal_access_tokens AS t
                     WHERE s.token_id = t.id
                       AND s.logout_at IS NULL
                       AND COALESCE(t.last_used_at, s.login_at) < ?',
                    [$cutoff]
                );

                // Token deleted (rare) but session still open
                $closed += (int) static::query()
                    ->whereNull('logout_at')
                    ->whereNotNull('token_id')
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('personal_access_tokens')
                            ->whereColumn('personal_access_tokens.id', 'crm_attendance_sessions.token_id');
                    })
                    ->where('login_at', '<', $cutoff)
                    ->update(['logout_at' => $cutoff, 'updated_at' => now()]);
            }

            // No token_id: close if login older than idle window
            $closed += (int) static::query()
                ->whereNull('logout_at')
                ->whereNull('token_id')
                ->where('login_at', '<', $cutoff)
                ->update(['logout_at' => $cutoff, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            return $closed;
        }

        return $closed;
    }

    /** Duty window: 9:30 AM – 6:30 PM. First check-in after duty start = Late. */
    public const DUTY_START = '09:30:00';
    public const DUTY_END = '18:30:00';
    public const LATE_AFTER = self::DUTY_START;

    /** Under this many duty hours in a day = half day. */
    public const HALF_DAY_HOURS = 4;

    /**
     * KPI cards for Login Overview: Present / Half Day / Absent / Late (active employees).
     * Present = ≥ 4 duty hrs; Half day = logged in but &lt; 4 duty hrs.
     *
     * @return array{total:int,present:int,half_day:int,absent:int,late:int,duty_time:string}
     */
    public static function attendanceKpis(?string $from = null, ?string $to = null): array
    {
        $total = (int) CrmUser::query()
            ->whereRaw("LOWER(COALESCE(status,'')) = 'active'")
            ->count();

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
            // Per user + day: ≥4 duty hrs = full; else if any login = half
            $sessions = static::query()
                ->whereDate('login_at', '>=', $from)
                ->whereDate('login_at', '<=', $to)
                ->get(['user_id', 'login_at', 'logout_at']);

            $secondsByUserDay = [];
            foreach ($sessions as $session) {
                if (!$session->login_at) {
                    continue;
                }
                $uid = (int) $session->user_id;
                $dayKey = $session->login_at->toDateString();
                $key = $uid . '|' . $dayKey;
                if (!isset($secondsByUserDay[$key])) {
                    $secondsByUserDay[$key] = ['user_id' => $uid, 'secs' => 0.0];
                }
                $secondsByUserDay[$key]['secs'] += self::dutySeconds($session->login_at, $session->logout_at);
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

            // Late = first check-in after duty start (9:30 AM)
            $late = 0;
            if ($loggedIn > 0) {
                $lateRows = DB::connection('pgsql_crm')->select(
                    'SELECT COUNT(DISTINCT user_id) AS c FROM (
                        SELECT user_id, DATE(login_at) AS d, MIN(login_at) AS first_in
                        FROM crm_attendance_sessions
                        WHERE login_at::date >= ?::date
                          AND login_at::date <= ?::date
                        GROUP BY user_id, DATE(login_at)
                    ) AS firsts
                    WHERE firsts.first_in::time > ?::time',
                    [$from, $to, self::LATE_AFTER]
                );
                $late = (int) ($lateRows[0]->c ?? 0);
            }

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
     * Overlap of a session with the 9:30–6:30 duty window on the login day (seconds).
     */
    public static function dutySeconds(?Carbon $loginAt, ?Carbon $logoutAt = null): float
    {
        if (!$loginAt) {
            return 0;
        }

        $out = $logoutAt ?: now();
        $day = $loginAt->copy()->startOfDay();
        $dutyStart = $day->copy()->setTimeFromTimeString(self::DUTY_START);
        $dutyEnd = $day->copy()->setTimeFromTimeString(self::DUTY_END);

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
                    ->get(['login_at', 'logout_at']);

                $secondsByDay = [];
                foreach ($sessions as $session) {
                    if (!$session->login_at) {
                        continue;
                    }
                    $dayKey = $session->login_at->toDateString();
                    $secs = self::dutySeconds($session->login_at, $session->logout_at);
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
            foreach ($query->get(['login_at', 'logout_at']) as $session) {
                $hrs += self::dutySeconds($session->login_at, $session->logout_at) / 3600;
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
